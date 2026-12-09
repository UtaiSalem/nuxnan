<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\PointsTransaction;
use App\Models\Question;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizSubmitDuringGradingTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseQuiz $quiz;

    private User $student;

    private Question $question;

    private int $right;

    private int $wrong;

    protected function setUp(): void
    {
        parent::setUp();
        $teacher = User::factory()->create();
        $this->student = User::factory()->create(['pp' => 50]);
        $this->course = Course::factory()->create([
            'user_id' => $teacher->id,
            'instructor_id' => $teacher->id,
            'status' => 1,
            'finalization_status' => 'grading',
            'end_date' => now()->subDay(),
        ]);
        CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->student->id,
            'course_member_status' => 1,
            'status' => 1,
        ]);
        $this->quiz = CourseQuiz::factory()->create(['course_id' => $this->course->id, 'user_id' => $teacher->id]);
        $this->question = $this->quiz->questions()->create([
            'course_id' => $this->course->id, 'user_id' => $teacher->id,
            'text' => 'Q', 'points' => 10, 'pp_fine' => 5,
        ]);
        $this->right = $this->question->options()->create(['text' => 'Right', 'is_correct' => true])->id;
        $this->wrong = $this->question->options()->create(['text' => 'Wrong', 'is_correct' => false])->id;
        $this->question->update(['correct_option_id' => $this->right]);
        $this->actingAs($this->student, 'api');
    }

    private function resultsUrl(): string
    {
        return "/api/courses/{$this->course->id}/quizzes/{$this->quiz->id}/results";
    }

    private function answersUrl(): string
    {
        return "/api/quizs/{$this->quiz->id}/questions/{$this->question->id}/answers";
    }

    private function makeResult(array $attributes = []): CourseQuizResult
    {
        return CourseQuizResult::create(array_merge([
            'course_id' => $this->course->id, 'quiz_id' => $this->quiz->id,
            'user_id' => $this->student->id, 'completed_at' => now()->subHour(), 'status' => 1,
        ], $attributes));
    }

    private function exerciseQuiz(): void
    {
        $this->postJson($this->resultsUrl())->assertCreated();
        $this->postJson($this->answersUrl(), ['answer_id' => $this->wrong])->assertSuccessful();
        $answer = UserAnswerQuestion::where('user_id', $this->student->id)->where('question_id', $this->question->id)->firstOrFail();
        $this->putJson($this->answersUrl()."/{$answer->id}", ['answer_id' => $this->right])
            ->assertOk()->assertJson(['pp_deducted' => 5]);
    }

    public function test_grading_allows_start_answer_and_edit_after_end_date(): void
    {
        $this->exerciseQuiz();
    }

    public function test_active_course_with_past_end_date_still_allows_work(): void
    {
        $this->course->update(['finalization_status' => 'active']);
        $this->exerciseQuiz();
    }

    public function test_published_denies_start_and_answers_without_mutation_or_charge(): void
    {
        $result = $this->makeResult();
        $completed = $result->completed_at->toDateTimeString();
        $answer = UserAnswerQuestion::create([
            'course_id' => $this->course->id, 'quiz_id' => $this->quiz->id,
            'user_id' => $this->student->id, 'question_id' => $this->question->id,
            'answer_id' => $this->wrong, 'points' => 0,
        ]);
        $this->course->update(['finalization_status' => 'published']);
        $denial = ['success' => false, 'status' => false, 'code' => 'WORK_TYPE_LOCKED_AFTER_END'];
        $this->postJson($this->resultsUrl())->assertStatus(422)->assertJson($denial);
        $this->assertSame($completed, $result->fresh()->completed_at->toDateTimeString());
        $this->assertEquals(1, $result->fresh()->status);
        $blankQuestion = $this->quiz->questions()->create([
            'user_id' => $this->course->user_id, 'course_id' => $this->course->id,
            'text' => 'Unanswered', 'points' => 10,
        ]);
        $option = $blankQuestion->options()->create(['text' => 'Right', 'is_correct' => true]);
        $this->postJson("/api/quizs/{$this->quiz->id}/questions/{$blankQuestion->id}/answers", ['answer_id' => $option->id])
            ->assertStatus(422)->assertJson($denial);
        $this->assertDatabaseMissing('user_answer_questions', ['user_id' => $this->student->id, 'question_id' => $blankQuestion->id]);
        $this->putJson($this->answersUrl()."/{$answer->id}", ['answer_id' => $this->right])->assertStatus(422)->assertJson($denial);
        $this->assertEquals($this->wrong, $answer->fresh()->answer_id);
        $this->assertEquals(50, $this->student->fresh()->pp);
        $this->assertSame(0, PointsTransaction::where('user_id', $this->student->id)->where('source_type', 'quiz_answer_edit')->count());
    }

    public function test_published_retake_is_consumed_only_on_finalize(): void
    {
        $this->course->update(['finalization_status' => 'published']);
        $result = $this->makeResult(['retake_unlocked_at' => now()]);
        $this->exerciseQuiz();
        $this->assertNull($result->fresh()->retake_used_at);
        $this->putJson($this->resultsUrl()."/{$result->id}", ['finalize' => true])->assertOk();
        $usedAt = $result->fresh()->retake_used_at;
        $this->assertNotNull($usedAt);
        $this->travel(1)->minutes();
        $this->putJson($this->resultsUrl()."/{$result->id}", ['finalize' => true])->assertOk();
        $this->assertEquals($usedAt, $result->fresh()->retake_used_at);
        $this->putJson($this->answersUrl().'/'.UserAnswerQuestion::where('user_id', $this->student->id)->firstOrFail()->id, ['answer_id' => $this->wrong])->assertStatus(422);
    }

    public function test_locked_course_can_finalize_existing_paper_without_grant(): void
    {
        $result = $this->makeResult(['completed_at' => null]);
        $this->course->update(['finalization_status' => 'published']);
        $this->putJson($this->resultsUrl()."/{$result->id}", ['finalize' => true])->assertOk();
        $this->assertNotNull($result->fresh()->completed_at);
        $this->assertNull($result->fresh()->retake_used_at);
    }

    public function test_finalize_rejects_mismatched_route_models_before_mutation(): void
    {
        $result = $this->makeResult(['retake_unlocked_at' => now()]);
        $before = $result->fresh()->getRawOriginal();
        $otherQuiz = CourseQuiz::factory()->create(['course_id' => $this->course->id]);
        $otherCourse = Course::factory()->create();
        $this->putJson("/api/courses/{$this->course->id}/quizzes/{$otherQuiz->id}/results/{$result->id}", ['finalize' => true])->assertNotFound();
        $this->putJson("/api/courses/{$otherCourse->id}/quizzes/{$this->quiz->id}/results/{$result->id}", ['finalize' => true])->assertNotFound();
        $this->assertSame($before, $result->fresh()->getRawOriginal());
        $result->update(['course_id' => $otherCourse->id]);
        $this->putJson($this->resultsUrl()."/{$result->id}", ['finalize' => true])->assertNotFound();
        $this->assertNull($result->fresh()->retake_used_at);
    }

    public function test_assignment_delete_is_locked_when_published_and_allowed_during_grading(): void
    {
        $assignment = Assignment::create([
            'assignmentable_type' => Course::class, 'assignmentable_id' => $this->course->id,
            'title' => 'Work', 'status' => 1, 'points' => 10,
        ]);
        $answer = $assignment->answers()->create(['user_id' => $this->student->id, 'content' => 'Submitted', 'points' => 0]);
        $url = "/api/assignments/{$assignment->id}/answers/{$answer->id}?course_id={$this->course->id}";
        $this->course->update(['finalization_status' => 'published']);
        $this->deleteJson($url)->assertStatus(422)->assertJson(['code' => 'WORK_TYPE_LOCKED_AFTER_END']);
        $this->assertNotNull($answer->fresh());
        $this->course->update(['finalization_status' => 'grading']);
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('assignment_answers', ['id' => $answer->id]);
    }
}
