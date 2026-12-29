<?php

namespace App\Http\Controllers\Api\Learn\Course\lessons;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\ReactionPointsService;

class CourseLessonReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLike(Course $course, Lesson $lesson)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'like', auth()->user(), $lesson->user, 'lesson', $lesson->id,
            isReacted: fn () => $lesson->likeLesson()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($lesson, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($lesson->dislikeLesson()->detach($userId)) {
                    $lesson->decrement('dislike_count');
                }

                $lesson->likeLesson()->toggle($userId);
                $undo ? $lesson->decrement('like_count') : $lesson->increment('like_count');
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

    public function toggleDislike(Course $course, Lesson $lesson)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'dislike', auth()->user(), $lesson->user, 'lesson', $lesson->id,
            isReacted: fn () => $lesson->dislikeLesson()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($lesson, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($lesson->likeLesson()->detach($userId)) {
                    $lesson->decrement('like_count');
                }

                $lesson->dislikeLesson()->toggle($userId);
                $undo ? $lesson->decrement('dislike_count') : $lesson->increment('dislike_count');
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
