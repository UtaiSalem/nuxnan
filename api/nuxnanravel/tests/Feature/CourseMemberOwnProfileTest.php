<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\CourseMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseMemberOwnProfileTest extends TestCase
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

    public function test_partial_update_does_not_null_other_fields(): void
    {
        $group = $this->group();
        $this->patchJson($this->url(), ['group_id' => $group->id])->assertOk();
        $member = $this->member->fresh();
        $this->assertSame('Original Student', $member->member_name);
        $this->assertSame('ST001', $member->member_code);
        $this->assertSame(7, $member->order_number);
        $this->assertEquals($group->id, $member->group_id);
    }

    public function test_member_can_update_own_fields(): void
    {
        $group = $this->group();
        $this->patchJson($this->url(), [
            'member_name' => 'Updated Student', 'member_code' => 'ST002',
            'order_number' => 12, 'group_id' => $group->id,
        ])->assertOk();
        $this->assertDatabaseHas('course_members', [
            'id' => $this->member->id, 'member_name' => 'Updated Student',
            'member_code' => 'ST002', 'order_number' => 12, 'group_id' => $group->id,
        ]);
    }

    public function test_cannot_update_other_members_profile(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        $this->patchJson($this->url(), ['member_name' => 'Changed'])->assertForbidden();
        $this->assertSame('Original Student', $this->member->fresh()->member_name);
    }

    public function test_cannot_update_through_another_course(): void
    {
        $otherCourse = Course::factory()->create();
        $this->patchJson($this->url(course: $otherCourse), ['member_name' => 'Changed'])->assertNotFound();
        $this->assertSame('Original Student', $this->member->fresh()->member_name);
    }

    public function test_group_from_another_course_is_rejected(): void
    {
        $original = $this->group();
        $this->member->update(['group_id' => $original->id]);
        $other = $this->group(['course_id' => Course::factory()->create()->id]);
        $this->patchJson($this->url(), ['group_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('group_id');
        $this->assertEquals($original->id, $this->member->fresh()->group_id);
    }

    public function test_private_group_is_rejected(): void
    {
        $group = $this->group(['privacy' => 'private']);
        $this->patchJson($this->url(), ['group_id' => $group->id])->assertUnprocessable();
        $this->assertNull($this->member->fresh()->group_id);
        $this->assertDatabaseMissing('course_group_members', [
            'group_id' => $group->id, 'user_id' => $this->student->id,
        ]);
    }

    public function test_set_active_tab_requires_ownership(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        $this->postJson($this->url('set-active-tab'), ['tab' => 12])->assertForbidden();
        $this->assertSame(3, $this->member->fresh()->last_accessed_tab);
    }

    public function test_set_active_tab_validates_tab(): void
    {
        $this->postJson($this->url('set-active-tab'), ['tab' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors('tab');
        $this->assertSame(3, $this->member->fresh()->last_accessed_tab);
    }

    public function test_set_active_tab_updates_own_row(): void
    {
        $this->postJson($this->url('set-active-tab'), ['tab' => 12])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(12, $this->member->fresh()->last_accessed_tab);
    }
}
