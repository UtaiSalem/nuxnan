<?php

namespace App\Http\Controllers\Api\Learn\Course\questions;

use App\Constants\QuizConstants;
use App\Exceptions\AccountEconomyRestrictedException;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use App\Services\ContentVisibilityService;
use App\Services\CourseLifecycleService;
use App\Services\CourseScoreService;
use App\Services\PointsService;
use App\Services\QuizEfficiencyService;
use Carbon\Carbon;
use DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class UserAnswerQuestionController extends Controller
{
    protected $quizEfficiencyService;

    protected ContentVisibilityService $visibility;

    public function __construct(QuizEfficiencyService $quizEfficiencyService, ContentVisibilityService $visibility)
    {
        $this->quizEfficiencyService = $quizEfficiencyService;
        $this->visibility = $visibility;
    }

    /**
     * Store a new user answer for a question.
     */
    public function store(CourseQuiz $quiz, Question $question, Request $request)
    {
        $user = auth()->user();

        if ($response = $this->guardQuizAnswer($quiz, $question)) {
            return $response;
        }

        // The quiz decides which course the answer belongs to — never the
        // client (a forged course_id would credit the score elsewhere).
        $request->merge(['course_id' => $quiz->course_id]);

        $course = Course::find($quiz->course_id);
        $isCourseAdmin = $course ? $course->isAdmin($user) : false;

        // Visibility guard for students
        if (! $isCourseAdmin) {
            $this->visibility->assertVisibleOrFail($quiz, $user, 403);
        }

        // Validate request data
        $validator = Validator::make($request->all(), [
            'answer_id' => 'required|exists:question_options,id',
            'started_at' => 'nullable|date',
            'course_id' => 'required|exists:courses,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($quiz, $question, $request) {
            // First check if an answer already exists
            $existingAnswer = UserAnswerQuestion::where([
                'user_id' => auth()->id(),
                'question_id' => $question->id,
                'quiz_id' => $quiz->id,
            ])->first();

            // If answer already exists, return error to use update method instead
            if ($existingAnswer) {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณได้ตอบคำถามนี้ไปแล้ว',
                    'existing_answer_id' => $existingAnswer->id,
                    'answer_id' => $existingAnswer->answer_id,
                    'points' => $existingAnswer->points,
                ], 422);
            }

            // Additional validation: check if answer belongs to the question
            if (! $question->options()->where('id', $request->answer_id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'ตัวเลือกที่เลือกไม่ถูกต้องสำหรับคำถามนี้',
                ], 422);
            }

            // Create new answer since none exists
            $selectedOption = QuestionOption::find($request->answer_id);
            $isCorrect = $selectedOption && $selectedOption->is_correct;

            $userAnswerQuestion = UserAnswerQuestion::create([
                'user_id' => auth()->id(),
                'question_id' => $question->id,
                'quiz_id' => $quiz->id,
                'course_id' => $request->course_id,
                'correct_option_id' => $question->correct_option_id, // Keep this for legacy or reference, or set to null if cleaner
                'answer_id' => $request->answer_id,
                'points' => $isCorrect ? $question->points : 0,
            ]);

            // Update quiz results and member scores
            $this->updateCourseQuizResult($quiz, $request->started_at);
            $this->updateCourseMemberScore($quiz->course_id);

            return $this->generateResponse($userAnswerQuestion, $userAnswerQuestion->points);
        });
    }

    /**
     * Update an existing user answer for a question.
     */
    public function update(CourseQuiz $quiz, Question $question, UserAnswerQuestion $answer, Request $request)
    {
        $user = auth()->user();

        if ($response = $this->guardQuizAnswer($quiz, $question)) {
            return $response;
        }

        $course = Course::find($quiz->course_id);
        $isCourseAdmin = $course ? $course->isAdmin($user) : false;

        // Visibility guard for students
        if (! $isCourseAdmin) {
            $this->visibility->assertVisibleOrFail($quiz, $user, 403);
        }

        // Validate request data
        $validator = Validator::make($request->all(), [
            'answer_id' => 'required|exists:question_options,id',
            'started_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($quiz, $question, $answer, $request) {
            // Validate that the answer belongs to the user and question
            if ($answer->user_id !== auth()->id() || $answer->question_id !== $question->id || $answer->quiz_id !== $quiz->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่สามารถแก้ไขคำตอบนี้ได้',
                ], 403);
            }

            // Additional validation: check if answer belongs to the question
            if (! $question->options()->where('id', $request->answer_id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'ตัวเลือกที่เลือกไม่ถูกต้องสำหรับคำถามนี้',
                ], 422);
            }

            // Validate and deduct pp_fine (Plearnd Points) for editing an answer
            $ppFine = (int) ($question->pp_fine ?? 0);

            // Lock the user row so two concurrent edits cannot both pass the
            // balance check and overdraw, then charge through the points
            // ledger (a bare decrement left no PointsTransaction behind).
            $user = User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();

            if ($ppFine > 0) {
                try {
                    $transaction = $user->pp >= $ppFine
                        ? app(PointsService::class)->spend(
                            $user,
                            $ppFine,
                            'quiz_answer_edit',
                            $answer->id,
                            "แก้ไขคำตอบข้อสอบ (quiz #{$quiz->id}, question #{$question->id})",
                            ['quiz_id' => $quiz->id, 'question_id' => $question->id, 'edit_number' => $answer->edit_count + 1],
                        )
                        : null;
                } catch (AccountEconomyRestrictedException $e) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 403);
                }

                if (! $transaction) {
                    return response()->json([
                        'success' => false,
                        'message' => "แต้มสะสมไม่เพียงพอ ต้องใช้ {$ppFine} แต้มในการแก้ไขคำตอบ",
                        'required_pp' => $ppFine,
                        'current_pp' => $user->pp,
                    ], 422);
                }
            }

            $oldAnswer = $answer->answer_id;
            $newAnswer = $request->answer_id;

            // Logic change: Check if the options themselves are marked as correct
            $oldOption = QuestionOption::find($oldAnswer);
            $newOption = QuestionOption::find($newAnswer);

            $isOldAnswerCorrect = $oldOption && $oldOption->is_correct;
            $isNewAnswerCorrect = $newOption && $newOption->is_correct;

            // Update the user's answer record
            $answer->update([
                'answer_id' => $newAnswer,
                'correct_option_id' => $question->correct_option_id,
                'points' => $isNewAnswerCorrect ? $question->points : 0,
                'edit_count' => $answer->edit_count + 1,
            ]);

            // Update quiz result and metrics
            $this->updateQuizResultAndMemberScore($quiz, $answer, $isOldAnswerCorrect, $isNewAnswerCorrect, $question->points, $request->started_at);

            return response()->json([
                'success' => true,
                'message' => 'แก้ไขคำตอบเรียบร้อยแล้ว',
                'authAnswerQuestion' => $answer->id,
                'points' => $answer->points,
                'is_correct' => $isNewAnswerCorrect,
                'pp_deducted' => $ppFine,
                'user_pp' => $user->fresh()->pp,
            ], 200);
        });
    }

    /**
     * Shared guard for answering: the question must belong to this quiz
     * (route binding resolves them independently), and only course admins
     * or approved members may answer.
     */
    private function guardQuizAnswer(CourseQuiz $quiz, Question $question): ?JsonResponse
    {
        if ($question->questionable_type !== $quiz->getMorphClass()
            || (int) $question->questionable_id !== (int) $quiz->id) {
            return response()->json([
                'success' => false,
                'code' => 'QUESTION_NOT_IN_QUIZ',
                'message' => 'ไม่พบคำถามนี้ในแบบทดสอบ',
            ], 404);
        }

        $course = Course::find($quiz->course_id);
        if (! $course || ! $course->canAnswerQuestions(auth()->user())) {
            return response()->json([
                'success' => false,
                'code' => 'NOT_COURSE_MEMBER',
                'message' => 'เฉพาะสมาชิกรายวิชาเท่านั้นที่ทำแบบทดสอบได้ กรุณาสมัครเข้ารายวิชาก่อน',
            ], 403);
        }

        if (! $course->isAdmin(auth()->user()) && ! $this->visibility->isQuizOpen($quiz)) {
            return $this->visibility->quizNotOpenResponse($quiz);
        }

        if (! $course->isAdmin(auth()->user())) {
            $member = $course->courseMembers()->where('user_id', auth()->id())->firstOrFail();
            $result = CourseQuizResult::where('user_id', auth()->id())->where('quiz_id', $quiz->id)->first();
            $decision = app(CourseLifecycleService::class)->canWorkOnQuiz($course, $member, $quiz, $result);
            if (! $decision->allowed) {
                return response()->json([
                    'success' => false,
                    'status' => false,
                    'code' => $decision->reasonCode,
                    'message' => $decision->message,
                ], 422);
            }
            // First late attempts must go through the locked, confirmed start endpoint.
            if (! $result && (int) $quiz->late_pp_fine > 0 && $quiz->end_date && now()->gt(Carbon::parse($quiz->end_date))) {
                return response()->json([
                    'success' => false,
                    'status' => false,
                    'code' => 'QUIZ_START_REQUIRED',
                    'message' => 'กรุณากดเริ่มทำจากหน้าข้อสอบก่อน',
                ], 409);
            }
        }

        return null;
    }

    /**
     * Update or create a course quiz result record.
     */
    private function updateCourseQuizResult($quiz, $started_at = null)
    {
        $courseQuizResult = CourseQuizResult::firstOrCreate(
            [
                'course_id' => $quiz->course_id,
                'user_id' => auth()->id(),
                'quiz_id' => $quiz->id,
            ],
            [
                'started_at' => $started_at ?? now(),
            ]
        );

        // Update quiz metrics (e.g., score, percentage, status)
        $this->updateQuizMetrics($courseQuizResult, $quiz, $started_at);

        return $courseQuizResult;
    }

    /**
     * Update quiz result metrics and course member score after editing an answer.
     */
    private function updateQuizResultAndMemberScore($quiz, $answer, $isOldAnswerCorrect, $isNewAnswerCorrect, $points, $started_at)
    {
        $courseQuizResult = CourseQuizResult::where([
            'course_id' => $answer->course_id,
            'user_id' => $answer->user_id,
            'quiz_id' => $answer->quiz_id,
        ])->first();

        if (! $courseQuizResult) {
            Log::error('Course quiz result not found for answer ID: '.$answer->id);
            throw new \Exception('ไม่พบข้อมูลผลลัพธ์การทำแบบทดสอบ');
        }

        // Adjust score based on old and new answers
        if ($isOldAnswerCorrect && ! $isNewAnswerCorrect) {
            // Changed from correct to incorrect - deduct points
            $courseQuizResult->score -= $points;
        } elseif (! $isOldAnswerCorrect && $isNewAnswerCorrect) {
            // Changed from incorrect to correct - add points
            $courseQuizResult->score += $points;
        }

        $courseQuizResult->save();

        // Update quiz metrics (e.g., percentage, status) but not score since we already updated it
        $this->updateQuizMetricsWithoutScore($courseQuizResult, $quiz, $started_at);

        // Always recalculate the total course member score to ensure consistency.
        $this->updateCourseMemberScore($quiz->course_id);

        return $courseQuizResult;
    }

    /**
     * Update course member's achieved score.
     */
    private function updateCourseMemberScore($courseId)
    {
        $courseMember = CourseMember::where('course_id', $courseId)
            ->where('user_id', auth()->id())
            ->first();

        if (! $courseMember) {
            Log::error('Course member not found for course ID: '.$courseId);
            throw new \Exception('ไม่พบข้อมูลสมาชิกในคอร์สนี้');
        }

        app(CourseScoreService::class)->recompute($courseMember);

        return $courseMember;
    }

    /**
     * Update quiz metrics (e.g., attempted questions, correct answers, percentage, status).
     */
    private function updateQuizMetrics($courseQuizResult, $quiz, $started_at = null)
    {
        $quiz_user_answers = UserAnswerQuestion::where('user_id', auth()->id())
            ->where('quiz_id', $quiz->id)
            ->get();

        $courseQuizResult->attempted_questions = $quiz_user_answers->count();
        $courseQuizResult->correct_answers = $quiz_user_answers->filter(function ($answer) {
            return $answer->points > 0;
        })->count();

        $courseQuizResult->incorrect_answers = $quiz_user_answers->filter(function ($answer) {
            return $answer->points == 0;
        })->count();

        $courseQuizResult->score = $quiz_user_answers->sum('points');
        $courseQuizResult->percentage = $this->calculatePercentage($quiz->effectiveTotalScore(), $courseQuizResult->score);
        $courseQuizResult->status = round($courseQuizResult->percentage, 2) >= $quiz->passing_score
            ? QuizConstants::STATUS_PASSED
            : QuizConstants::STATUS_FAILED;

        if ($started_at) {
            $courseQuizResult->duration += max(0, now()->timestamp - $started_at->timestamp);
        }

        $courseQuizResult->efficiency = $this->quizEfficiencyService->calculateEfficiency($courseQuizResult, $quiz);
        $courseQuizResult->save();
    }

    /**
     * Update quiz metrics (e.g., attempted questions, correct answers, percentage, status) without recalculating score.
     */
    private function updateQuizMetricsWithoutScore($courseQuizResult, $quiz, $started_at = null)
    {
        $quiz_user_answers = UserAnswerQuestion::where('user_id', auth()->id())
            ->where('quiz_id', $quiz->id)
            ->get();

        $courseQuizResult->attempted_questions = $quiz_user_answers->count();
        $courseQuizResult->correct_answers = $quiz_user_answers->filter(function ($answer) {
            return $answer->points > 0;
        })->count();

        $courseQuizResult->incorrect_answers = $quiz_user_answers->filter(function ($answer) {
            return $answer->points == 0;
        })->count();

        // Don't recalculate score as it's already updated in the calling method
        $courseQuizResult->percentage = $this->calculatePercentage($quiz->effectiveTotalScore(), $courseQuizResult->score);
        $courseQuizResult->status = round($courseQuizResult->percentage, 2) >= $quiz->passing_score
            ? QuizConstants::STATUS_PASSED
            : QuizConstants::STATUS_FAILED;

        if ($started_at) {
            $courseQuizResult->duration += max(0, now()->timestamp - $started_at->timestamp);
        }

        $courseQuizResult->efficiency = $this->quizEfficiencyService->calculateEfficiency($courseQuizResult, $quiz);
        $courseQuizResult->save();
    }

    /**
     * Calculate percentage score.
     */
    private function calculatePercentage($totalScore, $score)
    {
        return $totalScore > 0 ? ($score / $totalScore) * 100 : 0;
    }

    /**
     * Create a new user answer record.
     */
    private function createUserAnswerQuestion($request, $quiz, $question, $points)
    {
        try {
            return auth()->user()->answerQuestions()->create([
                'course_id' => $request->course_id,
                'quiz_id' => $quiz->id,
                'question_id' => $question->id,
                'correct_option_id' => $question->correct_option_id,
                'answer_id' => $request->answer_id,
                'points' => $points,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create user answer question: '.$e->getMessage());
            throw $e; // Re-throw the exception for transaction rollback
        }
    }

    /**
     * Generate a JSON response.
     */
    private function generateResponse($userAnswerQuestion, $points)
    {
        if ($userAnswerQuestion) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึกคำตอบเรียบร้อยแล้ว',
                'authAnswerQuestion' => $userAnswerQuestion->id,
                'points' => $points,
                'is_correct' => $points > 0,
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'ไม่สามารถบันทึกคำตอบได้',
            'points' => 0,
            'is_correct' => false,
        ], 500);
    }
}
