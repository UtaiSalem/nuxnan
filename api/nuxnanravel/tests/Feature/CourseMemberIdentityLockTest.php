<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Academy;
use App\Models\AcademyMember;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseMemberIdentityLockTest extends TestCase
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
            'last_accessed_tab' => 3,
        ]);
        $this->actingAs($this->student, 'api');
    }

    private function url(string $action = 'update-own-profile', ?Course $course = null): string
    {
        $course ??= $this->course;

        return "/api/courses/{$course->id}/members/{$this->member->id}/{$action}";
    }

    private function group(array $attributes = []): CourseGroup
    {
        return CourseGroup::factory()->create(array_merge([
            'user_id' => $this->course->user_id,
            'course_id' => $this->course->id,
            'privacy' => 'public',
        ], $attributes));
    }

    private function registry(string $status = 'active', int $approval = 2): void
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
            'student_number' => 7, 'status' => $status,
        ]);
        AcademyMember::create([
            'academy_id' => $academy->id, 'user_id' => $this->student->id,
            'student_id' => $student->id, 'status' => $approval, 'member_code' => 'A01',
        ]);
        $this->member->update(['member_code' => 'A01']);
    }

    public function test_order_number_is_locked_when_classroom_has_active_number(): void
    {
        $this->registry();
        $this->patchJson($this->url(), ['order_number' => 99])
            ->assertUnprocessable()->assertJsonPath('locked_fields', ['order_number']);
        $this->assertSame(7, $this->member->fresh()->order_number);
    }

    public function test_locked_field_accepts_unchanged_value(): void
    {
        $this->registry();
        $this->patchJson($this->url(), ['order_number' => '7', 'member_name' => 'Updated Student'])->assertOk();
        $this->assertSame('Updated Student', $this->member->fresh()->member_name);
        $this->assertSame(7, $this->member->fresh()->order_number);
    }

    public function test_order_number_is_not_locked_when_member_value_is_empty(): void
    {
        $this->registry();
        $this->member->update(['order_number' => null]);
        $this->patchJson($this->url(), ['order_number' => 12])->assertOk();
        $this->assertSame(12, $this->member->fresh()->order_number);
    }

    public function test_order_number_is_not_locked_when_classroom_row_is_not_active(): void
    {
        $this->registry(status: 'superseded');
        $this->patchJson($this->url(), ['order_number' => 12])->assertOk();
        $this->assertSame(12, $this->member->fresh()->order_number);
    }

    public function test_nothing_is_locked_without_academy(): void
    {
        $group = $this->group();
        $this->patchJson($this->url(), [
            'member_name' => 'Updated Student', 'member_code' => 'NEW',
            'order_number' => 12, 'group_id' => $group->id,
        ])->assertOk();
        $this->assertDatabaseHas('course_members', [
            'id' => $this->member->id, 'member_name' => 'Updated Student',
            'member_code' => 'NEW', 'order_number' => 12, 'group_id' => $group->id,
        ]);
        $response = $this->getJson($this->url('own-profile'))->assertOk();
        foreach (['member_name', 'member_code', 'order_number', 'group_id'] as $field) {
            $response->assertJsonPath("data.locked.$field", ['locked' => false, 'reason' => null]);
        }
    }

    public function test_member_code_is_locked_from_approved_academy_member(): void
    {
        $this->registry();
        $this->patchJson($this->url(), ['member_code' => 'NEW'])
            ->assertUnprocessable()->assertJsonPath('locked_fields', ['member_code']);
        $this->assertSame('A01', $this->member->fresh()->member_code);
    }

    public function test_member_code_is_not_locked_when_academy_member_not_approved(): void
    {
        $this->registry(approval: 0);
        $this->patchJson($this->url(), ['member_code' => 'NEW'])->assertOk();
        $this->assertSame('NEW', $this->member->fresh()->member_code);
    }

    public function test_member_name_is_never_locked(): void
    {
        $this->registry();
        $this->patchJson($this->url(), ['member_name' => 'Updated Student'])->assertOk();
        $this->assertSame('Updated Student', $this->member->fresh()->member_name);
        $this->getJson($this->url('own-profile'))->assertOk()
            ->assertJsonPath('data.locked.member_name', ['locked' => false, 'reason' => null]);
    }

    public function test_group_is_locked_when_current_group_is_classroom_synced(): void
    {
        $this->registry();
        $original = $this->group(['classroom_synced_at' => now()]);
        $other = $this->group();
        $this->member->update(['group_id' => $original->id]);
        $this->patchJson($this->url(), ['group_id' => $other->id])
            ->assertUnprocessable()->assertJsonPath('locked_fields', ['group_id']);
        $this->assertEquals($original->id, $this->member->fresh()->group_id);
        $this->assertDatabaseMissing('course_group_members', [
            'group_id' => $other->id, 'user_id' => $this->student->id,
        ]);
    }

    public function test_group_is_not_locked_when_member_has_no_group(): void
    {
        $this->registry();
        $this->group(['classroom_synced_at' => now()]);
        $group = $this->group();
        $this->patchJson($this->url(), ['group_id' => $group->id])->assertOk();
        $this->assertEquals($group->id, $this->member->fresh()->group_id);
    }

    public function test_role_4_member_is_never_locked(): void
    {
        $this->registry();
        $original = $this->group(['classroom_synced_at' => now()]);
        $other = $this->group();
        $this->member->update(['role' => 4, 'group_id' => $original->id]);
        $this->patchJson($this->url(), [
            'member_name' => 'Updated Student', 'member_code' => 'NEW',
            'order_number' => 99, 'group_id' => $other->id,
        ])->assertOk();
        $this->assertDatabaseHas('course_members', [
            'id' => $this->member->id, 'member_name' => 'Updated Student',
            'member_code' => 'NEW', 'order_number' => 99, 'group_id' => $other->id,
        ]);
    }

    public function test_own_profile_endpoint_returns_values_locks_and_groups(): void
    {
        $this->registry();
        $z = $this->group(['name' => 'Z', 'sort_order' => 2]);
        $a = $this->group(['name' => 'A', 'sort_order' => 2]);
        $first = $this->group(['name' => 'First', 'sort_order' => 1]);
        $this->group(['course_id' => Course::factory()->create()->id]);
        $response = $this->getJson($this->url('own-profile'))->assertOk()
            ->assertJsonStructure(['success', 'data' => [
                'member_id', 'values' => ['member_name', 'member_code', 'order_number', 'group_id'],
                'effective' => ['member_name', 'member_code', 'order_number'], 'identity_source',
                'locked' => [
                    'member_name' => ['locked', 'reason'], 'member_code' => ['locked', 'reason'],
                    'order_number' => ['locked', 'reason'], 'group_id' => ['locked', 'reason'],
                ], 'groups',
            ]])
            ->assertJsonPath('data.values', [
                'member_name' => 'Original Student', 'member_code' => 'A01', 'order_number' => 7, 'group_id' => null,
            ])
            ->assertJsonPath('data.effective', [
                'member_name' => 'Original Student', 'member_code' => 'A01', 'order_number' => 7,
            ])
            ->assertJsonPath('data.identity_source', 'course_override')
            ->assertJsonPath('data.locked.order_number.locked', true)
            ->assertJsonPath('data.locked.member_code.locked', true)
            ->assertJsonPath('data.groups', [
                ['id' => $first->id, 'name' => 'First'], ['id' => $a->id, 'name' => 'A'], ['id' => $z->id, 'name' => 'Z'],
            ]);
        $this->assertCount(4, $response->json('data.locked'));
    }

    public function test_own_profile_endpoint_does_not_leak_pii(): void
    {
        $this->registry();
        $response = $this->getJson($this->url('own-profile'))->assertOk();
        foreach (['email', 'phone', 'wallet'] as $field) {
            $this->assertStringNotContainsString($field, $response->getContent());
        }
    }

    public function test_own_profile_endpoint_rejects_other_member_and_other_course(): void
    {
        $this->getJson($this->url('own-profile', Course::factory()->create()))->assertNotFound();
        $this->actingAs(User::factory()->create(), 'api');
        $this->getJson($this->url('own-profile'))->assertForbidden();
        $this->getJson($this->url('own-profile', Course::factory()->create()))->assertNotFound();
    }
}
