<?php

namespace Tests\Feature;

use App\Models\Advert;
use App\Models\User;
use App\Services\RevenueSharePolicyResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FixDefaultRevenueSharePolicyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = '[ds2-fix-2026-12-16]';

    public function test_unused_legacy_policy_is_corrected_in_place(): void
    {
        $before = $this->preparePolicy([70, 20, 0, 10], str_repeat('ก', 500));
        $migration = $this->migration();
        $migration->up();
        $after = $this->platform()->first();

        $this->assertSame(1, $this->platform()->count());
        $this->assertPercentages([60, 25, 10, 5], $after);
        foreach (['id', 'version', 'scope_type', 'scope_id', 'effective_from', 'effective_to', 'created_at'] as $column) {
            $this->assertSame($before->{$column}, $after->{$column});
        }
        $this->assertStringContainsString(self::MARKER, $after->notes);
        $this->assertLessThanOrEqual(500, mb_strlen($after->notes));
        $migration->up();
        $this->assertEquals($after, $this->platform()->first());
    }

    public function test_already_correct_policy_is_unchanged(): void
    {
        $before = $this->preparePolicy([60, 25, 10, 5]);
        $this->migration()->up();

        $this->assertSame(1, $this->platform()->count());
        $this->assertEquals($before, $this->platform()->first());
        $this->assertStringNotContainsString(self::MARKER, $this->platform()->first()->notes);
    }

    public function test_admin_customised_policy_is_unchanged(): void
    {
        $before = $this->preparePolicy([50, 30, 15, 5], 'Admin custom split');
        $this->migration()->up();

        $this->assertSame(1, $this->platform()->count());
        $this->assertEquals($before, $this->platform()->first());
    }

    public function test_used_legacy_policy_is_closed_and_replaced(): void
    {
        $before = $this->preparePolicy([70, 20, 0, 10]);
        $this->recordUsage($before->id);
        $migration = $this->migration();
        $migration->up();
        $old = $this->platform()->where('id', $before->id)->first();
        $new = $this->platform()->where('version', 2)->first();

        $this->assertSame(2, $this->platform()->count());
        $this->assertNotNull($new);
        $this->assertNotNull($old->effective_to);
        $this->assertSame($old->effective_to, $new->effective_from);
        $this->assertNull($new->effective_to);
        $this->assertNull($new->created_by);
        $this->assertNotNull($new->created_at);
        $this->assertNotNull($new->updated_at);
        $this->assertPercentages([70, 20, 0, 10], $old);
        $this->assertPercentages([60, 25, 10, 5], $new);
        $this->assertStringContainsString(self::MARKER, $old->notes);
        $this->assertStringContainsString(self::MARKER, $new->notes);
        $migration->up();
        $this->assertSame(2, $this->platform()->count());

        $migration->down();
        $this->assertSame(1, $this->platform()->count());
        $this->assertNull($this->platform()->first()->effective_to);
        $this->assertSame($before->notes, $this->platform()->first()->notes);

        // Version allocation must follow the database maximum, not assume 2.
        $higher = (array) $before;
        unset($higher['id']);
        $higher['version'] = 7;
        $higher['effective_to'] = now()->subHour();
        $this->platform()->insert($higher);
        $migration->up();
        $replacement = $this->platform()->where('version', 8)->first();
        $this->assertNotNull($replacement);
        $this->recordUsage($replacement->id);
        $snapshot = $this->platform()->orderBy('id')->get();
        $migration->down();
        $this->assertEquals($snapshot, $this->platform()->orderBy('id')->get());
    }

    public function test_down_restores_only_its_own_unused_changes(): void
    {
        $before = $this->preparePolicy([70, 20, 0, 10]);
        $migration = $this->migration();
        $migration->up();
        $migration->down();
        $restored = $this->platform()->first();
        $this->assertPercentages([70, 20, 0, 10], $restored);
        $this->assertSame($before->notes, $restored->notes);
        $this->assertStringNotContainsString(self::MARKER, $restored->notes);
        $migration->down();
        $this->assertEquals($restored, $this->platform()->first());

        $correct = $this->preparePolicy([60, 25, 10, 5]);
        $migration->up();
        $migration->down();
        $this->assertEquals($correct, $this->platform()->first());

        $this->preparePolicy([70, 20, 0, 10]);
        $migration->up();
        $this->platform()->update(['student_pct' => 50, 'course_pct' => 35]);
        $custom = $this->platform()->first();
        $migration->down();
        $this->assertEquals($custom, $this->platform()->first());

        $this->preparePolicy([70, 20, 0, 10]);
        $migration->up();
        $used = $this->platform()->first();
        $this->recordUsage($used->id);
        $migration->down();
        $this->assertEquals($used, $this->platform()->first());
    }

    public function test_resolver_uses_corrected_policy_for_all_four_shares(): void
    {
        $before = $this->preparePolicy([70, 20, 0, 10]);
        $this->migration()->up();
        $resolver = app(RevenueSharePolicyResolver::class);
        $policy = $resolver->resolve(null, null, null);
        $split = $resolver->split(100, $policy);

        $this->assertSame($before->id, $policy->id);
        $this->assertSame(['student' => 60, 'course' => 25, 'academy' => 10, 'platform' => 5], Arr::only($split, ['student', 'course', 'academy', 'platform']));
        $this->assertSame($policy->id, $split['policy_id']);
        $this->assertSame(1, $split['policy_version']);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_16_000000_fix_default_revenue_share_policy_academy_split.php');
    }

    private function platform(): Builder
    {
        return DB::table('revenue_share_policies')->where('scope_type', 'platform')->whereNull('scope_id');
    }

    private function preparePolicy(array $percentages, string $notes = 'Original policy notes'): object
    {
        $values = array_combine(['student_pct', 'course_pct', 'academy_pct', 'platform_pct'], $percentages) + [
            'notes' => $notes, 'version' => 1, 'effective_from' => now()->subDay(),
            'effective_to' => null, 'updated_at' => now()->subDay(),
        ];

        if ($this->platform()->exists()) {
            $this->platform()->update($values);
        } else {
            $this->platform()->insert($values + [
                'scope_type' => 'platform', 'scope_id' => null,
                'created_by' => null, 'created_at' => now()->subDay(),
            ]);
        }

        return $this->platform()->first();
    }

    private function assertPercentages(array $expected, object $policy): void
    {
        $actual = array_map(fn ($column) => (float) $policy->{$column}, ['student_pct', 'course_pct', 'academy_pct', 'platform_pct']);
        $this->assertSame(array_map(fn ($value) => (float) $value, $expected), $actual);
    }

    private function recordUsage(int $policyId): void
    {
        $user = User::factory()->create();
        $advert = Advert::factory()->create(['user_id' => $user->id]);
        DB::table('campaign_delivery_events')->insert([
            'advert_id' => $advert->id, 'user_id' => $user->id, 'event_type' => 'impression',
            'metadata' => json_encode(['policy_id' => $policyId]), 'created_at' => now(),
        ]);
    }
}
