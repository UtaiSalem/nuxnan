<?php

namespace Tests\Feature\Admin;

use App\Models\PlearndAdmin;
use App\Models\Role;
use App\Models\User;
use App\Services\QueueHealthService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueueHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $plearndAdmin;

    private User $nonPlatformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();

        $adminRole = Role::firstOrCreate(['name' => 'ADMIN']);

        $this->plearndAdmin = User::factory()->create([
            'email' => 'queue-health-plearnd-admin@example.test',
            'email_verified_at' => now(),
        ]);
        $this->plearndAdmin->roles()->syncWithoutDetaching([$adminRole->id]);
        PlearndAdmin::create(['user_id' => $this->plearndAdmin->id]);

        $this->nonPlatformAdmin = User::factory()->create([
            'email' => 'queue-health-plain-admin@example.test',
            'email_verified_at' => now(),
        ]);
        $this->nonPlatformAdmin->roles()->syncWithoutDetaching([$adminRole->id]);
    }

    public function test_empty_queues_are_healthy(): void
    {
        $report = app(QueueHealthService::class)->check();

        $this->assertTrue($report['healthy']);
        $this->assertSame([], $report['problems']);
        $this->assertSame(0, $report['pending']);
        $this->assertNull($report['oldest_wait_minutes']);
    }

    public function test_backlog_queue_is_ignored(): void
    {
        $twoDaysAgo = now()->subDays(2)->getTimestamp();
        $rows = [];

        for ($i = 0; $i < 600; $i++) {
            $rows[] = [
                'queue' => 'backlog',
                'payload' => '{}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => $twoDaysAgo,
                'created_at' => $twoDaysAgo,
            ];
        }

        DB::table('jobs')->insert($rows);

        $report = app(QueueHealthService::class)->check();

        $this->assertTrue($report['healthy']);
        $this->assertSame(0, $report['pending']);
        $this->assertNull($report['oldest_wait_minutes']);
        $this->assertSame([], $report['by_queue']);
        $this->assertSame([], $report['problems']);
    }

    public function test_exceeding_max_pending_is_unhealthy(): void
    {
        $now = now()->getTimestamp();
        $rows = [];

        for ($i = 0; $i < 501; $i++) {
            $rows[] = [
                'queue' => 'default',
                'payload' => '{}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => $now,
                'created_at' => $now,
            ];
        }

        DB::table('jobs')->insert($rows);

        $report = app(QueueHealthService::class)->check();

        $this->assertFalse($report['healthy']);
        $this->assertSame(501, $report['pending']);
        $this->assertTrue(
            collect($report['problems'])->contains(fn (string $p) => str_starts_with($p, 'งานค้างในคิว 501'))
        );
    }

    public function test_unreserved_old_job_is_unhealthy(): void
    {
        $this->travelTo(now()->startOfMinute());
        $twentyMinAgo = now()->subMinutes(20)->getTimestamp();

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $twentyMinAgo,
            'created_at' => $twentyMinAgo,
        ]);

        $report = app(QueueHealthService::class)->check();

        $this->assertFalse($report['healthy']);
        $this->assertSame(20, $report['oldest_wait_minutes']);
        $this->assertNotEmpty($report['problems']);
    }

    public function test_reserved_old_job_is_healthy(): void
    {
        $this->travelTo(now()->startOfMinute());
        $twentyMinAgo = now()->subMinutes(20)->getTimestamp();

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 1,
            'reserved_at' => now()->getTimestamp(),
            'available_at' => $twentyMinAgo,
            'created_at' => $twentyMinAgo,
        ]);

        $report = app(QueueHealthService::class)->check();

        $this->assertTrue($report['healthy']);
        $this->assertNull($report['oldest_wait_minutes']);
        $this->assertSame([], $report['problems']);
    }

    public function test_delayed_job_is_healthy(): void
    {
        $this->travelTo(now()->startOfMinute());
        $nowTs = now()->getTimestamp();

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->addMinutes(30)->getTimestamp(),
            'created_at' => $nowTs,
        ]);

        $report = app(QueueHealthService::class)->check();

        $this->assertTrue($report['healthy']);
        $this->assertNull($report['oldest_wait_minutes']);
    }

    public function test_failed_jobs_within_last_hour_only_are_counted(): void
    {
        $this->travelTo(now()->startOfMinute());

        // 12 failed jobs older than 1 hour — should NOT count
        $oldRows = [];
        for ($i = 0; $i < 12; $i++) {
            $oldRows[] = [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'RuntimeException: old failure',
                'failed_at' => now()->subMinutes(65)->toDateTimeString(),
            ];
        }
        DB::table('failed_jobs')->insert($oldRows);

        $healthyReport = app(QueueHealthService::class)->check();
        $this->assertTrue($healthyReport['healthy']);
        $this->assertSame(0, $healthyReport['failed_last_hour']);

        // 11 failed jobs within last 1 hour — should be unhealthy
        $recentRows = [];
        for ($i = 0; $i < 11; $i++) {
            $recentRows[] = [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'RuntimeException: recent failure',
                'failed_at' => now()->subMinutes(10)->toDateTimeString(),
            ];
        }
        DB::table('failed_jobs')->insert($recentRows);

        $unhealthyReport = app(QueueHealthService::class)->check();
        $this->assertFalse($unhealthyReport['healthy']);
        $this->assertSame(11, $unhealthyReport['failed_last_hour']);
    }

    public function test_plearnd_admin_can_fetch_queue_health(): void
    {
        $response = $this->actingAs($this->plearndAdmin, 'api')
            ->getJson('/api/admin/queue-health');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'healthy',
                    'checked_at',
                    'pending',
                    'oldest_wait_minutes',
                    'failed_last_hour',
                    'by_queue',
                    'problems',
                ],
            ]);
    }

    public function test_non_platform_admin_receives_forbidden(): void
    {
        $response = $this->actingAs($this->nonPlatformAdmin, 'api')
            ->getJson('/api/admin/queue-health');

        $response->assertForbidden();
    }

    public function test_unauthenticated_request_receives_unauthorized(): void
    {
        $response = $this->getJson('/api/admin/queue-health');

        $response->assertUnauthorized();
    }

    public function test_command_logs_critical_once_per_hour_when_unhealthy(): void
    {
        Cache::forget('queue-health:alerted');
        Log::spy();

        $twentyMinAgo = now()->subMinutes(20)->getTimestamp();
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $twentyMinAgo,
            'created_at' => $twentyMinAgo,
        ]);

        $this->artisan('queue:health-check')->assertSuccessful();
        $this->artisan('queue:health-check')->assertSuccessful();

        Log::shouldHaveReceived('critical')->once();
    }

    public function test_command_does_not_log_critical_when_healthy(): void
    {
        Cache::forget('queue-health:alerted');
        Log::spy();

        $this->artisan('queue:health-check')->assertSuccessful();

        Log::shouldNotHaveReceived('critical');
    }
}
