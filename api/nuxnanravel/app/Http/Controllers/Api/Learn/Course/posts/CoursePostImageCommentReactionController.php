<?php

namespace App\Http\Controllers\Api\Learn\Course\posts;

use App\Http\Controllers\Controller;
use App\Models\CoursePost;
use App\Models\CoursePostImage;
use App\Models\CoursePostImageComment;
use App\Services\Feed\CourseBoardAccess;
use App\Services\ReactionPointsService;
use Illuminate\Http\Request;

class CoursePostImageCommentReactionController extends Controller
{
    /** หน้านี้บังคับให้มีมากกว่า 24 แต้มทุกปุ่ม */
    private const MINIMUM_BALANCE = 25;

    /** หน้านี้คิดค่าสลับจากปุ่มตรงข้ามเพิ่ม เข้าระบบ */
    private const SWITCH_FEE = 12;

    public function __construct(private ReactionPointsService $reactionPoints) {}

    public function toggleLikeComment(Request $request)
    {
        $comment = $request->route('comment');
        $comment = $comment instanceof CoursePostImageComment ? $comment : CoursePostImageComment::find($comment);
        abort_unless($comment, 404);
        $image = CoursePostImage::find($comment->course_post_image_id);
        $post = $image ? CoursePost::find($image->course_post_id) : null;
        abort_unless($post && CourseBoardAccess::canSeePost(auth()->user(), $post), 404);

        $userId = auth()->id();

        try {
            $result = $this->reactionPoints->toggle(
                'like', auth()->user(), $comment->user, 'course_post_image_comment', $comment->id,
                isReacted: fn () => $comment->liked()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($comment, $userId) {
                    // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                    if ($comment->disliked()->detach($userId)) {
                        $comment->decrement('dislikes');
                    }

                    $comment->liked()->toggle($userId);
                    $undo ? $comment->decrement('likes') : $comment->increment('likes');
                },
                minimumBalance: self::MINIMUM_BALANCE,
                switchFee: fn () => $comment->disliked()->where('user_id', $userId)->exists() ? self::SWITCH_FEE : 0,
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have enough points to like this post. / คุณไม่มีพ้อยท์เพียงพอในการกดถูกใจโพสต์นี้ กรุณาสะสมแต้มเพิ่มเติม',
                ]);
            }

            return response()->json([
                'success' => true,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => 'Error: '.$th->getMessage(),
            ]);
        }
    }

    public function toggleDislikeComment(Request $request)
    {
        $comment = $request->route('comment');
        $comment = $comment instanceof CoursePostImageComment ? $comment : CoursePostImageComment::find($comment);
        abort_unless($comment, 404);
        $image = CoursePostImage::find($comment->course_post_image_id);
        $post = $image ? CoursePost::find($image->course_post_id) : null;
        abort_unless($post && CourseBoardAccess::canSeePost(auth()->user(), $post), 404);

        $userId = auth()->id();

        try {
            $result = $this->reactionPoints->toggle(
                'dislike', auth()->user(), $comment->user, 'course_post_image_comment', $comment->id,
                isReacted: fn () => $comment->disliked()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($comment, $userId) {
                    // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                    if ($comment->liked()->detach($userId)) {
                        $comment->decrement('likes');
                    }

                    $comment->disliked()->toggle($userId);
                    $undo ? $comment->decrement('dislikes') : $comment->increment('dislikes');
                },
                minimumBalance: self::MINIMUM_BALANCE,
                switchFee: fn () => $comment->liked()->where('user_id', $userId)->exists() ? self::SWITCH_FEE : 0,
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have enough points to dislike this post. / คุณไม่มีพ้อยท์เพียงพอในการกดไม่ถูกใจโพสต์นี้ กรุณาสะสมแต้มเพิ่มเติม',
                ]);
            }

            return response()->json([
                'success' => true,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'message' => 'Error: '.$th->getMessage(),
            ]);
        }
    }
}
