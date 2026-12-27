<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\CourseMember;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.3 — แท็บ "การสอน" ของโปรไฟล์
 * แผนข้อ 5.2 = เห็นได้ "ทุกคน" (ไม่มีประตูความเป็นส่วนตัว) เพราะคอร์สที่ส่งออก
 * เผยแพร่แล้วทั้งหมด · ผู้สอน = เจ้าของคอร์ส **หรือ** สมาชิก role 3/4
 */
class ProfileTeachingTabTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $stranger;

    private Academy $academy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->create();
        $this->stranger = User::factory()->create();

        // โปรไฟล์ปิดสนิท — แท็บการสอนต้องยังเห็นได้ ตามแผนข้อ 5.2
        UserProfile::create([
            'user_id' => $this->teacher->id,
            'privacy_settings' => 'private',
            'learning_visibility' => 'private',
        ]);
        UserProfile::create(['user_id' => $this->stranger->id]);

        $this->academy = Academy::create([
            'name' => uniqid('TeachAcademy_'),
            'user_id' => $this->stranger->id,
        ]);
    }

    private function course(string $name, ?User $owner = null, int $status = 1): Course
    {
        $owner ??= $this->teacher;

        return Course::create([
            'user_id' => $owner->id,
            'instructor_id' => $owner->id,
            'academy_id' => $this->academy->id,
            'name' => $name,
            'status' => $status,
        ]);
    }

    private function member(Course $course, User $user, int $role, int $status = 1): CourseMember
    {
        return CourseMember::create([
            'course_id' => $course->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => $status,
            'completion_status' => 'in_progress',
        ]);
    }

    private function teaching(?User $viewer, string $query = ''): TestResponse
    {
        $url = "/api/users/{$this->teacher->id}/teaching".$query;

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    private function names(TestResponse $response): array
    {
        $names = array_column($response->json('teaching.data'), 'name');
        sort($names);

        return $names;
    }

    public function test_a_closed_profile_does_not_hide_the_teaching_tab(): void
    {
        $this->course('Thai');

        $this->assertSame('private', $this->teacher->profile->fresh()->learning_visibility);
        $this->assertSame(['Thai'], $this->names($this->teaching($this->stranger)->assertStatus(200)));
    }

    public function test_a_guest_must_log_in_first(): void
    {
        $this->course('Thai');

        $this->teaching(null)->assertStatus(401);
    }

    public function test_co_taught_courses_show_up_not_only_owned_ones(): void
    {
        $own = $this->course('Owned');
        $other = $this->course('CoTaught', $this->stranger);
        $this->member($other, $this->teacher, 4);

        $response = $this->teaching($this->stranger)->assertStatus(200);
        $this->assertSame(['CoTaught', 'Owned'], $this->names($response));

        $flags = collect($response->json('teaching.data'))->pluck('is_owner', 'name');
        $this->assertTrue($flags['Owned']);
        $this->assertFalse($flags['CoTaught']);
        $this->assertNotNull($own->fresh());
    }

    public function test_the_owners_own_teacher_row_does_not_duplicate_the_course(): void
    {
        $own = $this->course('Owned');
        // ระบบออกแถว role 3 ให้เจ้าของเองตอนสร้างคอร์ส (บน dev มี 21 แถวแบบนี้)
        $this->member($own, $this->teacher, 3);

        $this->assertCount(1, $this->teaching($this->stranger)->json('teaching.data'));
    }

    public function test_being_a_student_does_not_count_as_teaching(): void
    {
        $enrolled = $this->course('Enrolled', $this->stranger);
        $this->member($enrolled, $this->teacher, 1);

        $this->assertSame([], $this->names($this->teaching($this->stranger)->assertStatus(200)));
    }

    public function test_a_pending_teacher_invitation_does_not_count_yet(): void
    {
        $invited = $this->course('Invited', $this->stranger);
        $this->member($invited, $this->teacher, 3, 0);

        $this->assertSame([], $this->names($this->teaching($this->stranger)->assertStatus(200)));
    }

    public function test_unpublished_courses_are_not_listed_even_for_the_owner(): void
    {
        $this->course('Published');
        $this->course('Draft', null, 2);
        $this->course('Archived', null, 3);

        $this->assertSame(['Published'], $this->names($this->teaching($this->teacher)->assertStatus(200)));
    }

    public function test_student_counts_are_per_course_and_in_total(): void
    {
        $a = $this->course('A');
        $b = $this->course('B');

        foreach (range(1, 3) as $i) {
            $this->member($a, User::factory()->create(), 1);
        }
        $this->member($b, User::factory()->create(), 1);
        // ไม่ควรถูกนับ: คำขอยังไม่อนุมัติ กับคนที่เป็นครูไม่ใช่นักเรียน
        $this->member($b, User::factory()->create(), 1, 0);
        $this->member($b, User::factory()->create(), 3);

        $response = $this->teaching($this->stranger)->assertStatus(200);
        $counts = collect($response->json('teaching.data'))->pluck('students_count', 'name');

        $this->assertSame(3, $counts['A']);
        $this->assertSame(1, $counts['B']);
        $this->assertSame(4, $response->json('total_students'));
    }

    public function test_total_students_counts_every_course_not_just_the_first_page(): void
    {
        foreach (range(1, 15) as $i) {
            $course = $this->course("C{$i}");
            $this->member($course, User::factory()->create(), 1);
        }

        $response = $this->teaching($this->stranger, '?per_page=5')->assertStatus(200);

        // 5 คอร์สต่อหน้า แต่ยอดรวมต้องเป็นของทั้ง 15 คอร์ส
        $this->assertCount(5, $response->json('teaching.data'));
        $this->assertSame(15, $response->json('total_students'));
    }

    public function test_it_lists_academies_where_the_user_is_staff_or_owner(): void
    {
        $owned = Academy::create(['name' => 'OwnedSchool', 'user_id' => $this->teacher->id]);
        $staffed = Academy::create(['name' => 'StaffedSchool', 'user_id' => $this->stranger->id]);
        $asStudent = Academy::create(['name' => 'StudentSchool', 'user_id' => $this->stranger->id]);
        $pending = Academy::create(['name' => 'PendingSchool', 'user_id' => $this->stranger->id]);

        // academy_members.role เป็นสตริง ไม่ใช่ตัวเลข · status 2 = อนุมัติแล้ว
        DB::table('academy_members')->insert([
            ['academy_id' => $staffed->id, 'user_id' => $this->teacher->id, 'role' => 'teacher', 'status' => 2],
            ['academy_id' => $asStudent->id, 'user_id' => $this->teacher->id, 'role' => 'student', 'status' => 2],
            ['academy_id' => $pending->id, 'user_id' => $this->teacher->id, 'role' => 'teacher', 'status' => 1],
        ]);

        $names = array_column($this->teaching($this->stranger)->assertStatus(200)->json('academies'), 'name');
        sort($names);

        $this->assertSame(['OwnedSchool', 'StaffedSchool'], $names);
        $this->assertNotNull($owned->fresh());
    }

    public function test_it_does_not_run_a_query_per_course(): void
    {
        foreach (range(1, 3) as $i) {
            $this->member($this->course("C{$i}"), User::factory()->create(), 1);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->teaching($this->stranger)->assertStatus(200);
        $forThree = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(4, 9) as $i) {
            $this->member($this->course("C{$i}"), User::factory()->create(), 1);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->teaching($this->stranger)->assertStatus(200);
        $forNine = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($forThree, $forNine, 'จำนวน query ต้องไม่โตตามจำนวนคอร์ส');
    }

    public function test_empty_state_is_an_empty_list_not_an_error(): void
    {
        $this->teaching($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'teaching.data')
            ->assertJsonCount(0, 'academies')
            ->assertJsonPath('total_students', 0);
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/no-such-user-xyz/teaching')
            ->assertStatus(404);
    }
}
