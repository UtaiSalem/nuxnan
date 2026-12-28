<?php

namespace Tests\Feature\Play;

use App\Models\Friendship;
use App\Models\User;
use App\Services\Social\FriendRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class FriendRequestServiceTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        return [User::factory()->create(), User::factory()->create()];
    }

    private function friendship(User $sender, User $recipient, string $status): Friendship
    {
        return Friendship::create([
            'sender_type' => $sender->getMorphClass(),
            'sender_id' => $sender->id,
            'recipient_type' => $recipient->getMorphClass(),
            'recipient_id' => $recipient->id,
            'status' => $status,
        ]);
    }

    public function test_duplicate_and_opposite_pending_requests_are_refused_and_sent_event_fires_once(): void
    {
        [$a, $b] = $this->pair();
        Event::fake(['acq.friendships.sent']);

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertOk();
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")
            ->assertStatus(409)->assertJsonPath('code', 'FRIEND_REQUEST_NOT_ALLOWED');
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}")->assertStatus(409);

        $this->assertDatabaseCount('friendships', 1);
        Event::assertDispatchedTimes('acq.friendships.sent', 1);
        Event::assertDispatched('acq.friendships.sent', fn ($event, $payload) => $payload[0]->is($a) && $payload[1]->is($b));
    }

    public function test_denied_request_reuses_id_and_resets_metadata_for_same_sender(): void
    {
        [$a, $b] = $this->pair();
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertOk();
        $row = Friendship::sole();
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}/deny")->assertOk();
        $row->forceFill(['action_user_id' => $b->id, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()])->save();
        $this->freezeTime();

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', [
            'id' => $row->id, 'sender_id' => $a->id, 'recipient_id' => $b->id,
            'status' => 'pending', 'action_user_id' => null,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ]);
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertStatus(409);
    }

    public function test_other_side_can_reuse_denied_request_with_swapped_direction(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'denied');

        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', [
            'id' => $row->id, 'sender_id' => $b->id, 'recipient_id' => $a->id, 'status' => 'pending',
        ]);
    }

    public function test_accept_cannot_revive_denied_or_blocked_rows(): void
    {
        Event::fake(['acq.friendships.accepted']);
        foreach (['denied', 'blocked'] as $status) {
            [$a, $b] = $this->pair();
            $row = $this->friendship($a, $b, $status);

            $this->actingAs($b, 'api')->patchJson("/api/friends/{$a->id}/accept")
                ->assertStatus(409)->assertExactJson([
                    'success' => false,
                    'code' => 'FRIEND_REQUEST_NOT_FOUND',
                    'message' => 'ไม่พบคำขอเป็นเพื่อนที่รอตอบรับ',
                ]);
            $this->assertSame($status, $row->fresh()->status);
        }
        Event::assertNotDispatched('acq.friendships.accepted');
    }

    public function test_accept_is_idempotent_and_deny_cannot_undo_accepted(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'pending');
        Event::fake(['acq.friendships.accepted', 'acq.friendships.denied']);

        $this->actingAs($b, 'api')->patchJson("/api/friends/{$a->id}/accept")->assertOk();
        $this->actingAs($b, 'api')->patchJson("/api/friends/{$a->id}/accept")->assertOk();
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}/deny")
            ->assertStatus(409)->assertJsonPath('code', 'FRIEND_REQUEST_NOT_FOUND');

        $this->assertSame('accepted', $row->fresh()->status);
        Event::assertDispatchedTimes('acq.friendships.accepted', 1);
        Event::assertNotDispatched('acq.friendships.denied');
    }

    public function test_deny_is_idempotent_but_cannot_change_blocked_or_outgoing_requests(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'pending');
        Event::fake(['acq.friendships.denied']);

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}/deny")->assertStatus(409);
        $this->actingAs($a, 'api')->patchJson("/api/friends/{$b->id}/accept")->assertStatus(409);
        $this->assertSame('pending', $row->fresh()->status);
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}/deny")->assertOk();
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}/deny")->assertOk();
        $this->assertSame('denied', $row->fresh()->status);
        Event::assertDispatchedTimes('acq.friendships.denied', 1);

        [$c, $d] = $this->pair();
        $blocked = $this->friendship($c, $d, 'blocked');
        $this->actingAs($d, 'api')->postJson("/api/friends/{$c->id}/deny")->assertStatus(409);
        $this->assertSame('blocked', $blocked->fresh()->status);
        Event::assertDispatchedTimes('acq.friendships.denied', 1);
    }

    public function test_blocked_user_cannot_send_or_remove_the_block(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'blocked');
        Event::fake(['acq.friendships.sent', 'acq.friendships.cancelled']);

        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}")->assertStatus(409);
        $this->actingAs($b, 'api')->deleteJson("/api/friends/{$a->id}")->assertOk();
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}/unfriend")->assertOk();

        $this->assertSame('blocked', $row->fresh()->status);
        $this->assertSame(0, app(FriendRequestService::class)->remove($b, $a));
        Event::assertNotDispatched('acq.friendships.sent');
        Event::assertNotDispatched('acq.friendships.cancelled');
    }

    public function test_blocker_can_send_again_and_dispatches_unblocked_once(): void
    {
        [$a, $b] = $this->pair();
        $this->friendship($a, $b, 'blocked');
        Event::fake(['acq.friendships.unblocked', 'acq.friendships.sent']);

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertOk();
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertStatus(409);

        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', ['sender_id' => $a->id, 'recipient_id' => $b->id, 'status' => 'pending']);
        Event::assertDispatchedTimes('acq.friendships.unblocked', 1);
        Event::assertDispatchedTimes('acq.friendships.sent', 1);
    }

    public function test_remove_routes_are_idempotent_and_emit_cancelled_only_on_deletion(): void
    {
        Event::fake(['acq.friendships.cancelled']);
        foreach (['delete', 'unfriend'] as $route) {
            [$a, $b] = $this->pair();
            $row = $this->friendship($a, $b, 'accepted');
            for ($i = 0; $i < 2; $i++) {
                $this->actingAs($a, 'api');
                if ($route === 'delete') {
                    $this->deleteJson("/api/friends/{$b->id}")->assertOk();
                } else {
                    $this->postJson("/api/friends/{$b->id}/unfriend")->assertOk();
                }
            }
            $this->assertModelMissing($row);
        }
        Event::assertDispatchedTimes('acq.friendships.cancelled', 2);
    }

    public function test_befriend_uses_service_rules_and_reuses_denied_id(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'denied');

        $this->assertSame($row->id, $b->befriend($a)->id);
        $this->assertFalse($a->befriend($b));
        $this->assertFalse($b->befriend($a));
        $this->assertFalse($a->befriend($a));
        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', [
            'id' => $row->id, 'sender_id' => $b->id, 'recipient_id' => $a->id, 'status' => 'pending',
        ]);
    }

    public function test_unknown_status_refuses_send_without_changes(): void
    {
        [$a, $b] = $this->pair();
        $row = $this->friendship($a, $b, 'unknown');

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertStatus(409);

        $this->assertSame('unknown', $row->fresh()->status);
        $this->assertDatabaseCount('friendships', 1);
    }

    public function test_pair_operations_ignore_rows_with_different_morph_types(): void
    {
        [$a, $b] = $this->pair();
        $foreign = $this->friendship($b, $a, 'pending');
        $foreign->forceFill(['sender_type' => 'another-model'])->save();

        $this->actingAs($a, 'api')->patchJson("/api/friends/{$b->id}/accept")->assertStatus(409);
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}/deny")->assertStatus(409);
        $this->actingAs($a, 'api')->deleteJson("/api/friends/{$b->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 1);
        $this->assertSame('pending', $foreign->fresh()->status);
    }

    public function test_missing_request_cannot_be_accepted_or_denied(): void
    {
        [$a, $b] = $this->pair();
        $this->actingAs($a, 'api')->patchJson("/api/friends/{$b->id}/accept")->assertStatus(409);
        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}/deny")->assertStatus(409);
        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_pair_operations_leave_other_friendships_untouched(): void
    {
        [$a, $b] = $this->pair();
        [$c, $d] = $this->pair();
        $unrelated = $this->friendship($c, $d, 'accepted');
        $sharedUser = $this->friendship($c, $a, 'pending');

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertOk();
        $this->actingAs($b, 'api')->patchJson("/api/friends/{$a->id}/accept")->assertOk();
        $this->actingAs($a, 'api')->deleteJson("/api/friends/{$b->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 2);
        $this->assertSame('accepted', $unrelated->fresh()->status);
        $this->assertSame('pending', $sharedUser->fresh()->status);
    }
}
