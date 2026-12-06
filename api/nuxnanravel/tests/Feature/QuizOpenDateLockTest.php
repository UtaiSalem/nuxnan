<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P0-i (D4.1): before a quiz's start_date, students see the quiz card and its
 * opening time but cannot start, view questions, or answer. Course admins are
 * never locked. No start_date = open immediately.
 */
class QuizOpenDateLockTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacher;

    protected User $student;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->create();
        $this->student = User::factory()->create();

        $this->course = Course::factory()->create(['user_id' => $this->teacher->id]);

        CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->teacher->id,
            'course_member_status' => 1,
            'role' => 4,
            'status' => 1,
        ]);

        CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->student->id,
            'course_member_status' => 1,
            'role' => 1,
        ]);
    }

    /**
     * @return array{0: CourseQuiz, 1: Question, 2: QuestionOption}
     */
    private function makeQuiz(?string $startDate): array
    {
        $quiz = CourseQuiz::factory()->create([
            'course_id' => $this->course->id,
            'user_id' => $this->teacher->id,
            'is_active' => 1,
            'start_date' => $startDate,
        ]);

        $question = Question::create([
            'questionable_type' => 'App\Models\CourseQuiz',
            'questionable_id' => $quiz->id,
            'course_id' => $this->course->id,
            'user_id' => $this->teacher->id,
            'text' => 'คำถาม',
            'points' => 2,
        ]);

        $correct = QuestionOption::create([
            'optionable_type' => 'App\Models\Question',
            'optionable_id' => $question->id,
            'text' => 'ตัวเลือกที่ถูก',
            'is_correct' => 1,
            'position' => 1,
        ]);

        QuestionOption::create([
            'optionable_type' => 'App\Models\Question',
            'optionable_id' => $question->id,
            'text' => 'ตัวเลือกที่ผิด',
            'is_correct' => 0,
            'position' => 2,
        ]);

        $question->update(['correct_option_id' => $correct->id, 'correct_answers' => $correct->id]);

        return [$quiz, $question, $correct];
    }

    /**
     * @return array{0: CourseQuiz, 1: Question, 2: QuestionOption}
     */
    private function makeFutureQuiz(): array
    {
        return $this->makeQuiz(now()->addDays(2)->format('Y-m-d H:i:s'));
    }

    private function showUrl(CourseQuiz $quiz): string
    {
        return "/api/courses/{$this->course->id}/quizzes/{$quiz->id}";
    }

    private function resultsUrl(CourseQuiz $quiz): string
    {
        return "/api/courses/{$this->course->id}/quizzes/{$quiz->id}/results";
    }

    public function test_student_show_before_open_hides_questions(): void
    {
        [$quiz] = $this->makeFutureQuiz();

        $response = $this->actingAs($this->student, 'api')->getJson($this->showUrl($quiz));

        $response->assertOk();
        $this->assertFalse($response->json('is_open'));
        $this->assertSame($quiz->start_date, $response->json('opens_at'));
        $response->assertJsonMissingPath('quiz.questions');
        $this->assertSame('ข้อสอบนี้ยังไม่ถึงเวลาเปิดให้ทำ', $response->json('questions_hidden_reason'));
    }

    public function test_student_cannot_start_before_open(): void
    {
        [$quiz] = $this->makeFutureQuiz();

        $response = $this->actingAs($this->student, 'api')->postJson($this->resultsUrl($quiz));

        $response->assertStatus(403);
        $this->assertSame('QUIZ_NOT_OPEN', $response->json('code'));
        $this->assertSame(0, CourseQuizResult::where('quiz_id', $quiz->id)->count());
    }

    public function test_student_cannot_answer_before_open(): void
    {
        [$quiz, $question, $correct] = $this->makeFutureQuiz();

        $response = $this->actingAs($this->student, 'api')
            ->postJson("/api/quizs/{$quiz->id}/questions/{$question->id}/answers", [
                'answer_id' => $correct->id,
            ]);

        $response->assertStatus(403);
        $this->assertSame('QUIZ_NOT_OPEN', $response->json('code'));
        $this->assertSame(0, UserAnswerQuestion::where('quiz_id', $quiz->id)->count());
        $this->assertSame(0, CourseQuizResult::where('quiz_id', $quiz->id)->count());
    }

    public function test_course_admin_is_never_locked(): void
    {
        [$quiz] = $this->makeFutureQuiz();

        $show = $this->actingAs($this->teacher, 'api')->getJson($this->showUrl($quiz));

        $show->assertOk();
        $this->assertCount(1, $show->json('quiz.questions'));
        $this->assertFalse($show->json('is_open'));

        $this->actingAs($this->teacher, 'api')
            ->postJson($this->resultsUrl($quiz))
            ->assertStatus(201);
    }

    public function test_student_can_start_after_open(): void
    {
        [$quiz] = $this->makeFutureQuiz();

        $this->travelTo(Carbon::parse($quiz->start_date)->addMinute());

        $this->actingAs($this->student, 'api')
            ->postJson($this->resultsUrl($quiz))
            ->assertStatus(201);

        $show = $this->actingAs($this->student, 'api')->getJson($this->showUrl($quiz));

        $show->assertOk();
        $this->assertCount(1, $show->json('quiz.questions'));
        $this->assertTrue($show->json('is_open'));
    }

    public function test_quiz_without_start_date_is_open_immediately(): void
    {
        [$quiz] = $this->makeQuiz(null);

        $this->actingAs($this->student, 'api')
            ->postJson($this->resultsUrl($quiz))
            ->assertStatus(201);
    }

    public function test_index_exposes_is_open_without_questions(): void
    {
        $this->makeFutureQuiz();

        $response = $this->actingAs($this->student, 'api')
            ->getJson("/api/courses/{$this->course->id}/quizzes");

        $response->assertOk();
        $this->assertFalse($response->json('quizzes.0.is_open'));
        $response->assertJsonMissingPath('quizzes.0.questions');
    }
}
