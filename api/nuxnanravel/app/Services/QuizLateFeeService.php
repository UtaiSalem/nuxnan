<?php

namespace App\Services;

use App\Exceptions\AccountEconomyRestrictedException;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\PointsTransaction;
use App\Models\User;
use Carbon\Carbon;

final class QuizLateFeeService
{
    public const SOURCE = 'quiz_late_fee';

    public static function key(int $quizId, int $userId): string
    {
        return "quiz_late_fee:{$quizId}:{$userId}";
    }

    /**
     * Read-only assessment; pass a preloaded paid flag to avoid per-quiz queries.
     *
     * @return array{amount:int, due_at:?string, status:string, reason:?string}
     */
    public function assess(CourseQuiz $quiz, User $user, ?CourseMember $member, bool $hasResult, ?bool $paid = null): array
    {
        $amount = (int) $quiz->late_pp_fine;
        $due = $quiz->end_date ? Carbon::parse($quiz->end_date) : null;
        $assessment = ['amount' => $amount, 'due_at' => $due?->toIso8601String(), 'status' => 'none', 'reason' => null];
        if ($amount <= 0 || ! $due) {
            return $assessment;
        }
        if ($paid ?? PointsTransaction::where('idempotency_key', self::key($quiz->id, $user->id))->exists()) {
            $assessment['status'] = 'paid';
        } elseif ($hasResult) {
            $assessment['status'] = 'not_applicable';
        } elseif (! now()->gt($due)) {
            $assessment['status'] = 'not_due';
        } elseif ($member && $member->enrollment_date && Carbon::parse($member->enrollment_date)->gt($due)) {
            $assessment['status'] = 'exempt';
            $assessment['reason'] = 'enrolled_after_due';
        } elseif ($user->pointsFrozen()) {
            $assessment['status'] = 'exempt';
            $assessment['reason'] = 'points_frozen';
        } elseif ((float) $user->pp < $amount) {
            $assessment['status'] = 'exempt';
            $assessment['reason'] = 'insufficient_points';
        } else {
            $assessment['status'] = 'due';
        }

        return $assessment;
    }

    /** Charge only inside the start transaction, after locking the user and assessing as due. */
    public function charge(CourseQuiz $quiz, User $lockedUser, array $assessment): array
    {
        try {
            $transaction = app(PointsService::class)->spend(
                $lockedUser, $assessment['amount'], self::SOURCE, $quiz->id,
                "ค่าทำข้อสอบหลังกำหนดส่ง (quiz #{$quiz->id})",
                ['quiz_id' => $quiz->id, 'course_id' => $quiz->course_id, 'due_at' => $assessment['due_at']],
                self::key($quiz->id, $lockedUser->id)
            );
        } catch (AccountEconomyRestrictedException $e) {
            return array_replace($assessment, ['status' => 'exempt', 'reason' => 'points_frozen']);
        }

        return array_replace($assessment, [
            'status' => $transaction ? 'paid' : 'exempt',
            'reason' => $transaction ? null : 'insufficient_points',
        ]);
    }
}
