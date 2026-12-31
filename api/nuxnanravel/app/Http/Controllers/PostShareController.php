<?php

namespace App\Http\Controllers;

use App\Http\Resources\Play\ActivityResource;
use App\Models\Activity;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use App\Services\FeedPointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PostShareController extends Controller
{
    public function __construct(private FeedPointsService $feedPoints) {}

    /**
     * Share a post
     */
    public function share(Request $request, $id)
    {
        try {
            $user = $request->user();

            // Find post
            $post = Post::find($id);
            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์',
                ], 404);
            }

            // โพสต์ที่ผู้ยิงไม่มีสิทธิ์เห็น = ตอบเหมือนไม่มีโพสต์นั้น ไม่ใช่ 403
            // 403 จะยืนยันว่า id นี้มีอยู่จริง เปิดทางให้ไล่เดา id ว่าโพสต์ไหนมี/ไม่มี
            // และ response ของเมธอดนี้พ่วงเนื้อโพสต์ออกไปด้วย (ActivityResource → ShareResource → PostResource)
            if (! $this->canViewPost($post, $user)) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์',
                ], 404);
            }

            // Prevent sharing own post
            if ($post->user_id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณไม่สามารถแชร์โพสต์ของตัวเองได้',
                ], 403);
            }

            // Check if already shared (check Share table, not Activity)
            $existingShare = Share::where('user_id', $user->id)
                ->where('shareable_type', 'App\\Models\\Post')
                ->where('shareable_id', $post->id)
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
                'message' => "แต้มของคุณไม่เพียงพอ\n\nต้องการ: {$pointsRequired} แต้ม\nมีอยู่: {$userPoints} แต้ม\nขาดอีก: ".($pointsRequired - $userPoints).' แต้ม',
            ], 400);
            if ($userPoints < $pointsRequired) {
                return $insufficient((int) $userPoints);
            }

            // Validate request
            $validated = $request->validate([
                'share_comment' => 'nullable|string|max:1000',
                'privacy' => 'nullable|string|in:public,friends,private',
                'tagged_friends' => 'nullable|array',
                'location' => 'nullable|string|max:255',
            ]);

            // อ่านก่อนเปิด transaction เพื่อให้การล็อกบัญชีเป็นคำสั่งแรกข้างใน
            $postAuthor = $post->user;
            $superAdmin = User::find(1);

            DB::beginTransaction();

            try {
                // ผู้แชร์เสีย 36 · เจ้าของโพสต์ได้ 18 · ระบบได้ 18
                $charge = $this->feedPoints->charge(
                    $user, $pointsRequired, 'post_share', $post->id, 'แชร์โพสต์',
                    [
                        ['user' => $postAuthor, 'amount' => 18, 'sourceType' => 'post_share_reward', 'description' => 'มีผู้แชร์โพสต์ของคุณ'],
                        ['user' => $superAdmin, 'amount' => 18, 'sourceType' => 'feed_platform_fee', 'description' => 'ส่วนแบ่งระบบจากการแชร์โพสต์'],
                    ],
                    fn () => [],
                    allowSuspended: true,
                );
                if (! $charge['ok']) {
                    DB::rollBack();

                    return $insufficient($charge['current_pp']);
                }

                // Increment post shares and views
                $post->increment('shares');
                $post->increment('views');

                // Create Share record first
                $share = Share::create([
                    'user_id' => $user->id,
                    'shareable_type' => 'App\\Models\\Post',
                    'shareable_id' => $post->id,
                    'share_comment' => $validated['share_comment'] ?? null,
                    'privacy' => $validated['privacy'] ?? 'public',
                ]);

                // Create activity record pointing to Share (not Post)
                $activityDetails = [
                    'share_comment' => $validated['share_comment'] ?? null,
                    'privacy' => $validated['privacy'] ?? 'public',
                    'original_post_type' => 'Post',
                    'original_post_id' => $post->id,
                ];

                // Map privacy to privacy_settings (1=private, 2=friends, 3=public)
                $privacyMap = ['private' => 1, 'friends' => 2, 'public' => 3];
                $privacySettings = $privacyMap[$validated['privacy'] ?? 'public'] ?? 3;

                $activity = Activity::create([
                    'user_id' => $user->id,
                    'activityable_type' => 'App\\Models\\Share',
                    'activityable_id' => $share->id,
                    'activity_type' => 'share_post',
                    'activity_details' => json_encode($activityDetails),
                    'privacy_settings' => $privacySettings,
                ]);

                DB::commit();

                // Load activity with relationships for response
                $activity->load(['user', 'activityable']);

                Log::info('Post shared successfully', [
                    'user_id' => $user->id,
                    'post_id' => $post->id,
                    'activity_id' => $activity->id,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'แชร์โพสต์อำเร็จ',
                    'activity' => new ActivityResource($activity),
                    'shares' => $post->shares,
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
            Log::error('Failed to share post', [
                'error' => $e->getMessage(),
                'post_id' => $id,
                'user_id' => $request->user()->id ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการแชร์โพสต์',
            ], 500);
        }
    }

    /**
     * Unshare a post (remove share and activity)
     */
    public function unshare(Request $request, $id)
    {
        try {
            $user = $request->user();

            // Find the share record
            $share = Share::where('user_id', $user->id)
                ->where('shareable_type', 'App\\Models\\Post')
                ->where('shareable_id', $id)
                ->first();

            if (! $share) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบการแชร์ของคุณ',
                ], 404);
            }

            // Find post
            $post = Post::find($id);
            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์',
                ], 404);
            }

            DB::beginTransaction();

            try {
                // Delete activity that points to this share
                Activity::where('activityable_type', 'App\\Models\\Share')
                    ->where('activityable_id', $share->id)
                    ->delete();

                // Delete share record
                $share->delete();

                // Decrement post shares count
                if ($post->shares > 0) {
                    $post->decrement('shares');
                }

                DB::commit();

                Log::info('Post unshared successfully', [
                    'user_id' => $user->id,
                    'post_id' => $post->id,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'ยกเลิกการแชร์สำเร็จ',
                    'shares' => $post->shares,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Failed to unshare post', [
                'error' => $e->getMessage(),
                'post_id' => $id,
                'user_id' => $request->user()->id ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการยกเลิกการแชร์',
            ], 500);
        }
    }

    /**
     * Get list of users who shared this post
     */
    public function shares(Request $request, $id)
    {
        try {
            $post = Post::find($id);
            if (! $post || ! $this->canViewPost($post, $request->user())) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์',
                ], 404);
            }

            // Get all shares for this post from Share table
            $shares = Share::where('shareable_type', 'App\\Models\\Post')
                ->where('shareable_id', $id)
                ->with('user:id,name,profile_photo_path')
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'shares' => $shares->items(),
                'total' => $shares->total(),
                'pagination' => [
                    'current_page' => $shares->currentPage(),
                    'last_page' => $shares->lastPage(),
                    'per_page' => $shares->perPage(),
                    'has_more' => $shares->hasMorePages(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get shares list', [
                'error' => $e->getMessage(),
                'post_id' => $id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายการผู้แชร์',
            ], 500);
        }
    }

    /**
     * ผู้ชมเห็นโพสต์นี้ได้ไหม — ด่านเดียวที่ share() กับ shares() ใช้ร่วมกัน
     *
     * ใช้สโคป `Post::visibleTo()` ตัวเดียวกับฟีดและหน้าโปรไฟล์ ซึ่งคุม privacy (1/2/3)
     * และการเผยแพร่ (รวมโพสต์ตั้งเวลาที่ยังไม่ถึงกำหนด) ไว้ในตัวแล้ว
     * ห้ามประกอบเงื่อนไข privacy เองที่นี่
     */
    private function canViewPost(Post $post, ?User $user): bool
    {
        return $user !== null && Post::whereKey($post->id)->visibleTo($user)->exists();
    }
}
