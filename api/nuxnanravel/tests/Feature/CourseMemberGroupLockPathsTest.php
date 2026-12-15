<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Academy;
use App\Models\AcademyMember;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CourseGroupMember;
use App\Models\CourseMember;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The registry group lock has to hold on every self-service path that writes
 * course_members.group_id, not just PATCH update-own-profile:
 *   1. POST /courses/{course}/members                     (storemember, existing member)
 *   2. POST /courses/{course}/groups/{group}/members/join  (CourseGroupMemberController::store)
 *   3. POST /courses/{course}/groups/{group}/members/leave (CourseGroupMemberController::leave)
 */
class CourseMemberGroupLockPathsTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $course;

    private CourseMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        $teacher = User::factory()->create();
        $this->student = User::factory()->create();
        $this->course = Course::factory()->create(['user_id' => $teacher->id]);
        $this->member = CourseMember::create([
            'course_id' => $this->course->id,
            'user_id' => $this->student->id,
            'course_member_status' => 1,
            'status' => 1,
            'role' => 1,
            'member_name' => 'Original Student',
            'member_code' => 'ST001',
            'order_number' => 7,
        ]);
        $this->actingAs($this->student, 'api');
    }

    private function group(array $attributes = []): CourseGroup
    {
        return CourseGroup::factory()->create(array_merge([
            'user_id' => $this->course->user_id,
            'course_id' => $this->course->id,
            'privacy' => 'public',
        ], $attributes));
    }

    /** Put the student on the school registry so lockedFields() has something to lock. */
    private function registry(): void
    {
        $academy = Academy::create([
            'user_id' => $this->course->user_id, 'name' => 'Test Academy', 'slug' => 'test-'.uniqid(),
        ]);
        $this->course->update(['academy_id' => $academy->id]);
        $year = AcademicYear::create([
            'academy_id' => $academy->id, 'name' => '2026',
            'start_date' => '2026-05-16', 'end_date' => '2027-03-31', 'is_current' => true,
        ]);
        $room = Classroom::create([
            'academy_id' => $academy->id, 'academic_year_id' => $year->id,
            'grade_level' => '5', 'section' => '1', 'name' => 'Room 1',
            'capacity' => 50, 'is_active' => true, 'status' => 'active',
        ]);
        $student = Student::create([
            'user_id' => $this->student->id, 'academy_id' => $academy->id,
            'first_name_th' => 'Student', 'last_name_th' => 'Test', 'student_id' => 'A01',
            'citizen_id' => '1234567890123',
        ]);
        ClassroomStudent::create([
            'academy_id' => $academy->id, 'academic_year_id' => $year->id,
            'classroom_id' => $room->id, 'student_id' => $student->id,
            'student_number' => 7, 'status' => 'active',
        ]);
        AcademyMember::create([
            'academy_id' => $academy->id, 'user_id' => $this->student->id,
            'student_id' => $student->id, 'status' => 2, 'member_code' => 'A01',
        ]);
        $this->member->update(['member_code' => 'A01']);
    }

    /** Current group came from the classroom sync, so it is the registry's to change. */
    private function syncedGroup(): CourseGroup
    {
        $this->registry();
        $synced = $this->group(['classroom_synced_at' => now()]);
        $this->member->update(['group_id' => $synced->id]);
        CourseGroupMember::create([
            'course_id' => $this->course->id, 'group_id' => $synced->id,
            'user_id' => $this->student->id, 'status' => '1',
            'role' => 'member', 'request_status' => 'approved',
        ]);

        return $synced;
    }

    /** Current group is an ordinary self-made group — the student stays free to move. */
    private function freeGroup(): CourseGroup
    {
        $this->registry();
        $free = $this->group();
        $this->member->update(['group_id' => $free->id]);
        CourseGroupMember::create([
            'course_id' => $this->course->id, 'group_id' => $free->id,
            'user_id' => $this->student->id, 'status' => '1',
            'role' => 'member', 'request_status' => 'approved',
        ]);

        return $free;
    }

    private function assertRejected($response): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('locked_fields', ['group_id'])
            ->assertJsonPath('locked.group_id.locked', true);
        $this->assertStringContainsString('ครูผู้สอน', $response->json('message'));
    }

    // ---- path 1: POST /members (existing member re-posts with a group_id) ----

    public function test_storemember_cannot_move_a_registry_owned_member_to_another_group(): void
    {
        $synced = $this->syncedGroup();
        $other = $this->group();

        $this->assertRejected(
            $this->postJson("/api/courses/{$this->course->id}/members", ['group_id' => $other->id])
        );

        $this->assertEquals($synced->id, $this->member->fresh()->group_id);
        $this->assertDatabaseHas('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $synced->id,
        ]);
        $this->assertDatabaseMissing('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $other->id,
        ]);
    }

    public function test_storemember_still_moves_a_member_whose_group_is_not_synced(): void
    {
        $this->freeGroup();
        $other = $this->group();

        $this->postJson("/api/courses/{$this->course->id}/members", ['group_id' => $other->id])
            ->assertOk()->assertJsonPath('already_member', true);

        $this->assertEquals($other->id, $this->member->fresh()->group_id);
    }

    public function test_storemember_accepts_a_repost_of_the_same_locked_group(): void
    {
        $synced = $this->syncedGroup();

        $this->postJson("/api/courses/{$this->course->id}/members", ['group_id' => $synced->id])
            ->assertOk()->assertJsonPath('already_member', true);

        $this->assertEquals($synced->id, $this->member->fresh()->group_id);
    }

    // ---- path 2: POST /groups/{group}/members/join ----

    public function test_join_cannot_pull_a_registry_owned_member_into_another_group(): void
    {
        $synced = $this->syncedGroup();
        $other = $this->group();

        $this->assertRejected(
            $this->postJson("/api/courses/{$this->course->id}/groups/{$other->id}/members/join")
        );

        $this->assertEquals($synced->id, $this->member->fresh()->group_id);
        $this->assertDatabaseHas('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $synced->id,
        ]);
        $this->assertDatabaseMissing('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $other->id,
        ]);
    }

    public function test_join_still_works_when_the_current_group_is_not_synced(): void
    {
        $free = $this->freeGroup();
        $other = $this->group();

        $this->postJson("/api/courses/{$this->course->id}/groups/{$other->id}/members/join")
            ->assertOk()->assertJsonPath('status', 'approved');

        $this->assertEquals($other->id, $this->member->fresh()->group_id);
        $this->assertDatabaseMissing('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $free->id,
        ]);
    }

    public function test_join_still_works_when_the_member_has_no_group_at_all(): void
    {
        $this->registry();
        $this->group(['classroom_synced_at' => now()]);
        $target = $this->group();

        $this->postJson("/api/courses/{$this->course->id}/groups/{$target->id}/members/join")
            ->assertOk()->assertJsonPath('status', 'approved');

        $this->assertEquals($target->id, $this->member->fresh()->group_id);
    }

    public function test_join_is_idempotent_for_the_locked_group_the_member_already_sits_in(): void
    {
        $synced = $this->syncedGroup();

        $this->postJson("/api/courses/{$this->course->id}/groups/{$synced->id}/members/join")
            ->assertOk()->assertJsonPath('status', 'approved');

        $this->assertEquals($synced->id, $this->member->fresh()->group_id);
    }

    // ---- path 3: POST /groups/{group}/members/leave ----

    public function test_leave_cannot_drop_a_registry_owned_group(): void
    {
        $synced = $this->syncedGroup();

        $this->assertRejected(
            $this->postJson("/api/courses/{$this->course->id}/groups/{$synced->id}/members/leave")
        );

        $this->assertEquals($synced->id, $this->member->fresh()->group_id);
        $this->assertDatabaseHas('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $synced->id,
        ]);
    }

    public function test_leave_still_works_when_the_group_is_not_synced(): void
    {
        $free = $this->freeGroup();

        $this->postJson("/api/courses/{$this->course->id}/groups/{$free->id}/members/leave")
            ->assertOk()->assertJsonPath('success', true);

        $this->assertNull($this->member->fresh()->group_id);
        $this->assertDatabaseMissing('course_group_members', [
            'user_id' => $this->student->id, 'group_id' => $free->id,
        ]);
    }

    // ---- the teacher exemption must survive ----

    public function test_a_teacher_can_still_move_a_registry_owned_member(): void
    {
        $synced = $this->syncedGroup();
        $other = $this->group();

        $this->actingAs(User::find($this->course->user_id), 'api');

        $this->patchJson(
            "/api/courses/{$this->course->id}/members/{$this->member->id}/update",
            ['group_id' => $other->id]
        )->assertOk();

        $this->assertEquals($other->id, $this->member->fresh()->group_id);
        $this->assertNotEquals($synced->id, $this->member->fresh()->group_id);
    }

    public function test_role_4_member_is_still_free_to_move_itself(): void
    {
        $this->syncedGroup();
        $other = $this->group();
        $this->member->update(['role' => 4]);

        $this->postJson("/api/courses/{$this->course->id}/groups/{$other->id}/members/join")
            ->assertOk();

        $this->assertEquals($other->id, $this->member->fresh()->group_id);
    }
}
