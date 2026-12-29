<?php

namespace App\Http\Controllers\Api\Learn\Academy;

use App\Http\Controllers\Controller;
use App\Models\Academy;
use App\Models\AcademyPost;
use App\Services\ReactionPointsService;
use Illuminate\Support\Facades\Auth;

class AcademyPostReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    /**
     * Toggle like on an academy post
     */
    public function toggleLike(Academy $academy, AcademyPost $post)
    {
        $user = Auth::user();

        // Check if user is trying to like their own post
        if ($post->user_id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'คุณไม่สามารถกดถูกใจโพสต์ของตัวเองได้',
            ], 400);
        }

        $userId = $user->id;

        $result = $this->reactionPoints->toggle(
            'like', $user, $post->user, 'academy_post', $post->id,
            isReacted: fn () => $post->likedPost()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($post->dislikedPost()->detach($userId)) {
                    $post->decrement('dislikes');
                }

                $post->likedPost()->toggle($userId);
                $undo ? $post->decrement('likes') : $post->increment('likes');
            },
            creditPlatform: false, // โพสต์โรงเรียนไม่เคยส่งส่วนแบ่งเข้าระบบ
        );

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'code' => 'INSUFFICIENT_PP',
                'message' => "แต้มสะสมไม่เพียงพอ (ต้องการ {$result['required']} แต้ม)",
            ], 422);
        }

        if ($result['undo']) {
            return response()->json([
                'success' => true,
                'message' => 'ยกเลิกถูกใจแล้ว',
                'isLiked' => false,
                'likes' => $post->likes,
                'points_used' => 12,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'ถูกใจแล้ว',
            'isLiked' => true,
            'likes' => $post->likes,
            'points_used' => 24,
            'points_to_author' => 12,
        ]);
    }

    /**
     * Toggle dislike on an academy post
     */
    public function toggleDislike(Academy $academy, AcademyPost $post)
    {
        $user = Auth::user();

        // Check if user is trying to dislike their own post
        if ($post->user_id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'คุณไม่สามารถกดไม่ถูกใจโพสต์ของตัวเองได้',
            ], 400);
        }

        $userId = $user->id;

        $result = $this->reactionPoints->toggle(
            'dislike', $user, $post->user, 'academy_post', $post->id,
            isReacted: fn () => $post->dislikedPost()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($post->likedPost()->detach($userId)) {
                    $post->decrement('likes');
                }

                $post->dislikedPost()->toggle($userId);
                $undo ? $post->decrement('dislikes') : $post->increment('dislikes');
            },
            creditPlatform: false, // โพสต์โรงเรียนไม่เคยส่งส่วนแบ่งเข้าระบบ
        );

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'code' => 'INSUFFICIENT_PP',
                'message' => "แต้มสะสมไม่เพียงพอ (ต้องการ {$result['required']} แต้ม)",
            ], 422);
        }

        if ($result['undo']) {
            return response()->json([
                'success' => true,
                'message' => 'ยกเลิกไม่ถูกใจแล้ว',
                'isDisliked' => false,
                'dislikes' => $post->dislikes,
                'points_used' => 12,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'ไม่ถูกใจแล้ว',
            'isDisliked' => true,
            'dislikes' => $post->dislikes,
            'points_used' => 12,
        ]);
    }
}
