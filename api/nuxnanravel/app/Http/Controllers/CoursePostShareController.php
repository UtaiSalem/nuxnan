<?php

namespace App\Http\Controllers;

use App\Http\Resources\Play\ActivityResource;
use App\Http\Resources\Play\ShareResource;
use App\Models\Activity;
use App\Models\CoursePost;
use App\Models\Share;
use App\Models\User;
use App\Services\FeedPointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CoursePostShareController extends Controller
{
    public function __construct(private FeedPointsService $feedPoints) {}

    /**
     * Share a course post
     */
    public function share(Request $request, $courseId, $id)
    {
        try {
            $user = $request->user();

            // Find course post
            $post = CoursePost::where('id', $id)
                ->where('course_id', $courseId)
                ->first();

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์ในรายวิชานี้',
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
                ->where('shareable_type', 'App\\Models\\CoursePost')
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
                    $user, $pointsRequired, 'course_post_share', $post->id, 'แชร์โพสต์ในรายวิชา',
                    [
                        ['user' => $postAuthor, 'amount' => 18, 'sourceType' => 'course_post_share_reward', 'description' => 'มีผู้แชร์โพสต์ในรายวิชาของคุณ'],
                        ['user' => $superAdmin, 'amount' => 18, 'sourceType' => 'feed_platform_fee', 'description' => 'ส่วนแบ่งระบบจากการแชร์โพสต์ในรายวิชา'],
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
                    'shareable_type' => 'App\\Models\\CoursePost',
                    'shareable_id' => $post->id,
                    'share_comment' => $validated['share_comment'] ?? null,
                    'privacy' => $validated['privacy'] ?? 'public',
                ]);

                // Create activity record pointing to Share (not CoursePost)
                $activityDetails = [
                    'share_comment' => $validated['share_comment'] ?? null,
                    'privacy' => $validated['privacy'] ?? 'public',
                    'original_post_type' => 'CoursePost',
                    'original_post_id' => $post->id,
                    'course_id' => $courseId,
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

                Log::info('Course post shared successfully', [
                    'user_id' => $user->id,
                    'course_id' => $courseId,
                    'post_id' => $post->id,
                    'activity_id' => $activity->id,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'แชร์โพสต์สำเร็จ',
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
            Log::error('Failed to share course post', [
                'error' => $e->getMessage(),
                'course_id' => $courseId,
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
     * Unshare a course post (remove share and activity)
     */
    public function unshare(Request $request, $courseId, $id)
    {
        try {
            $user = $request->user();

            // Find the share record
            $share = Share::where('user_id', $user->id)
                ->where('shareable_type', 'App\\Models\\CoursePost')
                ->where('shareable_id', $id)
                ->first();

            if (! $share) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบการแชร์ของคุณ',
                ], 404);
            }

            // Find course post
            $post = CoursePost::where('id', $id)
                ->where('course_id', $courseId)
                ->first();

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์ในรายวิชานี้',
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

                Log::info('Course post unshared successfully', [
                    'user_id' => $user->id,
                    'course_id' => $courseId,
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
            Log::error('Failed to unshare course post', [
                'error' => $e->getMessage(),
                'course_id' => $courseId,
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
     * Get list of users who shared this course post
     */
    public function shares(Request $request, $courseId, $id)
    {
        try {
            $post = CoursePost::where('id', $id)
                ->where('course_id', $courseId)
                ->first();

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบโพสต์ในรายวิชานี้',
                ], 404);
            }

            // Get all shares for this course post from Share table
            $shares = Share::where('shareable_type', 'App\\Models\\CoursePost')
                ->where('shareable_id', $id)
                ->with('user:id,name,username,profile_photo_path,verified')
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'shares' => ShareResource::collection($shares->items()),
                'total' => $shares->total(),
                'pagination' => [
                    'current_page' => $shares->currentPage(),
                    'last_page' => $shares->lastPage(),
                    'per_page' => $shares->perPage(),
                    'has_more' => $shares->hasMorePages(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get course post shares list', [
                'error' => $e->getMessage(),
                'course_id' => $courseId,
                'post_id' => $id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหลดรายการผู้แชร์',
            ], 500);
        }
    }
}
