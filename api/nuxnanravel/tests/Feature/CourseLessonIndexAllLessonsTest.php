<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/courses/{course}/lessons เคย paginate ฝั่งนักเรียนที่ 15 บท แล้วห่อใน
 * response()->json([...]) ทำให้ meta หาย — นักเรียนไม่มีทางเห็นบทที่ 16 ขึ้นไป
 */
class CourseLessonIndexAllLessonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_sees_all_published_lessons_beyond_fifteen(): void
    {
        $course = Course::factory()->create();
        $student = User::factory()->create();

        CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'role' => 1,
            'status' => 1,
        ]);

        for ($i = 1; $i <= 20; $i++) {
            Lesson::factory()->create([
                'course_id' => $course->id,
                'order' => $i,
                'publication_status' => Lesson::STATUS_PUBLISHED,
            ]);
        }

        // บทร่างต้องไม่โผล่ให้นักเรียนเห็น
        Lesson::factory()->count(3)->create([
            'course_id' => $course->id,
            'publication_status' => Lesson::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($student, 'api')
            ->getJson("/api/courses/{$course->id}/lessons");

        $response->assertOk()
            ->assertJsonPath('isCourseAdmin', false)
            ->assertJsonStructure(['course', 'lessons', 'isCourseAdmin', 'courseMemberOfAuth', 'groups']);

        $lessons = $response->json('lessons');

        $this->assertIsList($lessons);
        $this->assertCount(20, $lessons);
        $this->assertSame(range(1, 20), array_column($lessons, 'display_order'));
    }
}
