<?php

namespace App\Http\Controllers\Api\Play;

use App\Http\Controllers\Controller;
use App\Http\Resources\Play\PollResource;
use App\Models\Poll;
use App\Models\PollVote;
use App\Services\FeedPointsService;
use App\Services\PointsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PollVoteController extends Controller
{
    public function __construct(private PointsService $points, private FeedPointsService $feedPoints) {}

    public function store(Request $request)
    {
        $request->validate([
            'poll_id' => 'required|integer|exists:polls,id',
            'option_id' => 'required|integer|exists:question_options,id',
        ]);

        $user = $request->user();

        try {
            return DB::transaction(function () use ($request, $user) {
                // ล็อกบัญชีก่อนโพลเสมอ: ปุ่มถูกใจล็อกบัญชีแล้วค่อยแตะแถวโพล (ผ่าน foreign key) ถ้าสลับลำดับจะ deadlock กัน
                // และต้องล็อกครบก่อนอ่านอย่างอื่น เพราะ MySQL ตรึงภาพข้อมูลไว้ที่การอ่านครั้งแรก
                $this->feedPoints->lockUsers($user);
                $poll = Poll::whereKey($request->poll_id)->lockForUpdate()->first();

                if (! $poll) {
                    return $this->reject('ไม่พบโพลนี้', 404);
                }

                // Check if poll is ended
                if ($poll->end_date && now()->isAfter($poll->end_date)) {
                    return $this->reject('โพลนี้สิ้นสุดแล้ว');
                }

                // question_options ใช้ร่วมกับข้อสอบ ต้องเป็นตัวเลือกของโพลนี้เท่านั้น
                $option = $poll->options()->find($request->option_id);
                if (! $option) {
                    return $this->reject('ตัวเลือกนี้ไม่ได้อยู่ในโพล');
                }

                // Check if user already voted
                if ($poll->votes()->where('user_id', $user->id)->exists()) {
                    return $this->reject('คุณได้โหวตในโพลนี้ไปแล้ว');
                }

                $votes = $poll->votes()->count();
                if ($poll->max_votes > 0 && $votes >= $poll->max_votes) {
                    return $this->reject('โพลนี้มีผู้โหวตครบจำนวนแล้ว');
                }

                // Don't distribute more than pool
                $pointsEarned = max(0, min($poll->points_per_vote, $poll->points_pool - $poll->points_distributed));
                if ($pointsEarned > 0) {
                    $this->points->earn($user, $pointsEarned, 'poll_vote_reward', $poll->id, 'แต้มรางวัลจากการโหวตโพล: '.Str::limit((string) $poll->title, 80), allowSuspended: true);
                }

                // Create vote
                $vote = PollVote::create([
                    'poll_id' => $poll->id,
                    'poll_option_id' => $option->id,
                    'user_id' => $user->id,
                    'points_earned' => $pointsEarned,
                ]);

                $poll->update([
                    'points_distributed' => $poll->points_distributed + $pointsEarned,
                    'total_votes' => $votes + 1,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => $pointsEarned > 0
                        ? "โหวตสำเร็จ! คุณได้รับ {$pointsEarned} แต้ม"
                        : 'โหวตสำเร็จ!',
                    'vote' => $vote,
                    'points_earned' => $pointsEarned,
                    'poll' => new PollResource($poll),
                ]);
            });
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'เกิดข้อผิดพลาดในการโหวต: '.$e->getMessage(),
            ], 500);
        }
    }

    private function reject(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
