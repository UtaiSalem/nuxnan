<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\PointsTransaction;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use App\Services\CourseCloneService;
use App\Services\QuizLateFeeService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QuizLateFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private Course $course;

    private CourseMember $member;

    public function beforeRefreshingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // The MySQL profile skips migrations for its prebuilt schema. Apply only
        // this additive migration, before the test transaction, on the test DB.
        $this->assertSame('nuxnan_testing', DB::connection()->getDatabaseName());
        if (! Schema::hasColumn('course_quizzes', 'late_pp_fine')) {
            (require database_path('migrations/2026_12_10_000000_add_late_pp_fine_to_course_quizzes.php'))->up();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
        $this->teacher = User::factory()->create(['pp' => 50]);
        $this->student = User::factory()->create(['pp' => 50]);
        $this->course = Course::factory()->create(['user_id' => $this->teacher->id]);
        CourseMember::create([
            'course_id' => $this->course->id, 'user_id' => $this->teacher->id,
            'course_member_status' => 1, 'role' => 4, 'status' => 1,
            'enrollment_date' => '2026-11-01 00:00:00',
        ]);
        $this->member = CourseMember::create([
            'course_id' => $this->course->id, 'user_id' => $this->student->id,
            'course_member_status' => 1, 'role' => 1,
            'enrollment_date' => '2026-11-01 00:00:00',
        ]);
        $this->actingAs($this->student, 'api');
    }

    protected function tearDown(): void
    {
        DB::disableQueryLog();
        $this->travelBack();
        parent::tearDown();
    }

    private function quiz(array $attributes = []): CourseQuiz
    {
        return CourseQuiz::factory()->create(array_merge([
            'course_id' => $this->course->id, 'user_id' => $this->teacher->id,
            'is_active' => 1, 'start_date' => '2026-11-01 00:00:00',
            'end_date' => '2026-11-30 12:00:00', 'late_pp_fine' => 10,
        ], $attributes));
    }

    private function url(CourseQuiz $quiz): string
    {
        return "/api/courses/{$this->course->id}/quizzes/{$quiz->id}";
    }

    private function start(CourseQuiz $quiz, array $body = [])
    {
        return $this->postJson($this->url($quiz).'/results', $body);
    }

    private function assertBalance(float $balance, int $transactions = 0): void
    {
        $this->assertEquals($balance, $this->student->fresh()->pp);
        $this->assertSame($transactions, PointsTransaction::where('source_type', 'quiz_late_fee')->count());
    }

    private function answer(CourseQuiz $quiz)
    {
        $question = Question::create([
            'questionable_type' => CourseQuiz::class, 'questionable_id' => $quiz->id,
            'course_id' => $this->course->id, 'user_id' => $this->teacher->id,
            'text' => 'Question', 'points' => 2,
        ]);
        $option = QuestionOption::create([
            'optionable_type' => Question::class, 'optionable_id' => $question->id,
            'text' => 'Correct', 'is_correct' => 1, 'position' => 1,
        ]);
        $question->update(['correct_option_id' => $option->id, 'correct_answers' => $option->id]);

        return $this->postJson("/api/quizs/{$quiz->id}/questions/{$question->id}/answers", ['answer_id' => $option->id]);
    }

    public function test_before_due_is_free(): void
    {
        $quiz = $this->quiz(['end_date' => '2026-12-02 12:00:00']);
        $this->getJson($this->url($quiz))->assertOk()->assertJsonPath('late_fee.status', 'not_due');
        $this->start($quiz)->assertCreated()->assertJsonPath('late_fee.status', 'not_due');
        $this->assertBalance(50);
    }

    public function test_confirmation_then_charge_once_with_metadata(): void
    {
        $quiz = $this->quiz();
        $this->start($quiz)->assertStatus(409)->assertJsonPath('code', 'LATE_FEE_CONFIRM_REQUIRED')->assertJsonPath('late_fee.amount', 10);
        $this->assertDatabaseCount('course_quiz_results', 0);
        $this->assertBalance(50);
        $this->start($quiz, ['accept_late_fee' => 10])->assertCreated()->assertJsonPath('late_fee.status', 'paid');
        $this->assertBalance(40, 1);
        $transaction = PointsTransaction::where('source_type', 'quiz_late_fee')->sole();
        $this->assertSame(QuizLateFeeService::key($quiz->id, $this->student->id), $transaction->idempotency_key);
        $this->assertEquals(10, $transaction->amount);
        $this->assertSame($quiz->id, $transaction->source_id);
        $this->assertSame($quiz->id, $transaction->metadata['quiz_id']);
        $this->assertSame($this->course->id, $transaction->metadata['course_id']);
        $this->assertSame('2026-11-30T12:00:00+07:00', $transaction->metadata['due_at']);
    }

    public function test_wrong_amount_and_malformed_confirmations_do_not_charge(): void
    {
        // Exercise the confirmation parser with the original JSON strings.
        $this->withoutMiddleware(TrimStrings::class);
        $quiz = $this->quiz();
        foreach ([5, '10abc', 10.5, '10.5', '1e1', ' 10', '+10', '10.0', true, [10], null, -10, ''] as $value) {
            $this->start($quiz, ['accept_late_fee' => $value])->assertStatus(409)->assertJsonPath('code', 'LATE_FEE_CONFIRM_REQUIRED');
            $this->assertDatabaseCount('course_quiz_results', 0);
            $this->assertBalance(50);
        }
        $this->start($quiz, ['accept_late_fee' => '10'])->assertCreated()->assertJsonPath('late_fee.status', 'paid');
        $this->assertBalance(40, 1);
    }

    public function test_repeated_start_and_retake_never_charge_again(): void
    {
        $quiz = $this->quiz();
        $id = $this->start($quiz, ['accept_late_fee' => 10])->assertCreated()->json('quizResult.id');
        $this->start($quiz)->assertCreated()->assertJsonPath('quizResult.id', $id);
        $this->putJson($this->url($quiz).'/results/'.$id, ['finalize' => true])->assertOk();
        $this->start($quiz)->assertCreated()->assertJsonPath('quizResult.id', $id);
        $this->assertBalance(40, 1);
        $this->assertDatabaseCount('course_quiz_results', 1);
    }

    public function test_paid_survives_result_deletion(): void
    {
        $quiz = $this->quiz();
        $this->start($quiz, ['accept_late_fee' => 10])->assertCreated();
        CourseQuizResult::where('quiz_id', $quiz->id)->delete();
        $this->getJson($this->url($quiz))->assertOk()->assertJsonPath('late_fee.status', 'paid');
        $this->start($quiz)->assertCreated()->assertJsonPath('late_fee.status', 'paid');
        $this->assertBalance(40, 1);
    }

    public function test_enrolled_after_due_is_exempt(): void
    {
        $this->member->update(['enrollment_date' => '2026-12-01 12:00:00']);
        $this->start($this->quiz())->assertCreated()->assertJsonPath('late_fee.status', 'exempt')->assertJsonPath('late_fee.reason', 'enrolled_after_due');
        $this->assertBalance(50);
    }

    public function test_insufficient_points_is_exempt(): void
    {
        $this->student->update(['pp' => 5]);
        $this->start($this->quiz())->assertCreated()->assertJsonPath('late_fee.reason', 'insufficient_points');
        $this->assertBalance(5);
    }

    public function test_frozen_points_is_exempt(): void
    {
        $this->student->update(['points_suspended' => 1]);
        $this->start($this->quiz())->assertCreated()->assertJsonPath('late_fee.reason', 'points_frozen');
        $this->assertBalance(50);
    }

    public function test_start_before_due_finalize_after_due_is_free(): void
    {
        $quiz = $this->quiz(['end_date' => '2026-12-02 12:00:00']);
        $id = $this->start($quiz)->assertCreated()->json('quizResult.id');
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $this->putJson($this->url($quiz).'/results/'.$id, ['finalize' => true])->assertOk();
        $this->assertBalance(50);
    }

    public function test_start_before_due_remains_not_applicable_after_due_on_read_endpoints(): void
    {
        $quiz = $this->quiz(['end_date' => '2026-12-02 12:00:00']);
        $this->start($quiz)->assertCreated()->assertJsonPath('late_fee.status', 'not_due');

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));

        $this->getJson($this->url($quiz))->assertOk()->assertJsonPath('late_fee.status', 'not_applicable');
        $this->getJson("/api/courses/{$this->course->id}/my-learning")
            ->assertOk()
            ->assertJsonPath('quizzes.0.id', $quiz->id)
            ->assertJsonPath('quizzes.0.late_fee.status', 'not_applicable');
        $this->assertDatabaseCount('course_quiz_results', 1);
        $this->assertBalance(50);
    }

    public function test_answer_requires_start_even_when_exempt(): void
    {
        $quiz = $this->quiz();
        foreach ([50, 5] as $balance) {
            $this->student->update(['pp' => $balance]);
            $this->answer($quiz)->assertStatus(409)->assertJsonPath('code', 'QUIZ_START_REQUIRED');
            $this->assertDatabaseCount('course_quiz_results', 0);
            $this->assertSame(0, UserAnswerQuestion::count());
            $this->assertBalance($balance);
        }
    }

    public function test_answers_work_before_due_with_no_fee_and_after_start(): void
    {
        $this->answer($this->quiz(['end_date' => '2026-12-02 12:00:00']))->assertSuccessful();
        $this->answer($this->quiz(['late_pp_fine' => 0]))->assertSuccessful();
        $quiz = $this->quiz();
        $this->start($quiz, ['accept_late_fee' => 10])->assertCreated();
        $this->answer($quiz)->assertSuccessful();
        $this->assertBalance(40, 1);
    }

    public function test_teacher_never_pays(): void
    {
        $quiz = $this->quiz();
        $this->actingAs($this->teacher, 'api');
        $this->getJson($this->url($quiz))->assertOk()->assertJsonPath('late_fee', null);
        $this->start($quiz)->assertCreated();
        $this->assertEquals(50, $this->teacher->fresh()->pp);
        $this->assertBalance(50);
    }

    public function test_my_learning_reports_due_and_paid(): void
    {
        $quiz = $this->quiz();
        $url = "/api/courses/{$this->course->id}/my-learning";
        $this->getJson($url)->assertOk()->assertJsonPath('quizzes.0.late_fee.status', 'due');
        $this->start($quiz, ['accept_late_fee' => 10])->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('quizzes.0.late_fee.status', 'paid');
    }

    private function quizBody(array $attributes = []): array
    {
        return array_merge(['title' => 'Quiz', 'time_limit' => 30, 'is_active' => true,
            'start_date' => '2026-11-01 00:00:00', 'end_date' => '2026-11-30 12:00:00'], $attributes);
    }

    public function test_create_and_update_validate_and_preserve_fee(): void
    {
        $this->actingAs($this->teacher, 'api');
        $url = "/api/courses/{$this->course->id}/quizzes";
        $this->postJson($url, $this->quizBody(['late_pp_fine' => -1]))->assertUnprocessable()->assertJsonValidationErrors('late_pp_fine');
        $created = $this->postJson($url, $this->quizBody())->assertCreated()->assertJsonPath('quiz.late_pp_fine', 0);
        $quiz = CourseQuiz::findOrFail($created->json('quiz.id'));
        $quiz->update(['late_pp_fine' => 10]);
        $this->putJson($this->url($quiz), $this->quizBody(['late_pp_fine' => -1]))->assertUnprocessable()->assertJsonValidationErrors('late_pp_fine');
        $this->putJson($this->url($quiz), $this->quizBody())->assertOk()->assertJsonPath('quiz.late_pp_fine', 10);
        $this->putJson($this->url($quiz), $this->quizBody(['late_pp_fine' => 15]))->assertOk()->assertJsonPath('quiz.late_pp_fine', 15);
        $this->assertEquals(15, $quiz->fresh()->late_pp_fine);
    }

    public function test_duplicate_and_course_clone_copy_fee(): void
    {
        $quiz = $this->quiz();
        $destination = Course::factory()->create(['user_id' => $this->teacher->id]);
        $this->actingAs($this->teacher, 'api')->postJson("/api/quizzes/{$quiz->id}/duplicate", ['course_id' => $destination->id])->assertOk();
        $this->assertEquals(10, $destination->courseQuizzes()->sole()->late_pp_fine);
        $cloned = app(CourseCloneService::class)->clone($this->course, $this->teacher);
        $this->assertEquals(10, $cloned->courseQuizzes()->sole()->late_pp_fine);
    }

    public function test_exact_due_time_is_not_late(): void
    {
        $quiz = $this->quiz(['end_date' => '2026-12-01 12:00:00']);
        $this->start($quiz)->assertCreated()->assertJsonPath('late_fee.status', 'not_due');
        $this->assertBalance(50);
    }

    public function test_enrollment_equal_to_due_is_not_exempt(): void
    {
        $this->member->update(['enrollment_date' => '2026-11-30 12:00:00']);
        $this->start($this->quiz())->assertStatus(409)->assertJsonPath('late_fee.status', 'due');
        $this->assertBalance(50);
    }

    public function test_teacher_changes_require_current_amount_confirmation(): void
    {
        $quiz = $this->quiz();
        $this->getJson($this->url($quiz))->assertOk()->assertJsonPath('late_fee.amount', 10);
        $this->actingAs($this->teacher, 'api')->putJson($this->url($quiz), $this->quizBody(['late_pp_fine' => 20]))->assertOk();
        $this->actingAs($this->student, 'api');
        $this->start($quiz, ['accept_late_fee' => 10])->assertStatus(409)->assertJsonPath('late_fee.amount', 20);
        $this->assertDatabaseCount('course_quiz_results', 0);
        $this->assertBalance(50);
        $this->actingAs($this->teacher, 'api')->putJson($this->url($quiz), $this->quizBody(['late_pp_fine' => 0]))->assertOk();
        $this->actingAs($this->student, 'api');
        $this->start($quiz)->assertCreated()->assertJsonPath('late_fee.status', 'none');
        $this->assertBalance(50);
    }

    public function test_my_learning_paid_lookup_adds_no_per_quiz_queries(): void
    {
        $one = $this->quiz(['late_pp_fine' => 0]);
        $two = $this->quiz(['late_pp_fine' => 0, 'is_active' => 0]);
        $three = $this->quiz(['late_pp_fine' => 0, 'is_active' => 0]);
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->getJson("/api/courses/{$this->course->id}/my-learning")->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $freeOne = $count();
        $two->update(['is_active' => 1]);
        $three->update(['is_active' => 1]);
        $freeThree = $count();
        CourseQuiz::where('course_id', $this->course->id)->update(['late_pp_fine' => 10]);
        $two->update(['is_active' => 0]);
        $three->update(['is_active' => 0]);
        $feeOne = $count();
        $two->update(['is_active' => 1]);
        $three->update(['is_active' => 1]);
        $feeThree = $count();
        $this->assertLessThanOrEqual($freeThree - $freeOne, $feeThree - $feeOne);
    }
}
