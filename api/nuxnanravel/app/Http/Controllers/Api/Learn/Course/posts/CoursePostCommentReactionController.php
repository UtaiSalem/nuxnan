<?php

namespace App\Http\Controllers\Api\Learn\Course\posts;

use App\Http\Controllers\Controller;
use App\Models\CoursePost;
use App\Models\CoursePostComment;
use App\Services\Feed\CourseBoardAccess;
use App\Services\ReactionPointsService;

class CoursePostCommentReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLikeComment(CoursePostComment $comment)
    {
        $post = CoursePost::find($comment->course_post_id);
        abort_unless($post && CourseBoardAccess::canSeePost(auth()->user(), $post), 404);

        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'like', auth()->user(), $comment->user, 'course_post_comment', $comment->id,
            isReacted: fn () => $comment->comment_likes()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($comment, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($comment->comment_dislikes()->detach($userId)) {
                    $comment->decrement('dislikes');
                }

                $comment->comment_likes()->toggle($userId);
                $undo ? $comment->decrement('likes') : $comment->increment('likes');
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

    public function toggleDislikeComment(CoursePostComment $comment)
    {
        $post = CoursePost::find($comment->course_post_id);
        abort_unless($post && CourseBoardAccess::canSeePost(auth()->user(), $post), 404);

        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'dislike', auth()->user(), $comment->user, 'course_post_comment', $comment->id,
            isReacted: fn () => $comment->comment_dislikes()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($comment, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($comment->comment_likes()->detach($userId)) {
                    $comment->decrement('likes');
                }

                $comment->comment_dislikes()->toggle($userId);
                $undo ? $comment->decrement('dislikes') : $comment->increment('dislikes');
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
