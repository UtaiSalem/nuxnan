<?php

namespace App\Http\Controllers\Api\Earn;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Earn\DonateResource;
use App\Http\Resources\Play\ActivityResource;
use App\Http\Resources\PublicLeaderboardUserResource;
use App\Models\Activity;
use App\Models\Donate;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\DailyClaimCounter;
use App\Services\PointsService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DonateController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Donate::with('donor')->latest();

        if ($request->filled('status')) {
            $query->where('status', (int) $request->status);
        }

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q
                ->where('donor_name', 'like', "%{$search}%")
                ->orWhere('id', $search)
                ->orWhere('transaction_id', 'like', "%{$search}%"));
        }

        $perPage = min((int) $request->get('per_page', 15), 100);
        $donates = $query->paginate($perPage)->withQueryString();

        $stats = [
            'total' => Donate::count(),
            'pending' => Donate::where('status', 0)->count(),
            'approved' => Donate::where('status', 1)->count(),
            'rejected' => Donate::where('status', 2)->count(),
        ];

        return response()->json([
            'donates' => DonateResource::collection($donates)->response()->getData(true),
            'stats' => $stats,
        ]);
    }

    public function show(Donate $donate)
    {
        return response()->json([
            'success' => true,
            'donate' => new DonateResource($donate->load(['donor', 'recipients'])),
        ]);
    }

    public function update(Request $request, Donate $donate)
    {
        $validated = $request->validate([
            'donor_name' => 'sometimes|nullable|string|max:255',
            'notes' => 'sometimes|nullable|string|max:1000',
            'review_note' => 'sometimes|nullable|string|max:1000',
        ]);

        $donate->update($validated);

        return response()->json([
            'success' => true,
            'donate' => new DonateResource($donate->fresh('donor')),
        ]);
    }

    public function destroy(Donate $donate)
    {
        $donate->delete(); // soft delete

        return response()->json([
            'success' => true,
            'message' => 'ลบรายการแล้ว',
        ]);
    }

    public function bulkReview(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:donates,id',
            'action' => 'required|in:approve,reject',
        ]);

        $status = $data['action'] === 'approve' ? 1 : 2;

        $affected = Donate::whereIn('id', $data['ids'])
            ->where('status', 0) // เฉพาะ pending เท่านั้น
            ->update([
                'status' => $status,
                'approved_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'affected' => $affected,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     * รองรับทั้งผู้ใช้ที่ login และไม่ได้ login (anonymous)
     * payment_method: slip, wallet, points
     */
    public function store(Request $request)
    {
        $user = auth()->user() ?? auth('api')->user();

        $isAnonymousRequested = $request->boolean('is_anonymous', false);
        $isAnonymous = $isAnonymousRequested || ! $user;
        $paymentMethod = $request->input('payment_method', 'slip');

        // กำหนด validation rules - anonymous ต้องมี slip เสมอ
        $rules = [
            'amounts' => 'required|numeric|min:1',
            'transfer_date' => 'required',
            'transfer_time' => 'required',
            'payment_method' => 'nullable|in:slip,wallet,points',
            'donor_name' => 'nullable|string|max:255',
            'slip' => ($isAnonymous || $paymentMethod === 'slip') ? 'required|image|mimes:jpg,jpeg,png,gif|max:2048' : 'nullable|image|mimes:jpg,jpeg,png,gif|max:2048',
        ];

        $validated = $request->validate($rules);

        // Anonymous ต้องใช้ slip เท่านั้น
        if ($isAnonymous && $paymentMethod !== 'slip') {
            return response()->json([
                'success' => false,
                'message' => 'กรุณาเข้าสู่ระบบเพื่อใช้วิธีการชำระนี้',
            ], 401);
        }

        try {
            DB::beginTransaction();
            if ($user) {
                $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            }
            $slip_filename = null;
            if ($request->hasFile('slip')) {
                $slip_file = $request->file('slip');
                $slip_filename = uniqid().'.'.$slip_file->getClientOriginalExtension();
                Storage::disk('local')->putFileAs('images/donates', $slip_file, $slip_filename);
            }

            $donate = new Donate;

            // กำหนดข้อมูลผู้บริจาค
            if ($isAnonymous) {
                $donate->user_id = null;
                $donate->donor_id = null;
                $donate->donor_name = 'ไม่ประสงค์ออกนาม';
            } else {
                $donate->user_id = $user->id;
                $donate->donor_id = $user->id;
                $donate->donor_name = $request->input('donor_name', $user->name);
            }

            $donate->amounts = $validated['amounts'];
            $donate->transfer_date = Carbon::parse($request->transfer_date);
            $donate->transfer_time = $validated['transfer_time'];
            $donate->slip = $slip_filename ?? '';
            $donate->remaining_points = $validated['amounts'] * config('economy.donation_pp_per_baht');
            $donate->payment_method = $paymentMethod;

            // จัดการตาม payment_method
            switch ($paymentMethod) {
                case 'slip':
                    // มี slip = รอตรวจสอบจาก admin
                    $donate->status = 0; // Pending
                    break;

                case 'wallet':
                    // หักจาก wallet
                    if ($user->wallet < $validated['amounts']) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'ยอดเงินในกระเป๋าไม่เพียงพอ',
                            'wallet_balance' => $user->wallet,
                        ], 402);
                    }
                    $donate->status = 1; // Approved
                    $donate->save(); // ต้องมี id ก่อน แถวประวัติ Wallet จึงอ้างถึงรายการบริจาคได้
                    $payment = app(WalletService::class)->deductForPurchase(
                        $user,
                        number_format((float) $validated['amounts'], 2, '.', ''),
                        'donation',
                        'บริจาคสนับสนุน #'.$donate->id,
                        ['donate_id' => $donate->id],
                        allowSuspended: true,
                    );
                    if ($payment === null) {
                        throw new \RuntimeException('ยอดเงินในกระเป๋าไม่เพียงพอ');
                    }
                    break;

                case 'points':
                    // หักจากแต้มสะสม (pp) - อัตราแลกเปลี่ยน: 1 บาท = 100 แต้ม
                    $pointsRequired = $validated['amounts'] * config('economy.donation_pp_per_baht');
                    if ($user->pp < $pointsRequired) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'แต้มสะสมไม่เพียงพอ',
                            'points_balance' => $user->pp,
                            'points_required' => $pointsRequired,
                        ], 402);
                    }
                    $pointsService = app(PointsService::class);
                    if (! $pointsService->spend($user, $pointsRequired, 'donation_payment', $donate->id)) {
                        throw new \RuntimeException('แต้มสะสมไม่เพียงพอ');
                    }
                    $donate->status = 1; // Approved
                    break;
            }

            $donate->save();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'สร้างการสนับสนุนสำเร็จ',
                'donate' => new DonateResource($donate),
                'payment_method' => $paymentMethod,
            ]);

        } catch (\Throwable $th) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด: '.$th->getMessage(),
            ], 500);
        }
    }

    // ... (skip unchanged methods)
    // get donor
    public function getDonor(User $user)
    {
        return response()->json([
            'success' => true,
            'donor' => new PublicLeaderboardUserResource($user),
        ]);
    }

    // receive
    public function receive(Donate $donate)
    {
        if ($donate->status !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'รายการนี้ถูกดำเนินการไปแล้ว',
            ], 409);
        }

        $donate->update([
            'status' => 1,
            'approved_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'donate' => new DonateResource($donate->load('donor')),
        ], 200);
    }

    // reject
    public function reject(Donate $donate)
    {
        if ($donate->status !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'รายการนี้ถูกดำเนินการไปแล้ว',
            ], 409);
        }

        $donate->update([
            'status' => 2,
            'approved_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'donate' => new DonateResource($donate->load('donor')),
        ], 200);
    }

    // get donate
    public function getDonate(Donate $donate)
    {
        try {
            return DB::transaction(function () use ($donate) {
                $donate = Donate::whereKey($donate->id)->lockForUpdate()->firstOrFail();
                // ตรวจสอบสถานะการอนุมัติ (status: 0=รอ, 1=อนุมัติ, 2=ปฏิเสธ)
                if ($donate->status !== 1) {
                    $statusMessage = match ($donate->status) {
                        0 => 'การสนับสนุนนี้ยังรอการตรวจสอบและอนุมัติจากแอดมิน',
                        2 => 'การสนับสนุนนี้ถูกปฏิเสธ',
                        default => 'การสนับสนุนนี้ยังไม่พร้อมใช้งาน',
                    };

                    return response()->json([
                        'success' => false,
                        'donate' => new DonateResource($donate->load('donor')),
                        'message' => $statusMessage,
                        'pending_approval' => $donate->status === 0,
                    ]);
                }

                if ($donate->remaining_points < config('economy.claim_cost')) {
                    return response()->json([
                        'success' => false,
                        'donate' => new DonateResource($donate->load('donor')),
                        'message' => 'การสนับสนุนนี้หมดแล้ว',
                    ]);
                }
                if ($donate->remaining_points >= config('economy.claim_cost')) {
                    $authUser = User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();

                    // ตรวจสอบจำนวนครั้งที่รับแต้มจาก donate นี้ในวันนี้ (จำกัด 10 ครั้ง/คน/วัน/การสนับสนุน)
                    $todayReceiveCount = $donate->recipients()
                        ->where('user_id', $authUser->id)
                        ->whereDate('donate_recipients.created_at', Carbon::today())
                        ->count();

                    if ($todayReceiveCount >= config('economy.claim_cap_per_donation_per_day')) {
                        return response()->json([
                            'success' => false,
                            'donate' => new DonateResource($donate->load('donor')),
                            'message' => 'คุณได้รับแต้มจากการสนับสนุนนี้ครบ '.config('economy.claim_cap_per_donation_per_day').' ครั้งแล้วในวันนี้ กรุณารอวันใหม่',
                            'daily_limit_reached' => true,
                            'today_count' => $todayReceiveCount,
                        ]);
                    }

                    $globalReceiveCount = DailyClaimCounter::since($authUser->id, Carbon::today());
                    if ($globalReceiveCount >= config('economy.claim_cap_total_per_day')) {
                        return response()->json(['success' => false, 'donate' => new DonateResource($donate->load('donor')), 'message' => 'คุณได้รับแต้มจากการสนับสนุนทั้งหมดครบ '.config('economy.claim_cap_total_per_day').' ครั้งแล้วในวันนี้ กรุณารอวันใหม่', 'daily_limit_reached' => true, 'today_count' => $globalReceiveCount]);
                    }

                    $platform = User::where('personal_code', config('economy.platform_personal_code'))->lockForUpdate()->first();
                    if (! $platform) {
                        throw new \RuntimeException('ไม่พบบัญชีแพลตฟอร์มสำหรับรับแต้มสนับสนุน');
                    }

                    $donate->recipients()->attach($authUser->id);

                    $donate->decrement('remaining_points', config('economy.claim_cost'));

                    $pointsService = app(PointsService::class);
                    $pointsService->earn($authUser, config('economy.claim_reward_claimer'), 'donation_claim', $donate->id);
                    $suggester = User::where('personal_code', $authUser->suggester_code)->lockForUpdate()->first();
                    if ($suggester && $suggester->id !== $authUser->id) {
                        $pointsService->earn($suggester, config('economy.claim_reward_suggester'), 'donation_referral', $donate->id);
                    } else {
                        $pointsService->earn($platform, config('economy.claim_reward_suggester'), 'donation_platform_fallback', $donate->id);
                        $platform = User::whereKey($platform->id)->lockForUpdate()->firstOrFail();
                    }
                    $pointsService->earn($platform, config('economy.claim_reward_platform'), 'donation_platform', $donate->id);

                    $activity = new Activity;
                    $activity->user_id = $authUser->id;
                    $activity->activity_type = ActivityType::RECEIVE_DONATION->value;
                    $activity->activityable()->associate($donate->donateRecipients()->where('user_id', $authUser->id)->latest()->first());
                    $activity->save();

                    $donate->refresh();

                    return response()->json([
                        'success' => true,
                        'donate' => new DonateResource($donate->load('donor')),
                        'activity' => new ActivityResource($activity),
                    ]);
                } else {
                    return response()->json([
                        'success' => false,
                        'donate' => new DonateResource($donate->load('donor')),
                        'message' => 'การสนับสนุนนี้หมดแล้ว',
                    ]);
                }
            });
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถสนับสนุนได้',
                'error' => $th->getMessage(),
            ]);
        }
    }

    /**
     * Get all available donations for public view.
     */
    public function allAvailableDonates()
    {
        $donates = Donate::latest()
            ->where('status', 1)
            ->with(['donor'])
            ->paginate(12);

        // Manually structure response to match frontend expectations
        return response()->json([
            'donates' => [
                'data' => DonateResource::collection($donates)->resolve(),
                'links' => [
                    'first' => $donates->url(1),
                    'last' => $donates->url($donates->lastPage()),
                    'prev' => $donates->previousPageUrl(),
                    'next' => $donates->nextPageUrl(),
                ],
                'meta' => [
                    'current_page' => $donates->currentPage(),
                    'from' => $donates->firstItem(),
                    'last_page' => $donates->lastPage(),
                    'per_page' => $donates->perPage(),
                    'to' => $donates->lastItem(),
                    'total' => $donates->total(),
                ],
            ],
        ]);
    }

    public function downloadSlip(Donate $donate)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasAnyRole(['ADMIN', 'PLEARND_ADMIN'])), 403);
        $path = 'images/donates/'.basename((string) $donate->getRawOriginal('slip'));
        abort_unless($donate->getRawOriginal('slip') && Storage::disk('local')->exists($path), 404);
        app(AuditLogService::class)->log('donation.slip_viewed', $donate, [], [], 'earn', ['admin_id' => $user->id]);

        return Storage::disk('local')->response($path, basename($path));
    }

    /**
     * Get donations for dashboard widget (limited count).
     */
    public function widget()
    {
        $donates = Donate::query()
            ->with('donor')
            ->select([
                'id',
                'donor_id',
                'donor_name',
                'amounts',
                'slip',
                'transfer_date',
                'transfer_time',
                'remaining_points',
                'status',
                'payment_method',
                'created_at',
                'updated_at',
            ])
            ->where('status', 1)
            ->where('remaining_points', '>', 0)
            ->latest()
            ->take(10)
            ->get();

        return response()->json([
            'donates' => DonateResource::collection($donates),
        ]);
    }

    /**
     * Get donation history for the authenticated user.
     */
    public function history()
    {
        $donates = Donate::where('donor_id', auth()->id())
            ->with('donor')
            ->latest()
            ->paginate(12);

        return response()->json([
            'donates' => DonateResource::collection($donates),
        ]);
    }
}
