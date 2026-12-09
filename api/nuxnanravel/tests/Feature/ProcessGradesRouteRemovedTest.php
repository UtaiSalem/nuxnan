<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseQuizResult;
use App\Models\User;
use App\Models\UserAnswerQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * POST /api/courses/{course}/members/{member}/process-grades เคยไม่มีด่านสิทธิ์เลย:
 * ใครก็ได้ที่ล็อกอินลบประวัติคำตอบเก่าของนักเรียนคนอื่น (user_answer_questions)
 * และเขียนทับคะแนนใน course_quiz_results ได้ — และ upsert ของมันสร้างแถวซ้ำบน MySQL
 * เพราะตารางไม่มี unique index (course_id, user_id, quiz_id)
 * ไม่มี UI เรียกแล้วตั้งแต่ 72af2032 จึงลบทิ้ง — เทสต์นี้กันไม่ให้กลับมา
 */
class ProcessGradesRouteRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_is_not_registered(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map->uri();

        $this->assertFalse(
            $uris->contains(fn ($uri) => str_contains($uri, 'process-grades')),
            'process-grades route must stay removed'
        );
    }

    /** ทุกบทบาท (คนนอก, สมาชิกด้วยกัน, เจ้าของรายวิชา) ยิงแล้วต้องไม่มีอะไรถูกลบหรือเปลี่ยน */
    public function test_no_caller_can_delete_answers_or_change_scores(): void
    {
        $owner = User::factory()->create();
        $student = User::factory()->create();
        $classmate = User::factory()->create();
        $outsider = User::factory()->create();
        $course = Course::factory()->create(['user_id' => $owner->id]);

        $member = CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'status' => 1,
            'course_member_status' => 1,
        ]);
        CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $classmate->id,
            'status' => 1,
            'course_member_status' => 1,
        ]);

        $result = CourseQuizResult::create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'quiz_id' => 1,
            'score' => 7,
        ]);

        // 2 ข้อ ได้ 1 แต้ม — processGrades เคยเขียนทับ score 7 เป็น 1
        // (MySQL มี unique (user_id, quiz_id, question_id) จึงมีได้คำตอบเดียวต่อข้อ)
        foreach ([1 => 0, 2 => 1] as $questionId => $points) {
            UserAnswerQuestion::create([
                'course_id' => $course->id,
                'user_id' => $student->id,
                'quiz_id' => 1,
                'question_id' => $questionId,
                'answer_id' => 1,
                'correct_option_id' => 1,
                'points' => $points,
            ]);
        }

        foreach ([$outsider, $classmate, $owner] as $caller) {
            $status = $this->actingAs($caller, 'api')
                ->postJson("/api/courses/{$course->id}/members/{$member->id}/process-grades")
                ->status();

            $this->assertContains($status, [404, 405], "caller {$caller->id} got {$status}");
        }

        $this->assertSame(2, UserAnswerQuestion::where('course_id', $course->id)
            ->where('user_id', $student->id)->count());
        $this->assertSame(1, CourseQuizResult::where('course_id', $course->id)
            ->where('user_id', $student->id)->where('quiz_id', 1)->count());
        $this->assertEquals(7, $result->fresh()->score);
    }
}
