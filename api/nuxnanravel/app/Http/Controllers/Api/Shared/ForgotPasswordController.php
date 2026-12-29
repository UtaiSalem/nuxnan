<?php

namespace App\Http\Controllers\Api\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AcademyMember;
use App\Models\Course;
use App\Models\User;
use App\Services\PointsService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ForgotPasswordController extends Controller
{
    /**
     * ตรวจสอบสิทธิ์การเข้าถึงหน้า Admin Reset Password
     */
    public function index()
    {
        $user = auth()->user();

        if (! $user || ! $user->isPlearndAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        return response()->json(['success' => true]);
    }

    /**
     * ค้นหาผู้ใช้จาก email, ชื่อ, เบอร์โทร หรือ รหัสประจำตัว
     */
    public function getUser(Request $request)
    {
        $admin = auth()->user();
        if (! $admin || ! $admin->isPlearndAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์เข้าถึง',
            ], 403);
        }

        $search = $request->input('email', '');

        if (empty(trim($search))) {
            return response()->json([
                'users' => [],
                'success' => true,
            ], 200);
        }

        $users = UserResource::collection(
            User::where('email', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('phone_number', 'like', '%'.$search.'%')
                ->orWhere('personal_code', 'like', '%'.$search.'%')
                ->limit(10)
                ->get()
        );

        return response()->json([
            'users' => $users,
            'success' => true,
        ], 200);
    }

    /**
     * Admin รีเซ็ตรหัสผ่านให้ผู้ใช้
     * - ตัดแต้ม 4800 แต้มจากสมาชิก (ไม่ใช่ Admin)
     * - สามารถใช้แต้มร่วมกับ Wallet ได้
     * - อัตราแลกเปลี่ยน: 1 บาท = 1080 แต้ม
     * - Admin กำหนดรหัสผ่านเองได้ (default: 00000000)
     */
    public function resetPassword(User $user, Request $request, PointsService $pointsService)
    {
        $admin = auth()->user();

        // ตรวจสอบสิทธิ์ Admin
        if (! $admin || ! $admin->isPlearndAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์ในการรีเซ็ตรหัสผ่าน',
            ], 403);
        }

        // Validate request
        $request->validate([
            'new_password' => 'nullable|string|min:4|max:50',
        ]);

        // ค่าแต้มที่ต้องใช้
        $requiredPoints = 4800;
        $pointsPerBaht = 1080;

        // ตรวจสอบแต้มและ wallet ของสมาชิก
        $userPoints = $user->pp ?? 0;
        $userWallet = $user->wallet ?? 0;

        // คำนวณมูลค่ารวมของแต้ม + wallet (แปลง wallet เป็นแต้ม)
        $walletAsPoints = $userWallet * $pointsPerBaht;
        $totalAvailablePoints = $userPoints + $walletAsPoints;

        // ตรวจสอบว่ามีเพียงพอหรือไม่ (รวมแต้ม + wallet)
        if ($totalAvailablePoints < $requiredPoints) {
            $neededPoints = $requiredPoints - $totalAvailablePoints;
            $neededMoney = ceil($neededPoints / $pointsPerBaht);

            return response()->json([
                'success' => false,
                'message' => 'แต้มและเงินใน Wallet ของสมาชิกไม่เพียงพอ',
                'required_points' => $requiredPoints,
                'user_points' => $userPoints,
                'user_wallet' => $userWallet,
                'total_available_points' => $totalAvailablePoints,
                'needed_points' => $neededPoints,
                'needed_money' => $neededMoney,
            ], 402);
        }

        // ใช้รหัสผ่านที่กำหนด หรือ default = 00000000
        $newPassword = $request->input('new_password');
        if (empty($newPassword)) {
            $newPassword = '00000000';
        }

        try {
            DB::beginTransaction();

            // ใช้แต้มที่มีให้หมดก่อน ส่วนที่ขาดค่อยใช้เงินใน Wallet
            $pointsDeducted = min($userPoints, $requiredPoints);
            $moneyDeducted = 0;
            $remainingToDeduct = $requiredPoints - $pointsDeducted;

            // 1. ถ้าแต้มไม่พอ แปลงเงินใน Wallet มาเติมแต้มส่วนที่ขาด
            if ($remainingToDeduct > 0) {
                // คำนวณเงินที่ต้องหัก (ปัดขึ้นเป็นบาท แต่ไม่เกินยอดที่มี)
                $moneyNeeded = min(ceil($remainingToDeduct / $pointsPerBaht), (float) $userWallet);
                $payment = app(WalletService::class)->deductForPurchase(
                    $user,
                    number_format($moneyNeeded, 2, '.', ''),
                    'password_reset',
                    'ค่าบริการรีเซ็ตรหัสผ่านโดยผู้ดูแลระบบ',
                    ['admin_id' => $admin->id],
                    allowSuspended: true,
                );
                if ($payment === null) {
                    throw new \RuntimeException('ยอดเงินในกระเป๋าไม่เพียงพอ');
                }
                $moneyDeducted = $moneyNeeded;

                // ลงเป็น admin_adjust แบบเดียวกับ exchangeMoney() ไม่ใช้ชนิด conversion
                // เพราะแอดมินจะกดย้อนรายการแล้วได้เงินคืนทั้งที่ค่าบริการถูกใช้ไปแล้ว
                $pointsService->adminAdjust(
                    $user,
                    round($moneyNeeded * $pointsPerBaht), // pp เป็นจำนวนเต็ม
                    'add',
                    'แลกเงินใน Wallet '.number_format($moneyNeeded, 2).' บาทเป็นแต้ม เพื่อจ่ายค่ารีเซ็ตรหัสผ่าน',
                    [
                        'source' => 'password_reset',
                        'admin_id' => $admin->id,
                        'money' => $moneyNeeded,
                        'rate' => $pointsPerBaht,
                        'wallet_transaction_id' => $payment->id,
                    ]
                );
            }

            // 2. หักค่าบริการเต็มจำนวนเป็นรายการเดียว
            $charge = $pointsService->spend(
                $user,
                $requiredPoints,
                'password_reset',
                description: 'ค่าบริการรีเซ็ตรหัสผ่านโดยผู้ดูแลระบบ',
                metadata: ['admin_id' => $admin->id],
                allowSuspended: true,
            );
            if ($charge === null) {
                throw new \RuntimeException('แต้มไม่เพียงพอ');
            }

            // อัพเดทรหัสผ่าน
            $user->update([
                'password' => Hash::make($newPassword),
            ]);

            // ลบ password reset tokens ถ้ามี
            DB::table('password_reset_tokens')
                ->where('email', $user->email)
                ->delete();

            DB::commit();

            // Refresh user data
            $user->refresh();

            // Log การกระทำ
            Log::info('Admin reset password for user', [
                'admin_id' => $admin->id,
                'admin_name' => $admin->name,
                'user_id' => $user->id,
                'user_email' => $user->email,
                'points_deducted' => $pointsDeducted,
                'money_deducted' => $moneyDeducted,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'รีเซ็ตรหัสผ่านสำเร็จ',
                'new_password' => $newPassword,
                'points_deducted' => $pointsDeducted,
                'money_deducted' => $moneyDeducted,
                'user_remaining_points' => $user->pp,
                'user_remaining_wallet' => $user->wallet,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Password reset failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการรีเซ็ตรหัสผ่าน',
            ], 500);
        }
    }

    /**
     * Admin รับเงินสดจากสมาชิกแล้วเติมแต้มให้ (1 บาท = 1080 แต้ม, สูงสุด 100 บาทต่อครั้ง)
     * ต้องเป็น Plearnd admin และต้องลง ledger ผ่าน PointsService::adminAdjust
     */
    public function exchangeMoney(User $user, Request $request, PointsService $pointsService)
    {
        $admin = auth()->user();

        if (! $admin || ! $admin->isPlearndAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์ในการเติมแต้ม',
            ], 403);
        }

        $validated = $request->validate([
            'money' => 'required|numeric|min:0.01|max:100',
        ], [
            'money.max' => 'เติมได้สูงสุด 100 บาทต่อครั้ง',
        ]);

        $money = (float) $validated['money'];
        $points = $money * 1080;

        $transaction = $pointsService->adminAdjust(
            $user,
            $points,
            'add',
            "แลกเงินสด {$money} บาทเป็นแต้ม โดยแอดมิน #{$admin->id}",
            [
                'source' => 'cash_exchange',
                'admin_id' => $admin->id,
                'money' => $money,
                'rate' => 1080,
            ]
        );

        Log::info('Admin exchanged cash for points', [
            'admin_id' => $admin->id,
            'user_id' => $user->id,
            'money' => $money,
            'points' => $points,
            'transaction_id' => $transaction->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'เพิ่มแต้มเสร็จสมบูรณ์',
            'pp' => $transaction->balance_after,
        ], 200);
    }

    /**
     * Admin รับเงินสดจากสมาชิกแล้วเติมเข้า Wallet (บาท) — สูงสุด 1,000 บาทต่อครั้ง
     * เติมได้เสมอแม้สมาชิกจะมีเงิน/แต้มสะสมพออยู่แล้ว
     * ต้องเป็น Plearnd admin และต้องลง ledger ผ่าน WalletService::adminAdjust
     */
    public function topUpWallet(User $user, Request $request, WalletService $walletService)
    {
        $admin = auth()->user();

        if (! $admin || ! $admin->isPlearndAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่มีสิทธิ์ในการเติมเงินเข้า Wallet',
            ], 403);
        }

        $validated = $request->validate([
            'money' => 'required|numeric|min:0.01|max:1000',
        ], [
            'money.max' => 'เติมได้สูงสุด 1,000 บาทต่อครั้ง',
        ]);

        $money = round((float) $validated['money'], 2);

        $transaction = $walletService->adminAdjust(
            $user,
            $money,
            'add',
            "รับเงินสด {$money} บาท เติมเข้า Wallet โดยแอดมิน #{$admin->id}"
        );

        Log::info('Admin topped up user wallet', [
            'admin_id' => $admin->id,
            'user_id' => $user->id,
            'money' => $money,
            'transaction_id' => $transaction->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'เติมเงินเข้า Wallet เสร็จสมบูรณ์',
            'wallet' => (float) $transaction->balance_after,
        ], 200);
    }

    public function destroy(User $user)
    {
        if ($user->id === 1) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถลบผู้ดูแลระบบได้',
            ]);
        }

        // $user->academies()->delete();

        // AcademyMember::where('user_id', $user->id)->delete();
        // Course::where('user_id', $user->id)->delete();
        // CourseGroup::where('user_id', $user->id)->delete();
        // CourseGroupMember::where('user_id', $user->id)->delete();
        // CourseMember::where('user_id', $user->id)->delete();
        // CourseQuiz::where('user_id', $user->id)->delete();
        // CourseQuizResult::where('user_id', $user->id)->delete();
        // Lesson::where('user_id', $user->id)->delete();

        // Question::where('user_id', $user->id);
        // $questions = Question::where('user_id', $user->id)->get();
        // foreach ($questions as $question) {
        //     $question->answers()->delete();
        // }

        // Post::where('user_id', $user->id)->delete();
        // PostComment::where('user_id', $user->id)->delete();
        // PostLike::where('user_id', $user->id)->delete();
        // PostDislike::where('user_id', $user->id)->delete();
        // PostCommentLike::where('user_id', $user->id)->delete();
        // PostCommentDislike::where('user_id', $user->id)->delete();

        // $user->delete();

        // return response()->json([
        //     'success' => true,
        //     'message' => 'User deleted successfully'
        // ]);

    }
}
