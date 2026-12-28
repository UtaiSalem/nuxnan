<?php

namespace Tests\Feature\Play;

use App\Models\Friendship;
use App\Models\User;
use App\Services\Social\FriendRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FriendRequestLegacyRowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                CREATE TEMPORARY TABLE `friendships` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `sender_type` VARCHAR(255) NOT NULL,
                    `sender_id` BIGINT UNSIGNED NOT NULL,
                    `recipient_type` VARCHAR(255) NOT NULL,
                    `recipient_id` BIGINT UNSIGNED NOT NULL,
                    `status` VARCHAR(255) NOT NULL DEFAULT 'pending',
                    `action_user_id` BIGINT NULL,
                    `created_at` TIMESTAMP NULL,
                    `updated_at` TIMESTAMP NULL
                )
            SQL);
        } else {
            DB::statement(<<<'SQL'
                CREATE TEMPORARY TABLE "friendships" (
                    "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    "sender_type" VARCHAR NOT NULL,
                    "sender_id" INTEGER NOT NULL,
                    "recipient_type" VARCHAR NOT NULL,
                    "recipient_id" INTEGER NOT NULL,
                    "status" VARCHAR NOT NULL DEFAULT 'pending',
                    "action_user_id" INTEGER NULL,
                    "created_at" DATETIME NULL,
                    "updated_at" DATETIME NULL
                )
            SQL);
        }
    }

    protected function tearDown(): void
    {
        try {
            $driver = DB::getDriverName();

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('DROP TEMPORARY TABLE IF EXISTS `friendships`');
            } else {
                DB::statement('DROP TABLE IF EXISTS temp.friendships');
            }
        } finally {
            parent::tearDown();
        }
    }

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

    public function test_legacy_denied_rows_collapse_to_highest_id(): void
    {
        [$a, $b] = $this->pair();
        $this->friendship($a, $b, 'denied');
        $this->friendship($b, $a, 'denied');
        $last = $this->friendship($a, $b, 'denied');

        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}")->assertOk();

        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', [
            'id' => $last->id, 'sender_id' => $b->id, 'recipient_id' => $a->id, 'status' => 'pending',
        ]);
    }

    public function test_remove_deletes_all_legacy_rows_except_other_users_block(): void
    {
        [$a, $b] = $this->pair();
        $this->friendship($a, $b, 'denied');
        $this->friendship($b, $a, 'pending');
        $this->friendship($a, $b, 'accepted');
        $this->friendship($a, $b, 'blocked');
        $protected = $this->friendship($b, $a, 'blocked');

        $this->assertSame(4, app(FriendRequestService::class)->remove($a, $b));
        $this->assertDatabaseCount('friendships', 1);
        $this->assertSame('blocked', $protected->fresh()->status);
    }

    public function test_legacy_denied_and_pending_rows_refuse_send_and_accept_only_pending(): void
    {
        [$a, $b] = $this->pair();
        $denied = $this->friendship($a, $b, 'denied');
        $pending = $this->friendship($a, $b, 'pending');

        $this->actingAs($a, 'api')->postJson("/api/friends/{$b->id}")->assertStatus(409);
        $this->actingAs($b, 'api')->postJson("/api/friends/{$a->id}")->assertStatus(409);
        $this->assertSame('denied', $denied->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);

        $this->actingAs($b, 'api')->patchJson("/api/friends/{$a->id}/accept")->assertOk();

        $this->assertDatabaseCount('friendships', 2);
        $this->assertSame('accepted', $pending->fresh()->status);
        $this->assertSame('denied', $denied->fresh()->status);
        $this->assertTrue($a->isFriendWith($b));
        $this->assertTrue($b->isFriendWith($a));
    }
}
