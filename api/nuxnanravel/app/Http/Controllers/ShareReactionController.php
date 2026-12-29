<?php

namespace App\Http\Controllers;

use App\Models\Share;
use App\Services\ReactionPointsService;
use Illuminate\Http\Request;

class ShareReactionController extends Controller
{
    public function __construct(private ReactionPointsService $reactionPoints) {}

    /**
     * Toggle like on a share
     */
    public function toggleLike(Request $request, $id)
    {
        try {
            $user = $request->user();
            $share = Share::find($id);

            if (! $share) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบการแชร์',
                ], 404);
            }

            // Prevent liking own share
            if ($share->user_id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณไม่สามารถกดถูกใจการแชร์ของตัวเองได้',
                ], 403);
            }

            $userId = $user->id;

            $result = $this->reactionPoints->toggle(
                'like', $user, $share->user, 'share', $share->id,
                isReacted: fn () => $share->likedShare()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($share, $userId) {
                    // ถ้ากด dislike อยู่แล้ว ต้องยกเลิก dislike ก่อน
                    if ($share->dislikedShare()->detach($userId)) {
                        $share->decrementDislikes();
                    }

                    $share->likedShare()->toggle($userId);
                    $undo ? $share->decrementLikes() : $share->incrementLikes();
                },
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['undo']
                        ? 'แต้มของคุณไม่เพียงพอในการยกเลิกไลค์ (ต้องการ 12 แต้ม)'
                        : 'แต้มของคุณไม่เพียงพอในการกดถูกใจ (ต้องการ 24 แต้ม)',
                ], 400);
            }

            return response()->json([
                'success' => true,
                'liked' => $share->likedShare()->where('user_id', $user->id)->exists(),
                'likes' => $share->likes,
                'dislikes' => $share->dislikes,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด',
            ], 500);
        }
    }

    /**
     * Toggle dislike on a share
     */
    public function toggleDislike(Request $request, $id)
    {
        try {
            $user = $request->user();
            $share = Share::find($id);

            if (! $share) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบการแชร์',
                ], 404);
            }

            // Prevent disliking own share
            if ($share->user_id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณไม่สามารถกดไม่ถูกใจการแชร์ของตัวเองได้',
                ], 403);
            }

            $userId = $user->id;

            $result = $this->reactionPoints->toggle(
                'dislike', $user, $share->user, 'share', $share->id,
                isReacted: fn () => $share->dislikedShare()->where('user_id', $userId)->exists(),
                apply: function (bool $undo) use ($share, $userId) {
                    // ถ้ากด like อยู่แล้ว ต้องยกเลิก like ก่อน
                    if ($share->likedShare()->detach($userId)) {
                        $share->decrementLikes();
                    }

                    $share->dislikedShare()->toggle($userId);
                    $undo ? $share->decrementDislikes() : $share->incrementDislikes();
                },
                platformKeepsFine: false, // แชร์ไม่เคยส่งค่าปรับของเจ้าของเข้าระบบ
            );

            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'แต้มของคุณไม่เพียงพอ (ต้องการ 12 แต้ม)',
                ], 400);
            }

            return response()->json([
                'success' => true,
                'disliked' => $share->dislikedShare()->where('user_id', $user->id)->exists(),
                'likes' => $share->likes,
                'dislikes' => $share->dislikes,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาด',
            ], 500);
        }
    }
}
