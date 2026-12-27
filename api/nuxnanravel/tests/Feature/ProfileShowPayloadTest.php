<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseMember;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.6 — `show` ก้อนใหญ่
 * เพิ่ม visibility / counts / roles / level_name · ลบ grade ที่แต่งขึ้น ·
 * ชั้นเรียนจริงจาก classrooms
 */
class ProfileShowPayloadTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $friend;

    private User $stranger;

    private UserProfile $ownerProfile;

    private Academy $academy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['xp_level' => 2, 'current_xp' => 150, 'xp_for_next_level' => 400]);
        $this->friend = User::factory()->create();
        $this->stranger = User::factory()->create();

        $this->ownerProfile = UserProfile::create([
            'user_id' => $this->owner->id,
            'privacy_settings' => 'public',
        ]);
        UserProfile::create(['user_id' => $this->friend->id]);
        UserProfile::create(['user_id' => $this->stranger->id]);

        $this->owner->befriend($this->friend);
        $this->friend->acceptFriendRequest($this->owner);

        $this->academy = Academy::create([
            'name' => uniqid('ShowAcademy_'),
            'user_id' => $this->owner->id,
        ]);

        DB::table('level_definitions')->insert([
            ['level' => 1, 'name' => 'Level 1', 'name_th' => 'เลเวล 1', 'xp_required' => 100],
            ['level' => 2, 'name' => 'Level 2', 'name_th' => 'ผู้เริ่มต้น', 'xp_required' => 300],
        ]);
    }

    private function show(?User $viewer): TestResponse
    {
        $url = "/api/users/{$this->owner->id}/show";

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    private function course(string $name, ?User $owner = null, int $status = 1): Course
    {
        return Course::create([
            'user_id' => ($owner ?? $this->owner)->id,
            'instructor_id' => ($owner ?? $this->owner)->id,
            'academy_id' => $this->academy->id,
            'name' => $name,
            'status' => $status,
        ]);
    }

    /**
     * ⚠️ `students.student_id` คือ **รหัสนักเรียน (สตริง)** ไม่ใช่ foreign key
     * ส่วน `classroom_students.student_id` ชี้ `students.id` — ชื่อซ้ำกันแต่คนละความหมาย
     */
    private function studentRecord(): int
    {
        return DB::table('students')->insertGetId([
            'user_id' => $this->owner->id,
            'student_id' => uniqid('s'),
            'first_name_th' => 'ทดสอบ',
            'last_name_th' => 'ระบบ',
        ]);
    }

    private function academicYear(string $name, bool $current): int
    {
        return DB::table('academic_years')->insertGetId([
            'academy_id' => $this->academy->id,
            'name' => $name,
            'start_date' => '2026-05-01',
            'end_date' => '2027-03-31',
            'is_current' => $current ? 1 : 0,
        ]);
    }

    private function classroom(int $yearId, string $name, string $gradeLevel = 'ม.3', string $section = '2'): int
    {
        return DB::table('classrooms')->insertGetId([
            'academy_id' => $this->academy->id,
            'academic_year_id' => $yearId,
            'academic_year' => '2569',
            'grade_level' => $gradeLevel,
            'section' => $section,
            'name' => $name,
        ]);
    }

    private function placeInClassroom(int $yearId, int $classroomId, string $status): void
    {
        DB::table('classroom_students')->insert([
            'academy_id' => $this->academy->id,
            'academic_year_id' => $yearId,
            'classroom_id' => $classroomId,
            'student_id' => $this->studentRecord(),
            'status' => $status,
        ]);
    }

    public function test_the_fabricated_grade_is_gone(): void
    {
        // ของเดิม: ไม่มีระเบียนนักเรียน → เอาเลเวลเกมมาแปลงเป็น ม.1–ม.6
        $body = $this->show($this->owner)->assertStatus(200)->getContent();

        $this->show($this->owner)->assertJsonMissingPath('data.grade');
        $this->assertStringNotContainsString('"grade"', $body);
    }

    public function test_level_name_comes_from_the_level_definitions(): void
    {
        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.level', 2)
            ->assertJsonPath('data.level_name', 'ผู้เริ่มต้น');
    }

    public function test_a_level_without_a_definition_still_gets_a_name(): void
    {
        $this->owner->forceFill(['xp_level' => 37])->save();

        $this->show($this->stranger)->assertJsonPath('data.level_name', 'เลเวล 37');
    }

    public function test_roles_come_from_the_roles_table_not_from_guesswork(): void
    {
        $instructorId = DB::table('roles')->insertGetId([
            'name' => 'INSTRUCTOR',
            'display_name' => 'INSTRUCTOR',
            'status' => 1,
        ]);
        DB::table('user_roles')->insert(['user_id' => $this->owner->id, 'role_id' => $instructorId]);

        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.roles', ['INSTRUCTOR']);
    }

    public function test_roles_is_an_empty_list_when_the_user_has_none(): void
    {
        $this->show($this->stranger)->assertJsonPath('data.roles', []);
    }

    public function test_visibility_tells_the_page_which_tabs_to_draw(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'friends']);

        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.visibility.learning', false)
            ->assertJsonPath('data.visibility.posts', [3]);

        $this->show($this->friend)
            ->assertJsonPath('data.visibility.learning', true)
            ->assertJsonPath('data.visibility.posts', [2, 3]);

        $this->show($this->owner)
            ->assertJsonPath('data.visibility.learning', true)
            ->assertJsonPath('data.visibility.posts', [1, 2, 3]);
    }

    public function test_counts_match_the_tab_endpoints(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $enrolled = $this->course('Enrolled', $this->stranger);
        CourseMember::create([
            'course_id' => $enrolled->id,
            'user_id' => $this->owner->id,
            'role' => 1,
            'status' => 1,
            'completion_status' => 'in_progress',
        ]);

        $taught = $this->course('Taught');
        $coTaught = $this->course('CoTaught', $this->stranger);
        CourseMember::create([
            'course_id' => $coTaught->id,
            'user_id' => $this->owner->id,
            'role' => 4,
            'status' => 1,
            'completion_status' => 'in_progress',
        ]);

        $member = CourseMember::create([
            'course_id' => $taught->id,
            'user_id' => $this->owner->id,
            'role' => 1,
            'status' => 1,
            'completion_status' => 'completed',
        ]);
        CourseCertificate::create([
            'certificate_number' => 'CERT-1',
            'course_member_id' => $member->id,
            'course_id' => $taught->id,
            'student_id' => $this->owner->id,
            'type' => CourseCertificate::TYPE_COMPLETION,
            'grade' => 'A',
            'student_name' => 'ทดสอบ',
            'course_title' => 'Taught',
            'completion_date' => now(),
            'issue_date' => now(),
            'verification_code' => 'VC-1',
            'status' => CourseCertificate::STATUS_ISSUED,
        ]);

        DB::table('typing_achievements')->insert([
            'id' => 1, 'key' => 'k1', 'name' => 'K1', 'description' => 'd',
            'icon' => '🎯', 'condition' => '{}', 'xp_reward' => 5, 'is_active' => 1,
        ]);
        DB::table('typing_user_achievements')->insert([
            'user_id' => $this->owner->id, 'achievement_id' => 1, 'earned_at' => now(),
        ]);

        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.counts.learning', 2)      // Enrolled + Taught (เรียนเองด้วย)
            ->assertJsonPath('data.counts.certificates', 1)
            ->assertJsonPath('data.counts.teaching', 2)      // Taught (เจ้าของ) + CoTaught (ครูร่วม)
            ->assertJsonPath('data.counts.achievements', 1)
            ->assertJsonPath('data.counts.friends', 1);
    }

    public function test_hidden_counts_are_null_not_zero(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'private']);

        $enrolled = $this->course('Enrolled', $this->stranger);
        CourseMember::create([
            'course_id' => $enrolled->id,
            'user_id' => $this->owner->id,
            'role' => 1,
            'status' => 1,
            'completion_status' => 'in_progress',
        ]);

        // 0 กับ "ไม่ให้ดู" คนละเรื่อง — ถ้าส่ง 0 หน้าเว็บจะวาดแท็บว่างแทนที่จะซ่อน
        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.counts.learning', null)
            ->assertJsonPath('data.counts.certificates', null);
    }

    public function test_the_classroom_is_the_real_one_from_the_classrooms_table(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $yearId = $this->academicYear('2569', true);
        $this->placeInClassroom($yearId, $this->classroom($yearId, 'ม.3/2'), 'active');

        $this->show($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('data.classroom.name', 'ม.3/2')
            ->assertJsonPath('data.classroom.grade_level', 'ม.3')
            ->assertJsonPath('data.classroom.academy.id', $this->academy->id);
    }

    public function test_a_past_year_classroom_is_history_not_the_current_one(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $oldYear = $this->academicYear('2568', false);
        $this->placeInClassroom($oldYear, $this->classroom($oldYear, 'ม.2/1', 'ม.2', '1'), 'active');

        $this->show($this->stranger)->assertJsonPath('data.classroom', null);
    }

    public function test_a_left_classroom_row_does_not_count_as_current(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $yearId = $this->academicYear('2569', true);
        $this->placeInClassroom($yearId, $this->classroom($yearId, 'ม.3/2'), 'transferred');

        $this->show($this->stranger)->assertJsonPath('data.classroom', null);
    }

    public function test_the_classroom_is_hidden_when_learning_is_hidden(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'private']);

        $yearId = $this->academicYear('2569', true);
        $this->placeInClassroom($yearId, $this->classroom($yearId, 'ม.3/2'), 'active');

        $this->show($this->stranger)->assertJsonPath('data.classroom', null);
        $this->show($this->owner)->assertJsonPath('data.classroom.name', 'ม.3/2');
    }

    public function test_a_user_without_a_student_record_has_no_classroom(): void
    {
        $this->ownerProfile->update(['learning_visibility' => 'public']);

        $this->show($this->stranger)->assertStatus(200)->assertJsonPath('data.classroom', null);
    }

    public function test_money_and_private_fields_are_still_owner_only(): void
    {
        $this->owner->forceFill(['pp' => 500, 'wallet' => 99])->save();

        $strangerBody = $this->show($this->stranger)->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('"points"', $strangerBody);
        $this->assertStringNotContainsString('"wallet"', $strangerBody);

        $this->show($this->owner)->assertJsonPath('data.points', 500);
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/no-such-user-xyz/show')
            ->assertStatus(404);
    }
}
