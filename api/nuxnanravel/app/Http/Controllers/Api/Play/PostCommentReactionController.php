<?php

namespace App\Http\Controllers\Api\Play;

use App\Http\Controllers\Controller;
use App\Models\PostComment;
use App\Services\ReactionPointsService;

// use Illuminate\Http\Request;

class PostCommentReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLikePostComment(PostComment $post_comment)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'like', auth()->user(), $post_comment->user, 'post_comment', $post_comment->id,
            isReacted: fn () => $post_comment->likedPostComment()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post_comment, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($post_comment->dislikedPostComment()->detach($userId)) {
                    $post_comment->decrement('dislikes');
                }

                $post_comment->likedPostComment()->toggle($userId);
                $undo ? $post_comment->decrement('likes') : $post_comment->increment('likes');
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

    public function toggleDislikePostComment(PostComment $post_comment)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'dislike', auth()->user(), $post_comment->user, 'post_comment', $post_comment->id,
            isReacted: fn () => $post_comment->dislikedPostComment()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post_comment, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($post_comment->likedPostComment()->detach($userId)) {
                    $post_comment->decrement('likes');
                }

                $post_comment->dislikedPostComment()->toggle($userId);
                $undo ? $post_comment->decrement('dislikes') : $post_comment->increment('dislikes');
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
