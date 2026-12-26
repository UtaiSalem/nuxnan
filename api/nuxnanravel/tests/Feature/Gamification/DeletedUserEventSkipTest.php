<?php

namespace Tests\Feature\Gamification;

use App\Models\PointRule;
use App\Models\User;
use App\Models\UserUsageEvent;
use App\Services\GamificationRuleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeletedUserEventSkipTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_of_soft_deleted_user_is_skipped_and_marked_processed(): void
    {
        $user = User::factory()->create();

        PointRule::create([
            'rule_key' => 'deleted_user_guard_test',
            'rule_name' => 'Deleted user guard test',
            'action_type' => 'earn',
            'source_type' => 'deleted_user_guard_test',
            'base_amount' => 10,
            'multiplier' => 1,
            'xp_amount' => 10,
            'is_active' => true,
        ]);

        $event = UserUsageEvent::create([
            'user_id' => $user->id,
            'event_type' => 'deleted_user_guard_test',
            'occurred_at' => now(),
            'processed_at' => null,
            'context' => [],
        ]);

        $user->delete();

        app(GamificationRuleEngine::class)->evaluate($event->fresh());

        $this->assertNotNull($event->fresh()->processed_at);
        $this->assertDatabaseMissing('points_transactions', [
            'user_id' => $user->id,
        ]);
    }

    public function test_event_of_active_user_still_processes(): void
    {
        $user = User::factory()->create();

        PointRule::create([
            'rule_key' => 'deleted_user_guard_test',
            'rule_name' => 'Deleted user guard test',
            'action_type' => 'earn',
            'source_type' => 'deleted_user_guard_test',
            'base_amount' => 10,
            'multiplier' => 1,
            'xp_amount' => 10,
            'is_active' => true,
        ]);

        $event = UserUsageEvent::create([
            'user_id' => $user->id,
            'event_type' => 'deleted_user_guard_test',
            'occurred_at' => now(),
            'processed_at' => null,
            'context' => [],
        ]);

        app(GamificationRuleEngine::class)->evaluate($event->fresh());

        $this->assertNotNull($event->fresh()->processed_at);
        $this->assertDatabaseHas('points_transactions', [
            'user_id' => $user->id,
            'source_type' => 'deleted_user_guard_test',
        ]);
    }
}
