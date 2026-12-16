<?php

namespace Tests\Feature;

use App\Models\PlearndAdmin;
use App\Models\RevenueSharePolicy;
use App\Models\User;
use App\Services\RevenueSharePolicyResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RevenueSharePolicyVersioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['email_verified_at' => now()]);
        PlearndAdmin::create(['user_id' => $admin->id]);
        $this->actingAs($admin, 'api');
    }

    private function payload(string $scopeType = 'course', ?int $scopeId = 5): array
    {
        return [
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'student_pct' => 60,
            'course_pct' => 25,
            'academy_pct' => 10,
            'platform_pct' => 5,
            'effective_from' => now()->subDay()->toDateTimeString(),
        ];
    }

    public function test_first_policy_in_scope_gets_version_one(): void
    {
        $response = $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload())
            ->assertCreated()->assertJsonPath('data.version', 1);

        $this->assertDatabaseHas('revenue_share_policies', [
            'id' => $response->json('data.id'), 'version' => 1, 'created_by' => auth()->id(),
        ]);
    }

    public function test_second_policy_in_same_scope_gets_version_two(): void
    {
        $first = $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload())->assertCreated();
        $second = $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload())
            ->assertCreated()->assertJsonPath('data.version', 2);

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseHas('revenue_share_policies', ['id' => $first->json('data.id'), 'version' => 1]);
        $this->assertDatabaseHas('revenue_share_policies', ['id' => $second->json('data.id'), 'version' => 2]);
        $this->assertSame(2, RevenueSharePolicy::where('scope_type', 'course')->where('scope_id', 5)->count());
    }

    public function test_different_scope_starts_its_own_version_counter(): void
    {
        $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload())->assertCreated();
        $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload('course', 6))
            ->assertCreated()->assertJsonPath('data.version', 1);
        $this->postJson('/api/plearnd-admin/revenue-share-policies', $this->payload('academy', 5))
            ->assertCreated()->assertJsonPath('data.version', 1);
    }

    public function test_updating_older_policy_uses_scope_maximum_and_keeps_its_id(): void
    {
        $older = RevenueSharePolicy::create($this->payload() + ['version' => 1]);
        $newer = RevenueSharePolicy::create($this->payload() + ['version' => 2]);

        $this->patchJson('/api/plearnd-admin/revenue-share-policies/'.$older->id, ['notes' => 'Updated'])
            ->assertOk()->assertJsonPath('data.id', $older->id)->assertJsonPath('data.version', 3);

        $this->assertDatabaseHas('revenue_share_policies', ['id' => $older->id, 'version' => 3, 'notes' => 'Updated']);
        $this->assertDatabaseHas('revenue_share_policies', ['id' => $newer->id, 'version' => 2]);
        $this->assertSame(2, RevenueSharePolicy::where('scope_type', 'course')->where('scope_id', 5)->count());
    }

    public function test_resolver_breaks_equal_version_ties_with_higher_id(): void
    {
        $version = (int) RevenueSharePolicy::where('scope_type', 'platform')->whereNull('scope_id')->max('version') + 1;
        $row = $this->payload('platform', null) + ['version' => $version];
        $lowerId = DB::table('revenue_share_policies')->insertGetId($row);
        $higherId = DB::table('revenue_share_policies')->insertGetId($row);

        $this->assertGreaterThan($lowerId, $higherId);

        $connection = (new RevenueSharePolicy)->getConnection();
        $wasLogging = $connection->logging();
        $queryOffset = count($connection->getQueryLog());
        $connection->enableQueryLog();

        try {
            $resolved = app(RevenueSharePolicyResolver::class)->resolve(null, null, null);
            $queries = array_slice($connection->getQueryLog(), $queryOffset);
        } finally {
            if (! $wasLogging) {
                $connection->disableQueryLog();
            }
        }

        $this->assertSame($higherId, $resolved->id);

        // MySQL may return the higher ID by chance even without an explicit tiebreaker.
        $policyQueries = array_values(array_filter($queries, fn (array $query) => str_contains($query['query'], 'revenue_share_policies')));
        $this->assertNotEmpty($policyQueries);
        foreach ($policyQueries as $query) {
            $this->assertMatchesRegularExpression('/order by\s+[`"\[]?version[`"\]]?\s+desc,\s*[`"\[]?id[`"\]]?\s+desc/i', $query['query']);
        }
    }

    public function test_unique_index_rejects_duplicate_non_null_scope_version(): void
    {
        $row = $this->payload() + ['version' => 1];
        DB::table('revenue_share_policies')->insert($row);

        $this->expectException(QueryException::class);
        DB::table('revenue_share_policies')->insert($row);
    }
}
