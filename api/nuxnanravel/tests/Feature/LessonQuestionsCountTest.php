<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Lesson;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * LessonResource always exposes questions_count (the number of quiz questions,
 * not their content) so a still-locked student can see how many questions the
 * end-of-lesson quiz has.
 */
class LessonQuestionsCountTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacher;

    protected User $member;

    protected User $outsider;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->create();
        $this->member = User::factory()->create();
        $this->outsider = User::factory()->create();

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
            'user_id' => $this->member->id,
            'course_member_status' => 1,
        ]);
    }

    private function makeLesson(int $questionCount): Lesson
    {
        $lesson = Lesson::create([
            'course_id' => $this->course->id,
            'user_id' => $this->teacher->id,
            'title' => 'Lesson',
            'publication_status' => Lesson::STATUS_PUBLISHED,
            'access_type' => Lesson::ACCESS_FREE,
            'min_read' => 0,
            'require_completion_before_exercises' => false,
        ]);

        Topic::factory()->count(2)->create([
            'course_id' => $this->course->id,
            'lesson_id' => $lesson->id,
            'status' => 'published',
            'min_read' => 1,
        ]);

        for ($i = 1; $i <= $questionCount; $i++) {
            $lesson->questions()->create([
                'user_id' => $this->teacher->id,
                'course_id' => $this->course->id,
                'text' => "Q{$i}",
                'points' => 10,
            ]);
        }

        return $lesson;
    }

    private function showLesson(User $user, Lesson $lesson)
    {
        return $this->actingAs($user, 'api')
            ->getJson("/api/courses/{$this->course->id}/lessons/{$lesson->id}");
    }

    public function test_unread_member_sees_count_but_not_questions(): void
    {
        $lesson = $this->makeLesson(3);

        $this->showLesson($this->member, $lesson)
            ->assertOk()
            ->assertJsonPath('lesson.questions', [])
            ->assertJsonPath('lesson.questions_count', 3);
    }

    public function test_outsider_sees_count_but_not_questions(): void
    {
        $lesson = $this->makeLesson(3);

        $this->showLesson($this->outsider, $lesson)
            ->assertOk()
            ->assertJsonPath('lesson.questions', [])
            ->assertJsonPath('lesson.questions_count', 3);
    }

    public function test_course_owner_sees_count_and_questions(): void
    {
        $lesson = $this->makeLesson(3);

        $this->showLesson($this->teacher, $lesson)
            ->assertOk()
            ->assertJsonPath('lesson.questions_count', 3)
            ->assertJsonCount(3, 'lesson.questions');
    }

    public function test_lesson_without_questions_has_zero_count(): void
    {
        $lesson = $this->makeLesson(0);

        $this->showLesson($this->member, $lesson)
            ->assertOk()
            ->assertJsonPath('lesson.questions_count', 0)
            ->assertJsonPath('lesson.questions', []);
    }
}
