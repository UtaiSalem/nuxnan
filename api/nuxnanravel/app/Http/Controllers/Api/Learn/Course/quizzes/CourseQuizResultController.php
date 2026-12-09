<?php

namespace App\Http\Controllers\Api\Learn\Course\quizzes;

use App\Constants\QuizConstants;
use App\Enums\UsageEventType;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use App\Services\AttendanceEligibilityService;
use App\Services\ContentVisibilityService;
use App\Services\CourseLifecycleService;
use App\Services\CoursePointAccountService;
use App\Services\QuizLateFeeService;
use App\Services\UsageEventService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseQuizResultController extends Controller
{
    protected AttendanceEligibilityService $eligibilityService;

    protected ContentVisibilityService $visibility;

    public function __construct(AttendanceEligibilityService $eligibilityService, ContentVisibilityService $visibility, protected CoursePointAccountService $coursePointService)
    {
        $this->eligibilityService = $eligibilityService;
        $this->visibility = $visibility;
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Course $course, CourseQuiz $quiz, Request $request)
    {
        $user = auth()->user();
        $isCourseAdmin = $course->isAdmin($user);

        abort_if((int) $quiz->course_id !== (int) $course->id, 404);

        // Policy: only approved members may take a quiz.
        if (! $course->canAnswerQuestions($user)) {
            return response()->json([
                'status' => false,
                'code' => 'NOT_COURSE_MEMBER',
                'message' => 'เฉพาะสมาชิกรายวิชาเท่านั้นที่ทำแบบทดสอบได้ กรุณาสมัครเข้ารายวิชาก่อน',
            ], 403);
        }

        // Visibility guard for students
        if (! $isCourseAdmin) {
            $this->visibility->assertVisibleOrFail($quiz, $user, 403);

            if (! $this->visibility->isQuizOpen($quiz)) {
                return $this->visibility->quizNotOpenResponse($quiz);
            }

            $member = $course->courseMembers()->where('user_id', $user->id)->first();
            if ($member) {
                $eligibilityInfo = $this->eligibilityService->canTakeExam($member);
                if (! $eligibilityInfo['can_take_exam'] && $eligibilityInfo['eligibility_status'] !== 'unlocked') {
                    return response()->json([
                        'status' => false,
                        'message' => ! empty($eligibilityInfo['reasons'])
                            ? implode(', ', $eligibilityInfo['reasons'])
                            : 'คุณยังไม่มีสิทธิ์ทำข้อสอบนี้',
                        'eligibility' => $eligibilityInfo,
                    ], 403);
                }
            }
        }

        $quizResult = $course->courseQuizResults()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $isCourseAdmin) {
            $decision = app(CourseLifecycleService::class)->canWorkOnQuiz($course, $member, $quiz, $quizResult);
            if (! $decision->allowed) {
                return response()->json([
                    'success' => false,
                    'status' => false,
                    'code' => $decision->reasonCode,
                    'message' => $decision->message,
                ], 422);
            }
        }

        if ($quizResult) {
            $updates = [
                'status' => 0,
                'started_at' => date('Y-m-d H:i:s'),
                'completed_at' => null,
            ];

            $quizResult->update($updates);

            return response()->json([
                'status' => true,
                'quizResult' => $quizResult,
            ], 201);

        } else {
            if (! $isCourseAdmin) {
                return DB::transaction(function () use ($course, $quiz, $user, $request) {
                    $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $existing = $course->courseQuizResults()->where('quiz_id', $quiz->id)->where('user_id', $user->id)->first();
                    if ($existing) {
                        return response()->json(['status' => true, 'quizResult' => $existing, 'late_fee' => null], 201);
                    }

                    $freshQuiz = CourseQuiz::whereKey($quiz->id)->firstOrFail();
                    $freshMember = $course->courseMembers()->where('user_id', $user->id)->first();
                    $fees = app(QuizLateFeeService::class);
                    $lateFee = $fees->assess($freshQuiz, $lockedUser, $freshMember, false);
                    if ($lateFee['status'] === 'due') {
                        if ($this->acceptedLateFee($request) !== $lateFee['amount']) {
                            return response()->json([
                                'success' => false, 'status' => false,
                                'code' => 'LATE_FEE_CONFIRM_REQUIRED',
                                'message' => "ข้อสอบชุดนี้เลยกำหนดส่งแล้ว การเริ่มทำครั้งแรกมีค่าทำหลังกำหนด {$lateFee['amount']} แต้ม",
                                'late_fee' => $lateFee,
                            ], 409);
                        }
                        $lateFee = $fees->charge($freshQuiz, $lockedUser, $lateFee);
                    }

                    $quizResult = CourseQuizResult::create([
                        'user_id' => $user->id,
                        'course_id' => $course->id,
                        'quiz_id' => $quiz->id,
                        'status' => 0,
                        'started_at' => date('Y-m-d H:i:s'),
                    ]);

                    return response()->json(['status' => true, 'quizResult' => $quizResult, 'late_fee' => $lateFee], 201);
                });
            }

            $quizResult = CourseQuizResult::create([
                'user_id' => $user->id,
                'course_id' => $course->id,
                'quiz_id' => $quiz->id,
                'status' => 0,
                'started_at' => date('Y-m-d H:i:s'),
            ]);

            return response()->json([
                'status' => true,
                'quizResult' => $quizResult,
            ], 201);
        }

    }

    /** The exact integer amount confirmed by the student, or null for invalid input. */
    private function acceptedLateFee(Request $request): ?int
    {
        $v = $request->input('accept_late_fee');
        if (is_int($v)) {
            return $v >= 0 ? $v : null;
        }
        if (is_string($v) && $v !== '' && ctype_digit($v)) {
            return (int) $v;
        }

        return null;
    }

    public function update(Course $course, CourseQuiz $quiz, CourseQuizResult $result, Request $request)
    {
        $user = auth()->user();
        $isCourseAdmin = $course->isAdmin($user);

        abort_if((int) $quiz->course_id !== (int) $course->id
            || (int) $result->quiz_id !== (int) $quiz->id
            || (int) $result->course_id !== (int) $course->id, 404);

        // Ensure the result belongs to the user
        if ($result->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Visibility guard for students (cannot finalize attempt on inactive quiz)
        if (! $isCourseAdmin) {
            $this->visibility->assertVisibleOrFail($quiz, $user, 403);

            if (! $this->visibility->isQuizOpen($quiz)) {
                return $this->visibility->quizNotOpenResponse($quiz);
            }
        }

        $data = [];

        if ($request->has('finalize') && $request->finalize == true) {
            $data['completed_at'] = now();
            CourseQuizResult::whereKey($result->id)
                ->whereNotNull('retake_unlocked_at')
                ->whereNull('retake_used_at')
                ->update(['retake_used_at' => now()]);
        }

        if ($request->has('duration')) {
            $data['duration'] = $request->duration;
        }

        // Recalculate score, percentage, and status to ensure accuracy on completion
        $quizUserAnswers = UserAnswerQuestion::where('user_id', auth()->id())
            ->where('quiz_id', $quiz->id)
            ->get();

        $data['score'] = $quizUserAnswers->sum('points');
        $data['attempted_questions'] = $quizUserAnswers->count();
        $data['correct_answers'] = $quizUserAnswers->filter(fn ($a) => $a->points > 0)->count();
        $data['incorrect_answers'] = $quizUserAnswers->filter(fn ($a) => $a->points == 0)->count();
        $quizTotalScore = $quiz->effectiveTotalScore();
        $data['percentage'] = $quizTotalScore > 0
            ? round(($data['score'] / $quizTotalScore) * 100, 2)
            : 0;
        $data['status'] = $data['percentage'] >= $quiz->passing_score
            ? QuizConstants::STATUS_PASSED
            : QuizConstants::STATUS_FAILED;

        $result->update($data);
        $result->refresh();

        // Fire gamification events if finalized
        if ($request->has('finalize') && $request->finalize == true) {
            UsageEventService::fire(auth()->user(), UsageEventType::QUIZ_SUBMIT->value, 'quiz', $quiz->id, [
                'score' => $data['score'],
                'percentage' => $data['percentage'],
                'status' => $data['status'],
            ]);

            if ($data['status'] === QuizConstants::STATUS_PASSED) {
                UsageEventService::fire(auth()->user(), UsageEventType::QUIZ_PASS->value, 'quiz', $quiz->id);
            }
        }

        $reward = null;
        if ($request->has('finalize') && $request->finalize == true && $data['percentage'] >= 100) {
            $reward = $this->coursePointService->grantQuizCompletionReward($quiz, $user, "quiz_reward:{$quiz->id}:{$user->id}");
        }

        return response()->json([
            'success' => true,
            'quizResult' => $result,
            'reward' => $reward,
        ]);
    }
}
