<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuiz;
use App\Models\CourseQuizResult;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P0-g: a course quiz counts as "done" only once it has been submitted
 * (completed_at set) — merely starting it (row exists, completed_at null)
 * must surface as in-progress, not as done/failed.
 */
class MemberQuizProgressSemanticsTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacher;

    protected User $student;

    protected Course $course;

    protected CourseQuiz $quiz;

    protected CourseMember $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->create();
        $this->student = User::factory()->create();
        $this->course = Course::factory()->create(['user_id' => $this->teacher->id]);
        $this->quiz = CourseQuiz::factory()->create(['course_id' => $this->course->id]);

        $this->member = CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->student->id,
            'course_member_status' => 1,
            'role' => 1,
        ]);
    }

    private function makeResult(?Carbon $completedAt): CourseQuizResult
    {
        $result = CourseQuizResult::create([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'quiz_id' => $this->quiz->id,
            'score' => 5,
            'started_at' => now()->subHours(2),
            'completed_at' => $completedAt,
            'status' => 0,
        ]);

        $result->created_at = now()->subDays(3);
        $result->save();

        return $result->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function studentQuizRow(): array
    {
        $response = $this->actingAs($this->student, 'api')
            ->getJson("/api/courses/{$this->course->id}/members/{$this->member->id}/progress");

        $response->assertOk();

        $row = collect($response->json('quizzes'))->firstWhere('id', $this->quiz->id);
        $this->assertNotNull($row, 'course quiz missing from student progress payload');

        return $row;
    }

    // memberProgress() (GET .../members/{member}/admin/progress) carries the same
    // map, but its route binding has been broken since the initial commit
    // ({member} vs $course_member -> empty model -> 500) and no page calls it,
    // so it is not exercised here. See plan F35.

    public function test_started_but_not_submitted_is_in_progress(): void
    {
        $this->makeResult(null);

        $row = $this->studentQuizRow();

        $this->assertFalse($row['completed']);
        $this->assertTrue($row['in_progress']);
        $this->assertSame('ทำค้าง', $row['status_label']);
        $this->assertNull($row['completed_at']);
        $this->assertNull($row['passed']);
        $this->assertEquals(5, $row['score']);
    }

    public function test_submitted_uses_real_completed_at(): void
    {
        $result = $this->makeResult(now()->subHour());

        $row = $this->studentQuizRow();

        $this->assertTrue($row['completed']);
        $this->assertFalse($row['in_progress']);
        $this->assertNotNull($row['completed_at']);

        $returned = Carbon::parse($row['completed_at']);
        $this->assertTrue($returned->equalTo($result->completed_at));
        $this->assertFalse($returned->equalTo($result->created_at));
    }

    public function test_not_started(): void
    {
        $row = $this->studentQuizRow();

        $this->assertFalse($row['completed']);
        $this->assertFalse($row['in_progress']);
        $this->assertSame('ยังไม่ทำ', $row['status_label']);
    }
}
