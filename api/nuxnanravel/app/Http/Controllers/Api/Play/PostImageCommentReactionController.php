<?php

namespace App\Http\Controllers\Api\Play;

use App\Http\Controllers\Controller;
use App\Models\PostImageComment;
use App\Services\ReactionPointsService;

class PostImageCommentReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLikePostImageComment(PostImageComment $post_image_comment)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'like', auth()->user(), $post_image_comment->user, 'post_image_comment', $post_image_comment->id,
            isReacted: fn () => $post_image_comment->liked()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post_image_comment, $userId) {
                // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                if ($post_image_comment->disliked()->detach($userId)) {
                    $post_image_comment->decrement('dislikes');
                }

                $post_image_comment->liked()->toggle($userId);
                $undo ? $post_image_comment->decrement('likes') : $post_image_comment->increment('likes');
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

    public function toggleDislikePostImageComment(PostImageComment $post_image_comment)
    {
        $userId = auth()->id();

        $result = $this->reactionPoints->toggle(
            'dislike', auth()->user(), $post_image_comment->user, 'post_image_comment', $post_image_comment->id,
            isReacted: fn () => $post_image_comment->disliked()->where('user_id', $userId)->exists(),
            apply: function (bool $undo) use ($post_image_comment, $userId) {
                // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                if ($post_image_comment->liked()->detach($userId)) {
                    $post_image_comment->decrement('likes');
                }

                $post_image_comment->disliked()->toggle($userId);
                $undo ? $post_image_comment->decrement('dislikes') : $post_image_comment->increment('dislikes');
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
