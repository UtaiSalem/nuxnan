<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Public\PublicAcademyController;
use App\Http\Controllers\Api\Public\PublicCourseController;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicDiscoveryRateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        // Keep the real routes and throttle middleware, without database queries or migrations.
        foreach ([PublicCourseController::class, PublicAcademyController::class] as $controller) {
            $this->partialMock($controller, function (MockInterface $mock) {
                foreach (['index', 'show', 'supportSummary'] as $method) {
                    $mock->shouldReceive($method)->andReturnUsing(fn () => response()->json(['data' => []]));
                }
            });
        }
    }

    public function test_eleventh_request_is_allowed_with_default_limit(): void
    {
        $this->assertSame(60, (int) config('platform.public_discovery.per_minute'));

        for ($attempt = 0; $attempt < 11; $attempt++) {
            $this->getJson('/api/public/courses')->assertOk();
        }
    }

    public function test_requests_exceeding_configured_limit_are_throttled(): void
    {
        config(['platform.public_discovery.per_minute' => 2]);

        $this->getJson('/api/public/courses')->assertOk();
        $this->getJson('/api/public/courses')->assertOk();
        $this->getJson('/api/public/courses')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_another_ip_has_its_own_quota(): void
    {
        config(['platform.public_discovery.per_minute' => 1]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $this->getJson('/api/public/courses')->assertOk();
        $this->getJson('/api/public/courses')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        $this->getJson('/api/public/courses')->assertOk();
        $this->getJson('/api/public/courses')->assertStatus(429);
    }

    public function test_courses_and_schools_share_the_same_quota(): void
    {
        config(['platform.public_discovery.per_minute' => 6]);

        foreach (['courses', 'schools'] as $resource) {
            $this->getJson("/api/public/{$resource}")->assertOk();
            $this->getJson("/api/public/{$resource}/example")->assertOk();
            $this->getJson("/api/public/{$resource}/example/support-summary")->assertOk();
        }

        $this->getJson('/api/public/courses')->assertStatus(429);
        $this->getJson('/api/public/schools')->assertStatus(429);
    }

    #[DataProvider('nonPositiveLimits')]
    public function test_non_positive_limit_is_clamped_to_one(int $limit): void
    {
        config(['platform.public_discovery.per_minute' => $limit]);

        $this->getJson('/api/public/courses')->assertOk();
        $this->getJson('/api/public/courses')->assertStatus(429);
    }

    public static function nonPositiveLimits(): array
    {
        return ['zero' => [0], 'negative' => [-10]];
    }
}
