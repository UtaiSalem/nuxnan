<?php

namespace Tests\Feature\Play;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class FriendshipsDedupeMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $driver = DB::getDriverName();

        // สร้าง TEMPORARY table ชื่อ friendships ทับตารางจริงโดยไม่มี unique index
        // เพื่อจำลองข้อมูลซ้ำก่อน migration 000002 โดยไม่ทำ implicit commit บน MySQL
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

    private function migration(): object
    {
        return require database_path('migrations/2026_12_29_000001_remove_duplicate_friendships.php');
    }

    private function runUp(): string
    {
        ob_start();
        try {
            $this->migration()->up();

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    private function runDown(): string
    {
        ob_start();
        try {
            $this->migration()->down();

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    private function insertFriendship(
        int $id,
        int $senderId,
        int $recipientId,
        string $status,
        ?int $actionUserId = null,
        string $createdAt = '2026-01-01 10:00:00',
        ?string $updatedAt = null,
        string $senderType = User::class,
        string $recipientType = User::class
    ): void {
        DB::table('friendships')->insert([
            'id' => $id,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'status' => $status,
            'action_user_id' => $actionUserId,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt ?? $createdAt,
        ]);
    }

    public function test_deduplicates_pairs_with_accepted_first_then_highest_id_and_leaves_singles_untouched(): void
    {
        // คู่ 1-2: pending x3 (ผสมทิศทาง) -> เก็บ id สูงสุด (13)
        $this->insertFriendship(11, 1, 2, 'pending', null, '2026-01-01 08:00:00');
        $this->insertFriendship(12, 2, 1, 'pending', null, '2026-01-02 08:00:00');
        $this->insertFriendship(13, 1, 2, 'pending', null, '2026-01-03 08:00:00');

        // คู่ 3-4: accepted x2 (สองทิศทาง) -> เก็บ id สูงสุด (22)
        $this->insertFriendship(21, 3, 4, 'accepted', 4, '2026-01-01 09:00:00');
        $this->insertFriendship(22, 4, 3, 'accepted', 3, '2026-01-02 09:00:00');

        // คู่ 5-6: denied x2 -> เก็บ id สูงสุด (32)
        $this->insertFriendship(31, 5, 6, 'denied', 6, '2026-01-01 10:00:00');
        $this->insertFriendship(32, 6, 5, 'denied', 5, '2026-01-02 10:00:00');

        // คู่ 7-8: denied + pending -> เก็บ id สูงสุด (42)
        $this->insertFriendship(41, 7, 8, 'denied', 8, '2026-01-01 11:00:00');
        $this->insertFriendship(42, 8, 7, 'pending', null, '2026-01-02 11:00:00');

        // คู่ 9-10: pending + denied -> เก็บ id สูงสุด (52)
        $this->insertFriendship(51, 9, 10, 'pending', null, '2026-01-01 11:30:00');
        $this->insertFriendship(52, 10, 9, 'denied', 9, '2026-01-02 11:30:00');

        // คู่ 11-12: denied + accepted (คนละทิศทาง, denied id สูงกว่า) -> accepted ชนะ (61)
        $this->insertFriendship(61, 11, 12, 'accepted', 12, '2026-01-01 12:00:00');
        $this->insertFriendship(62, 12, 11, 'denied', 11, '2026-01-05 12:00:00');

        // คู่ 13-14: accepted เก่ากว่า pending ที่มาทีหลัง -> accepted ชนะ (71)
        $this->insertFriendship(71, 13, 14, 'accepted', 14, '2026-01-01 13:00:00');
        $this->insertFriendship(72, 14, 13, 'pending', null, '2026-02-01 13:00:00');

        // คู่ไม่ซ้ำต้องไม่ถูกแตะ (รวมถึงแถวเดี่ยวสถานะ blocked)
        $this->insertFriendship(81, 15, 16, 'accepted', 16, '2026-01-01 14:00:00');
        $this->insertFriendship(82, 17, 18, 'pending', null, '2026-01-01 14:10:00');
        $this->insertFriendship(83, 19, 20, 'blocked', 19, '2026-01-01 14:20:00');

        $output = $this->runUp();

        $this->assertStringContainsString('8', $output);

        $remainingIds = DB::table('friendships')->orderBy('id')->pluck('id')->all();
        $this->assertSame([13, 22, 32, 42, 52, 61, 71, 81, 82, 83], $remainingIds);

        // ตรวจตารางสำรองว่าเก็บทุกแถวที่ถูกลบพร้อม kept_id ตรงตัว
        $repairs = DB::table('friendship_duplicate_repairs')
            ->orderBy('friendship_id')
            ->pluck('kept_id', 'friendship_id')
            ->all();

        $this->assertSame([
            11 => 13,
            12 => 13,
            21 => 22,
            31 => 32,
            41 => 42,
            51 => 52,
            62 => 61,
            72 => 71,
        ], $repairs);
    }

    public function test_blocked_duplicate_throws_before_any_write(): void
    {
        // ใส่คู่ซ้ำปกติไว้ด้วยเพื่อพิสูจน์ว่าต้องไม่มีการลบหรือสำรองใด ๆ ก่อนโยน
        $this->insertFriendship(101, 1, 2, 'pending', null, '2026-01-01 08:00:00');
        $this->insertFriendship(102, 2, 1, 'pending', null, '2026-01-02 08:00:00');

        $this->insertFriendship(103, 3, 4, 'accepted', 4, '2026-01-01 09:00:00');
        $this->insertFriendship(104, 4, 3, 'blocked', 4, '2026-01-02 09:00:00');

        try {
            $this->runUp();
            $this->fail('ต้องโยน RuntimeException เมื่อพบคู่ซ้ำที่มีสถานะ blocked');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('blocked', $e->getMessage());
            $this->assertStringContainsString('3, 4', $e->getMessage());
        }

        $this->assertSame([101, 102, 103, 104], DB::table('friendships')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('friendship_duplicate_repairs', 0);
    }

    public function test_loser_referenced_in_friendship_groups_throws_before_any_write(): void
    {
        $this->insertFriendship(201, 1, 2, 'pending', null, '2026-01-01 08:00:00');
        $this->insertFriendship(202, 2, 1, 'pending', null, '2026-01-02 08:00:00');

        $this->insertFriendship(203, 5, 6, 'accepted', 6, '2026-01-01 09:00:00');
        $this->insertFriendship(204, 6, 5, 'accepted', 5, '2026-01-02 09:00:00');

        // แถวที่กำลังจะถูกลบ (id=203) ถูกอ้างอิงใน friendship_groups
        DB::table('friendship_groups')->insert([
            'friendship_id' => 203,
            'friend_type' => User::class,
            'friend_id' => 6,
            'group_id' => 1,
        ]);

        try {
            $this->runUp();
            $this->fail('ต้องโยน RuntimeException เมื่อแถวที่จะถูกลบถูกอ้างอิงใน friendship_groups');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('203', $e->getMessage());
            $this->assertStringContainsString('5, 6', $e->getMessage());
        }

        $this->assertSame([201, 202, 203, 204], DB::table('friendships')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('friendship_duplicate_repairs', 0);
    }

    public function test_down_restores_every_column_exactly(): void
    {
        $this->insertFriendship(301, 10, 20, 'accepted', 20, '2026-01-01 08:15:30', '2026-01-02 09:25:40');
        $this->insertFriendship(302, 20, 10, 'pending', null, '2026-01-03 10:35:50', '2026-01-04 11:45:00');
        $this->insertFriendship(303, 30, 40, 'denied', 40, '2026-01-05 12:00:00', '2026-01-06 13:00:00');
        $this->insertFriendship(304, 40, 30, 'denied', 30, '2026-01-07 14:00:00', '2026-01-08 15:00:00');
        $this->insertFriendship(305, 50, 60, 'accepted', 60, '2026-01-09 16:00:00', '2026-01-09 16:30:00');

        $before = DB::table('friendships')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $this->runUp();
        $this->assertSame([301, 304, 305], DB::table('friendships')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('friendship_duplicate_repairs', 2);

        $this->runDown();

        $after = DB::table('friendships')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $this->assertSame($before, $after);
        $this->assertDatabaseCount('friendship_duplicate_repairs', 0);
    }

    public function test_running_up_twice_is_a_no_op(): void
    {
        $this->insertFriendship(401, 1, 2, 'pending', null, '2026-01-01 08:00:00');
        $this->insertFriendship(402, 2, 1, 'accepted', 1, '2026-01-02 09:00:00');
        $this->insertFriendship(403, 3, 4, 'accepted', 4, '2026-01-03 10:00:00');

        $firstOutput = $this->runUp();
        $this->assertNotSame('', $firstOutput);

        $rowsAfterFirst = DB::table('friendships')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
        $repairsAfterFirst = DB::table('friendship_duplicate_repairs')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $secondOutput = $this->runUp();
        $this->assertSame('', $secondOutput);

        $rowsAfterSecond = DB::table('friendships')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
        $repairsAfterSecond = DB::table('friendship_duplicate_repairs')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $this->assertSame($rowsAfterFirst, $rowsAfterSecond);
        $this->assertSame($repairsAfterFirst, $repairsAfterSecond);
    }
}
