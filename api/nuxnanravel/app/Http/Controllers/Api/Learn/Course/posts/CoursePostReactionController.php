<?php

namespace App\Http\Controllers\Api\Learn\Course\posts;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CoursePost;
use App\Services\ReactionPointsService;

class CoursePostReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLike(Course $course, CoursePost $course_post)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'like', auth()->user(), $course_post->user, 'course_post', $course_post->id,
            isReacted: fn () => $course_post->likedPost()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($course_post, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($course_post->dislikedPost()->detach($userId)) {
                    $course_post->decrement('dislikes');
                }

                $course_post->likedPost()->toggle($userId);
                $undo ? $course_post->decrement('likes') : $course_post->increment('likes');
            },
        );

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['undo']
                    ? 'You do not have enough points to unlike (12 points required). / คุณไม่มีพ้อยท์เพียงพอในการยกเลิกไลค์ (ต้องการ 12 แต้ม)'
                    : 'You do not have enough points to like (24 points required). / คุณไม่มีพ้อยท์เพียงพอในการกดถูกใจ (ต้องการ 24 แต้ม)',
            ]);
        }

        return response()->json([
            'success' => true,
        ]);
    }

    public function toggleDislike(Course $course, CoursePost $course_post)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'dislike', auth()->user(), $course_post->user, 'course_post', $course_post->id,
            isReacted: fn () => $course_post->dislikedPost()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($course_post, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($course_post->likedPost()->detach($userId)) {
                    $course_post->decrement('likes');
                }

                $course_post->dislikedPost()->toggle($userId);
                $undo ? $course_post->decrement('dislikes') : $course_post->increment('dislikes');
            },
        );

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['undo']
                    ? 'You do not have enough points to undislike (12 points required). / คุณไม่มีพ้อยท์เพียงพอในการยกเลิกดิสไลค์ (ต้องการ 12 แต้ม)'
                    : 'You do not have enough points to dislike (12 points required). / คุณไม่มีพ้อยท์เพียงพอในการกดไม่ถูกใจ (ต้องการ 12 แต้ม)',
            ]);
        }

        return response()->json([
            'success' => true,
        ]);
    }
}
