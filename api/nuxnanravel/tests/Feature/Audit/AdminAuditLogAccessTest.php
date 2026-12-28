<?php

namespace Tests\Feature\Audit;

use App\Models\AcademicYear;
use App\Models\Academy;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuditLogAccessTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(?string $roleName = null): User
    {
        $user = User::factory()->create();

        if ($roleName !== null) {
            Role::firstOrCreate(['name' => $roleName]);
            $user->assignRole($roleName);
        }

        return $user;
    }

    private function seedSensitiveLog(?User $actor = null): AuditLog
    {
        $actor ??= User::factory()->create();

        return AuditLog::create([
            'user_id' => $actor->id,
            'action' => AuditLog::ACTION_UPDATED,
            'entity_type' => User::class,
            'entity_id' => $actor->id,
            'module' => 'users',
            'old_values' => ['phone' => '0812345678', 'address' => '123 Secret Rd'],
            'new_values' => ['phone' => '0898765432', 'address' => '456 New Rd'],
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function readRoutes(AuditLog $log): array
    {
        return [
            '/api/admin/audit-logs',
            '/api/admin/audit-logs/actions',
            '/api/admin/audit-logs/modules',
            '/api/admin/audit-logs/summary',
            "/api/admin/audit-logs/entity?entity_type=User&entity_id={$log->entity_id}",
            '/api/admin/audit-logs/export',
            "/api/admin/audit-logs/{$log->id}",
        ];
    }

    #[DataProvider('blockedAdminReadRoles')]
    public function test_non_admin_staff_roles_cannot_read_platform_audit_logs(string $role): void
    {
        $log = $this->seedSensitiveLog();
        $actor = $this->userWithRole($role);

        foreach ($this->readRoutes($log) as $route) {
            $this->actingAs($actor, 'api')
                ->getJson($route)
                ->assertStatus(403, "Expected 403 for role {$role} on {$route}");
        }
    }

    public static function blockedAdminReadRoles(): array
    {
        return [
            'instructor' => ['INSTRUCTOR'],
            'moderator' => ['MODERATOR'],
        ];
    }

    public function test_instructor_export_attempt_is_blocked_and_does_not_write_export_log(): void
    {
        $this->seedSensitiveLog();
        $instructor = $this->userWithRole('INSTRUCTOR');

        $this->actingAs($instructor, 'api')
            ->getJson('/api/admin/audit-logs/export')
            ->assertStatus(403);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => AuditLog::ACTION_EXPORTED,
        ]);
    }

    #[DataProvider('nonAdminUserRoles')]
    public function test_student_vendor_and_plain_users_cannot_access_read_routes_or_my_logs(?string $role): void
    {
        $log = $this->seedSensitiveLog();
        $user = $this->userWithRole($role);

        foreach ([...$this->readRoutes($log), '/api/admin/audit-logs/my-logs'] as $route) {
            $this->actingAs($user, 'api')
                ->getJson($route)
                ->assertStatus(403, 'Expected 403 for role '.($role ?? 'none')." on {$route}");
        }
    }

    public static function nonAdminUserRoles(): array
    {
        return [
            'student' => ['STUDENT'],
            'vendor' => ['VENDOR'],
            'no_role' => [null],
        ];
    }

    public function test_plearnd_admin_without_role_is_blocked_from_admin_audit_logs(): void
    {
        $this->seedSensitiveLog();
        $user = User::factory()->create();
        PlearndAdmin::create(['user_id' => $user->id]);

        $this->actingAs($user, 'api')
            ->getJson('/api/admin/audit-logs')
            ->assertStatus(403);
    }

    public function test_guest_receives_401_on_audit_log_endpoints(): void
    {
        $this->getJson('/api/admin/audit-logs')->assertStatus(401);
        $this->getJson('/api/admin/audit-logs/my-logs')->assertStatus(401);
        $this->deleteJson('/api/admin/audit-logs/cleanup', ['retention_days' => 30])->assertStatus(401);
    }

    public function test_admin_can_access_all_read_routes_and_sees_old_values(): void
    {
        $log = $this->seedSensitiveLog();
        $admin = $this->userWithRole('ADMIN');

        foreach ($this->readRoutes($log) as $route) {
            $this->actingAs($admin, 'api')
                ->getJson($route)
                ->assertStatus(200, "Expected 200 for ADMIN on {$route}");
        }

        $indexResponse = $this->actingAs($admin, 'api')
            ->getJson('/api/admin/audit-logs')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $row = collect($indexResponse->json('data'))->firstWhere('id', $log->id);
        $this->assertNotNull($row);
        $this->assertSame($log->old_values, $row['old_values']);
    }

    public function test_super_admin_can_access_all_read_routes(): void
    {
        $log = $this->seedSensitiveLog();
        $superAdmin = $this->userWithRole('SUPER_ADMIN');

        foreach ($this->readRoutes($log) as $route) {
            $this->actingAs($superAdmin, 'api')
                ->getJson($route)
                ->assertStatus(200, "Expected 200 for SUPER_ADMIN on {$route}");
        }
    }

    public function test_instructor_my_logs_returns_only_own_rows(): void
    {
        $instructor = $this->userWithRole('INSTRUCTOR');
        $otherUser = User::factory()->create();

        $ownLog = AuditLog::create([
            'user_id' => $instructor->id,
            'action' => AuditLog::ACTION_LOGIN,
            'module' => 'auth',
            'created_at' => now(),
        ]);

        $otherLog = AuditLog::create([
            'user_id' => $otherUser->id,
            'action' => AuditLog::ACTION_UPDATED,
            'module' => 'users',
            'created_at' => now(),
        ]);

        $systemLog = AuditLog::create([
            'user_id' => null,
            'action' => AuditLog::ACTION_CREATED,
            'module' => 'system',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($instructor, 'api')
            ->getJson('/api/admin/audit-logs/my-logs')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$ownLog->id], $ids);
        $this->assertNotContains($otherLog->id, $ids);
        $this->assertNotContains($systemLog->id, $ids);
    }

    public function test_cleanup_requires_super_admin_and_deletes_old_logs(): void
    {
        $oldLog = AuditLog::create([
            'user_id' => null,
            'action' => AuditLog::ACTION_UPDATED,
            'module' => 'users',
            'created_at' => now()->subDays(400),
        ]);

        $recentLog = AuditLog::create([
            'user_id' => null,
            'action' => AuditLog::ACTION_UPDATED,
            'module' => 'users',
            'created_at' => now()->subDays(5),
        ]);

        foreach (['ADMIN', 'INSTRUCTOR'] as $role) {
            $this->actingAs($this->userWithRole($role), 'api')
                ->deleteJson('/api/admin/audit-logs/cleanup', ['retention_days' => 30])
                ->assertStatus(403);

            $this->assertDatabaseHas('audit_logs', ['id' => $oldLog->id]);
        }

        $this->actingAs($this->userWithRole('SUPER_ADMIN'), 'api')
            ->deleteJson('/api/admin/audit-logs/cleanup', ['retention_days' => 30])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recentLog->id]);
    }

    public function test_show_route_constraints_and_cleanup_method_not_allowed(): void
    {
        $superAdmin = $this->userWithRole('SUPER_ADMIN');

        $this->actingAs($superAdmin, 'api')
            ->getJson('/api/admin/audit-logs/not-a-number')
            ->assertStatus(404);

        $this->actingAs($superAdmin, 'api')
            ->getJson('/api/admin/audit-logs/cleanup')
            ->assertStatus(405);
    }

    #[DataProvider('invalidIndexQueries')]
    public function test_index_rejects_invalid_query_parameters(string $query): void
    {
        $superAdmin = $this->userWithRole('SUPER_ADMIN');

        $this->actingAs($superAdmin, 'api')
            ->getJson("/api/admin/audit-logs?{$query}")
            ->assertStatus(422);
    }

    public static function invalidIndexQueries(): array
    {
        return [
            'sort_by_disallowed' => ['sort_by=password'],
            'sort_by_array' => ['sort_by[]=id'],
            'sort_order_invalid' => ['sort_order=sideways'],
            'per_page_zero' => ['per_page=0'],
            'per_page_negative' => ['per_page=-1'],
            'per_page_over_max' => ['per_page=101'],
            'per_page_non_numeric' => ['per_page=abc'],
            'entity_type_array' => ['entity_type[]=x'],
        ];
    }

    public function test_index_accepts_allowlisted_sort_by_and_max_per_page(): void
    {
        $this->seedSensitiveLog();
        $superAdmin = $this->userWithRole('SUPER_ADMIN');

        foreach (['created_at', 'id', 'action', 'module', 'user_id', 'entity_type'] as $sortBy) {
            $this->actingAs($superAdmin, 'api')
                ->getJson("/api/admin/audit-logs?sort_by={$sortBy}&sort_order=asc&per_page=100")
                ->assertStatus(200)
                ->assertJsonPath('success', true);
        }
    }

    public function test_summary_rejects_array_start_date(): void
    {
        $superAdmin = $this->userWithRole('SUPER_ADMIN');

        $this->actingAs($superAdmin, 'api')
            ->getJson('/api/admin/audit-logs/summary?start_date[]=x')
            ->assertStatus(422);
    }

    public function test_my_logs_clamps_limit_parameter(): void
    {
        $instructor = $this->userWithRole('INSTRUCTOR');
        $now = now();

        $rows = [];
        for ($i = 0; $i < 105; $i++) {
            $rows[] = [
                'user_id' => $instructor->id,
                'action' => AuditLog::ACTION_VIEWED,
                'module' => 'courses',
                'created_at' => $now->copy()->subSeconds($i),
            ];
        }
        AuditLog::insert($rows);

        $cases = [
            '?limit=100000' => 100,
            // clampLimit uses max(1, min((int) $raw, $max)), so -1 clamps to 1 (never dumps all 105 rows)
            '?limit=-1' => 1,
            '?limit=0' => 1,
            '?limit=abc' => 50,
            '?limit[]=10' => 50,
            '' => 50,
        ];

        foreach ($cases as $query => $expectedCount) {
            $response = $this->actingAs($instructor, 'api')
                ->getJson('/api/admin/audit-logs/my-logs'.$query)
                ->assertStatus(200)
                ->assertJsonPath('success', true);

            $this->assertCount($expectedCount, $response->json('data'), "Unexpected count for /my-logs{$query}");
        }
    }

    public function test_admin_entity_logs_clamps_limit_parameter(): void
    {
        $superAdmin = $this->userWithRole('SUPER_ADMIN');
        $target = User::factory()->create();
        $now = now();

        $rows = [];
        for ($i = 0; $i < 105; $i++) {
            $rows[] = [
                'user_id' => $superAdmin->id,
                'action' => AuditLog::ACTION_UPDATED,
                'entity_type' => User::class,
                'entity_id' => $target->id,
                'module' => 'users',
                'created_at' => $now->copy()->subSeconds($i),
            ];
        }
        AuditLog::insert($rows);

        $base = "/api/admin/audit-logs/entity?entity_type=User&entity_id={$target->id}";

        $cases = [
            '&limit=100000' => 100,
            // clampLimit uses max(1, min((int) $raw, $max)), so -1 clamps to 1 (never dumps all 105 rows)
            '&limit=-1' => 1,
            '&limit=0' => 1,
            '&limit=abc' => 50,
            '&limit[]=10' => 50,
            '' => 50,
        ];

        foreach ($cases as $query => $expectedCount) {
            $response = $this->actingAs($superAdmin, 'api')
                ->getJson($base.$query)
                ->assertStatus(200)
                ->assertJsonPath('success', true);

            $this->assertCount($expectedCount, $response->json('data'), "Unexpected count for /entity{$query}");
        }
    }

    public function test_academy_entity_logs_clamps_negative_limit(): void
    {
        $owner = User::factory()->create();
        $academy = Academy::factory()->create(['user_id' => $owner->id]);

        $academicYear = AcademicYear::create([
            'academy_id' => $academy->id,
            'name' => '2569',
            'start_date' => '2026-05-01',
            'end_date' => '2027-03-31',
        ]);

        $classroom = Classroom::create([
            'academy_id' => $academy->id,
            'academic_year_id' => $academicYear->id,
            'grade_level' => 'ม.1',
            'section' => '1',
            'name' => 'ม.1/1',
        ]);

        $now = now();
        $rows = [];
        for ($i = 0; $i < 105; $i++) {
            $rows[] = [
                'user_id' => $owner->id,
                'academy_id' => $academy->id,
                'action' => AuditLog::ACTION_UPDATED,
                'entity_type' => Classroom::class,
                'entity_id' => $classroom->id,
                'module' => 'academies',
                'created_at' => $now->copy()->subSeconds($i),
            ];
        }
        AuditLog::insert($rows);

        $base = "/api/academies/{$academy->id}/audit-logs/entity?entity_type=Classroom&entity_id={$classroom->id}";

        $this->actingAs($owner, 'api')
            ->getJson($base.'&limit=-1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->actingAs($owner, 'api')
            ->getJson($base.'&limit=100000')
            ->assertStatus(200)
            ->assertJsonCount(100, 'data');
    }
}
