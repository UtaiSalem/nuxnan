<?php

namespace Tests\Feature\Privacy;

use App\Models\AcademicYear;
use App\Models\Academy;
use App\Models\AcademyGroup;
use App\Models\AcademyMember;
use App\Models\AcademyRole;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\MemberTag;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หมายเหตุ: เอนด์พอยต์ `academies/{academy}/tuition-fees` และ `tuition-fees/{id}`
 * ยังไม่ถูกครอบด้วยเทสต์นี้ เพราะติดบั๊ก schema ของเดิม 2 จุดที่ต้องแก้ด้วย migration ก่อน
 *   - ตาราง `tuition_fees` ไม่มีคอลัมน์ `user_id` แต่ `TuitionFee::user()` ผูกกับ `user_id`
 *     → ความสัมพันธ์คืน null เสมอ (จึงยังไม่เคยรั่ว แต่ก็ไม่เคยแสดงผู้ใช้)
 *   - ตาราง `fee_discounts` ไม่มีคอลัมน์ `tuition_fee_id` แต่ `TuitionFee::discounts()` เป็น hasMany
 *     → `GET tuition-fees/{id}` ตอบ 500 (Unknown column 'fee_discounts.tuition_fee_id')
 * ทั้งสองตารางมี 0 แถวบน DB dev ฟีเจอร์นี้จึงยังไม่ถูกใช้งานจริง
 * เมื่อแก้ schema แล้วให้เพิ่ม 2 เคสนี้กลับเข้ามาด้วยแบบแผนเดียวกับเคสอื่นในไฟล์นี้
 */
class AcademyContactDetailsNotLeakedTest extends TestCase
{
    use RefreshDatabase;

    private Academy $academy;

    private User $schoolAdmin;

    private User $victim;

    private Student $student;

    private MemberTag $tag;

    private AcademyGroup $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeFixture();
    }

    private function makeFixture(): void
    {
        $this->schoolAdmin = User::factory()->create();
        $this->academy = Academy::factory()->create();

        $adminRole = AcademyRole::create([
            'academy_id' => $this->academy->id,
            'name' => 'school-admin-privacy-probe',
            'display_name_th' => 'School Admin Probe',
            'permissions' => [
                'academy.view',
                'students.view',
                'groups.view',
                'members.manage',
                'settings.manage',
            ],
        ]);

        AcademyMember::create([
            'academy_id' => $this->academy->id,
            'user_id' => $this->schoolAdmin->id,
            'academy_role_id' => $adminRole->id,
            'role' => 'admin',
            'status' => 2,
        ]);

        $this->assertNotEquals($this->academy->user_id, $this->schoolAdmin->id);
        $this->assertFalse($this->schoolAdmin->isSuperAdmin());

        $this->victim = User::factory()->create([
            'email' => 'victim-secret-leak-probe-academy@example.test',
            'phone_number' => '0899999002',
            'personal_code' => '99000002',
            'name' => 'Victim Probe Member',
            'pp' => 100000,
            'email_verified_at' => now(),
        ]);

        $year = AcademicYear::create([
            'academy_id' => $this->academy->id,
            'name' => '2569',
            'is_current' => true,
            'start_date' => '2026-05-16',
            'end_date' => '2027-03-31',
        ]);

        $semester = Semester::create([
            'academic_year_id' => $year->id,
            'semester_number' => Semester::SEMESTER_1,
            'name' => 'ภาคเรียนที่ 1',
            'start_date' => '2026-05-16',
            'end_date' => '2026-10-15',
            'is_current' => true,
        ]);

        $classroom = Classroom::create([
            'academy_id' => $this->academy->id,
            'academic_year_id' => $year->id,
            'grade_level' => 'ม.1',
            'section' => '1',
            'name' => 'ม.1/1',
            'status' => Classroom::STATUS_ACTIVE,
            'is_active' => true,
        ]);

        $this->student = Student::create([
            'academy_id' => $this->academy->id,
            'user_id' => $this->victim->id,
            'student_id' => 'PROBE-STU-002',
            'title_prefix_th' => 'นาย',
            'first_name_th' => 'เหยื่อทดสอบ',
            'last_name_th' => 'โรงเรียน',
            'status' => 'active',
        ]);

        ClassroomStudent::create([
            'academy_id' => $this->academy->id,
            'classroom_id' => $classroom->id,
            'student_id' => $this->student->id,
            'academic_year_id' => $year->id,
            'student_number' => 1,
            'status' => ClassroomStudent::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);

        $victimMember = AcademyMember::create([
            'academy_id' => $this->academy->id,
            'user_id' => $this->victim->id,
            'student_id' => $this->student->id,
            'role' => 'student',
            'status' => 1,
        ]);

        $this->tag = MemberTag::create([
            'academy_id' => $this->academy->id,
            'name' => 'Probe Tag',
            'slug' => 'probe-tag',
            'color' => '#6366f1',
            'is_active' => true,
        ]);

        $this->tag->members()->attach($victimMember->id, [
            'assigned_by' => $this->schoolAdmin->id,
        ]);

        $this->department = AcademyGroup::create([
            'academy_id' => $this->academy->id,
            'name' => 'ฝ่ายวิชาการทดสอบ',
            'type' => 'department',
            'settings' => [
                'head_user_id' => $this->victim->id,
            ],
        ]);

        $this->department->members()->attach($this->victim->id, [
            'role' => 'head',
        ]);
    }

    private function assertEndpointDoesNotLeakContactDetails(string $url, ?string $expectedVictimMarker = null): void
    {
        $res = $this->actingAs($this->schoolAdmin, 'api')
            ->getJson($url)
            ->assertOk();

        $body = $res->getContent();

        $this->assertStringNotContainsString($this->victim->email, $body, "{$url} leaked email");
        $this->assertStringNotContainsString($this->victim->phone_number, $body, "{$url} leaked phone");
        $this->assertStringNotContainsString($this->victim->personal_code, $body, "{$url} leaked personal_code");

        $marker = $expectedVictimMarker ?? $this->victim->name;
        $this->assertStringContainsString($marker, $body, "{$url} returned no victim row at all");
    }

    public function test_classrooms_students_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/classrooms/students";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_students_index_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/students";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_student_show_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/students/{$this->student->id}";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_pending_requests_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/pending-requests";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_member_tag_members_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/member-tags/{$this->tag->id}/members";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_departments_index_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/departments";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_department_show_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/departments/{$this->department->id}";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }

    public function test_department_members_does_not_leak_contact_details(): void
    {
        $url = "/api/academies/{$this->academy->id}/departments/{$this->department->id}/members";

        $this->assertEndpointDoesNotLeakContactDetails($url);
    }
}
