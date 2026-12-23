<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Academy;
use App\Models\AcademyMember;
use App\Models\AcademyRole;
use App\Models\Classroom;
use App\Models\ClassroomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomIndexPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_students_view_can_list_classrooms_across_years(): void
    {
        [$academy, $user, $classroom] = $this->makeFixture('students.view');

        $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms?all_years=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $classroom->id);
    }

    public function test_students_view_can_list_grade_levels(): void
    {
        [$academy, $user] = $this->makeFixture('students.view');

        $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms/grade-levels")
            ->assertOk();
    }

    public function test_students_view_can_list_students(): void
    {
        [$academy, $user] = $this->makeFixture('students.view');

        $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms/students")
            ->assertOk();
    }

    public function test_students_view_cannot_create_classrooms(): void
    {
        [$academy, $user] = $this->makeFixture('students.view');

        $this->actingAs($user, 'api')
            ->postJson("/api/academies/{$academy->id}/classrooms", [])
            ->assertForbidden();
    }

    public function test_students_view_cannot_view_statistics(): void
    {
        [$academy, $user] = $this->makeFixture('students.view');

        $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms/statistics")
            ->assertForbidden();
    }

    public function test_students_view_silently_omits_requested_members(): void
    {
        [$academy, $user, $classroom] = $this->makeFixture('students.view');

        $response = $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms?include_members=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $classroom->id);

        $this->assertArrayNotHasKey('active_members', $response->json('data.0'));
        $this->assertArrayNotHasKey('active_members', $response->json('classrooms.0'));
    }

    public function test_groups_view_includes_requested_members(): void
    {
        [$academy, $user, $classroom, $teacher] = $this->makeFixture('groups.view');

        $this->actingAs($user, 'api')
            ->getJson("/api/academies/{$academy->id}/classrooms?include_members=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $classroom->id)
            ->assertJsonCount(1, 'data.0.active_members')
            ->assertJsonPath('data.0.active_members.0.user.id', $teacher->id)
            ->assertJsonPath('classrooms.0.active_members.0.user.id', $teacher->id);
    }

    private function makeFixture(string $permission): array
    {
        $user = User::factory()->create();
        $academy = Academy::factory()->create();
        $role = AcademyRole::create([
            'academy_id' => $academy->id,
            'name' => 'test-classrooms-role',
            'display_name_th' => 'Test classroom role',
            'permissions' => ['academy.view', $permission],
        ]);
        AcademyMember::create([
            'academy_id' => $academy->id,
            'user_id' => $user->id,
            'academy_role_id' => $role->id,
            'status' => 2,
        ]);

        $this->assertNotEquals($academy->user_id, $user->id);
        $this->assertFalse($user->isSuperAdmin());

        $year = AcademicYear::create([
            'academy_id' => $academy->id,
            'name' => '2569',
            'is_current' => true,
            'start_date' => '2026-05-16',
            'end_date' => '2027-03-31',
        ]);
        $classroom = Classroom::create([
            'academy_id' => $academy->id,
            'academic_year_id' => $year->id,
            'grade_level' => 'ม.1',
            'section' => '1',
            'name' => 'ม.1/1',
        ]);
        $teacher = User::factory()->create();
        ClassroomMember::create([
            'classroom_id' => $classroom->id,
            'user_id' => $teacher->id,
            'role' => ClassroomMember::ROLE_TEACHER,
            'join_method' => ClassroomMember::JOIN_ADMIN,
            'is_active' => true,
        ]);

        return [$academy, $user, $classroom, $teacher];
    }
}
