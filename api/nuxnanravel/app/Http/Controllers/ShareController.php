<?php

namespace App\Http\Controllers;

use App\Http\Resources\Play\ShareResource;
use App\Models\AcademyPost;
use App\Models\Activity;
use App\Models\CoursePost;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use App\Services\FeedPointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ShareController extends Controller
{
    public function __construct(private FeedPointsService $feedPoints) {}

    /**
     * Create a new share
     */
    public function store(Request $request)
    {
        try {
            $user = $request->user();

            $validated = $request->validate([
                'shareable_type' => 'required|string|in:Post,CoursePost,AcademyPost',
                'shareable_id' => 'required|integer',
                'share_comment' => 'nullable|string|max:5000',
                'privacy' => 'nullable|string|in:public,friends,private',
            ]);

            // Determine the full class name
            $shareableTypeMap = [
                'Post' => 'App\\Models\\Post',
                'CoursePost' => 'App\\Models\\CoursePost',
                'AcademyPost' => 'App\\Models\\AcademyPost',
            ];

            $shareableType = $shareableTypeMap[$validated['shareable_type']];
            $shareableId = $validated['shareable_id'];

            // Find the shareable item
            $shareable = $shareableType::find($shareableId);
            if (! $shareable) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์ที่ต้องการแชร์',
                ], 404);
            }

            // โพสต์ที่ผู้ยิงไม่มีสิทธิ์เห็น = ตอบเหมือนไม่มีโพสต์นั้น ไม่ใช่ 403
            // 403 จะยืนยันว่า id นี้มีอยู่จริง เปิดทางให้ไล่เดา id ว่าโพสต์ไหนมี/ไม่มี
            if (! $this->canViewShareable($shareable, $user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์ที่ต้องการแชร์',
                ], 404);
            }

            // Prevent sharing own post
            if ($shareable->user_id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณไม่สามารถแชร์โพสต์ของตัวเองได้',
                ], 403);
            }

            // Check if already shared
            $existingShare = Share::where('user_id', $user->id)
                ->where('shareable_type', $shareableType)
                ->where('shareable_id', $shareableId)
                ->first();

            if ($existingShare) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณได้แชร์โพสต์นี้แล้ว',
                ], 400);
            }

            // Check user has enough points
            $pointsRequired = 36;
            $userPoints = $user->pp ?? 0;
            $insufficient = fn (int $userPoints) => response()->json([
                'success' => false,
                'message' => "แต้มของคุณไม่เพียงพอในการแชร์ (ต้องการ {$pointsRequired} แต้ม, มีอยู่ {$userPoints} แต้ม)",
            ], 400);
            if ($userPoints < $pointsRequired) {
                return $insufficient((int) $userPoints);
            }

            // อ่านก่อนเปิด transaction เพื่อให้การล็อกบัญชีเป็นการอ่านครั้งแรกข้างใน
            $postAuthor = $shareable->user;

            DB::beginTransaction();

            try {
                // Create share
                $share = Share::create([
                    'user_id' => $user->id,
                    'shareable_type' => $shareableType,
                    'shareable_id' => $shareableId,
                    'share_comment' => $validated['share_comment'] ?? null,
                    'privacy' => $validated['privacy'] ?? 'public',
                ]);

                // Create activity
                // Map privacy to privacy_settings (1=private, 2=friends, 3=public)
                $privacyMap = ['private' => 1, 'friends' => 2, 'public' => 3];
                $privacySettings = $privacyMap[$validated['privacy'] ?? 'public'] ?? 3;

                $activity = Activity::create([
                    'user_id' => $user->id,
                    'activityable_type' => 'App\\Models\\Share',
                    'activityable_id' => $share->id,
                    'activity_type' => 'share_post',
                    'activity_details' => json_encode([
                        'share_comment' => $validated['share_comment'] ?? null,
                        'privacy' => $validated['privacy'] ?? 'public',
                        'original_post_type' => $validated['shareable_type'],
                        'original_post_id' => $shareableId,
                    ]),
                    'privacy_settings' => $privacySettings,
                ]);

                // ผู้แชร์เสีย 36 · เจ้าของโพสต์ได้ 18
                $source = ['Post' => 'post_share', 'CoursePost' => 'course_post_share', 'AcademyPost' => 'academy_post_share'][$validated['shareable_type']];
                $label = ['Post' => 'โพสต์', 'CoursePost' => 'โพสต์ในรายวิชา', 'AcademyPost' => 'โพสต์ในโรงเรียน'][$validated['shareable_type']];
                $charge = $this->feedPoints->charge(
                    $user, $pointsRequired, $source, $shareable->id, "แชร์{$label}",
                    [['user' => $postAuthor, 'amount' => 18, 'sourceType' => "{$source}_reward", 'description' => "มีผู้แชร์{$label}ของคุณ"]],
                    fn () => [],
                    allowSuspended: true,
                );
                if (! $charge['ok']) {
                    DB::rollBack();

                    return $insufficient($charge['current_pp']);
                }

                // Increment shares count on original post
                $shareable->increment('shares');

                DB::commit();

                // Load relationships
                $share->load(['user', 'shareable', 'activity']);

                Log::info('Share created successfully', [
                    'user_id' => $user->id,
                    'share_id' => $share->id,
                    'shareable_type' => $validated['shareable_type'],
                    'shareable_id' => $shareableId,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'แชร์โพสต์สำเร็จ',
                    'share' => new ShareResource($share),
                    'user_points' => $charge['user_pp'],
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Share creation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการแชร์โพสต์',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a share
     * ลบการแชร์โพสต์โดยไม่กระทบโพสต์ต้นฉบับ
     */
    public function destroy(Request $request, $id)
    {
        try {
            $user = $request->user();

            Log::info('Share deletion attempt', [
                'share_id' => $id,
                'user_id' => $user->id,
            ]);

            $share = Share::with(['shareable', 'activity', 'shareComments'])->find($id);

            if (! $share) {
                Log::warning('Share not found', ['share_id' => $id]);

                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบการแชร์ (ID: '.$id.')',
                ], 404);
            }

            Log::info('Share found', [
                'share_id' => $share->id,
                'share_user_id' => $share->user_id,
                'requesting_user_id' => $user->id,
            ]);

            // Check ownership
            if ($share->user_id !== $user->id) {
                Log::warning('Unauthorized share deletion attempt', [
                    'share_id' => $id,
                    'share_owner' => $share->user_id,
                    'requesting_user' => $user->id,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'คุณไม่มีสิทธิ์ลบการแชร์นี้',
                ], 403);
            }

            DB::beginTransaction();

            try {
                // Get original post (เก็บไว้ก่อนลบ share)
                $shareable = $share->shareable;
                $shareableExists = $shareable ? true : false;

                // 1. ลบ Activity ของการแชร์ (activityable_type = Share)
                if ($share->activity) {
                    $share->activity->delete();
                    Log::info('Share activity deleted', ['activity_id' => $share->activity->id]);
                }

                // 2. ลบ Share Comments ทั้งหมด
                if ($share->shareComments()->count() > 0) {
                    $commentCount = $share->shareComments()->count();
                    $share->shareComments()->delete();
                    Log::info('Share comments deleted', ['count' => $commentCount]);
                }

                // 3. ลบ Likes และ Dislikes
                $share->likedShare()->detach();
                $share->dislikedShare()->detach();

                // 4. ลบ Share record
                $share->delete();

                // 5. ลด shares count ของโพสต์ต้นฉบับ (ไม่ลบโพสต์)
                if ($shareableExists && $shareable) {
                    $shareable->decrement('shares');
                    Log::info('Decremented shares count on original post', [
                        'post_type' => get_class($shareable),
                        'post_id' => $shareable->id,
                        'remaining_shares' => $shareable->shares,
                    ]);
                }

                DB::commit();

                Log::info('Share deleted successfully', [
                    'share_id' => $id,
                    'user_id' => $user->id,
                    'original_post_preserved' => $shareableExists,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'ลบการแชร์สำเร็จ (โพสต์ต้นฉบับยังคงอยู่)',
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Share deletion failed', [
                'share_id' => $id,
                'user_id' => $request->user()->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการลบการแชร์',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get shares for a post
     */
    public function shares(Request $request, $type, $id)
    {
        try {
            $typeMap = [
                'post' => 'App\\Models\\Post',
                'course-post' => 'App\\Models\\CoursePost',
                'academy-post' => 'App\\Models\\AcademyPost',
            ];

            if (! isset($typeMap[$type])) {
                return response()->json([
                    'success' => false,
                    'message' => 'ประเภทโพสต์ไม่ถูกต้อง',
                ], 400);
            }

            // ด่านเดียวกับ store() — รายการแชร์พ่วงเนื้อโพสต์ออกไปด้วย (`with('shareable')`
            // + ShareResource ฝัง CoursePostResource) จึงต้องเช็กสิทธิ์ก่อนเสมอ
            $shareable = $typeMap[$type]::find($id);
            if (! $shareable || ! $this->canViewShareable($shareable, $request->user())) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์',
                ], 404);
            }

            $shares = Share::where('shareable_type', $typeMap[$type])
                ->where('shareable_id', $id)
                ->with(['user', 'shareable'])
                ->latest()
                ->paginate(20);

            return response()->json([
                'success' => true,
                'shares' => ShareResource::collection($shares),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด',
            ], 500);
        }
    }

    /**
     * ผู้ชมเห็นโพสต์ที่กำลังจะแชร์/กำลังดูรายการแชร์ได้ไหม — ด่านเดียวที่ store() กับ shares() ใช้ร่วมกัน
     *
     * ใช้ด่านกลางของแต่ละชนิด ห้ามประกอบเงื่อนไข privacy เองที่นี่:
     * - Post / CoursePost ใช้สโคป `visibleTo()` ตัวเดียวกับฟีดและหน้าโปรไฟล์
     * - AcademyPost ไม่มีสโคป จึงใช้ `Academy::canViewContent()` ตัวเดียวกับ middleware
     *   `academy.visibility:content` (มันกันโรงเรียนที่ถูกเก็บถาวรไว้ในตัวแล้ว)
     *
     * ชนิดที่ไม่รู้จัก = ปฏิเสธ (default deny) ห้ามปล่อยผ่าน
     */
    private function canViewShareable(mixed $shareable, ?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return match (true) {
            $shareable instanceof Post => Post::whereKey($shareable->id)->visibleTo($user)->exists(),
            $shareable instanceof CoursePost => CoursePost::whereKey($shareable->id)->visibleTo($user)->exists(),
            $shareable instanceof AcademyPost => (bool) $shareable->academy?->canViewContent($user),
            default => false,
        };
    }
}
