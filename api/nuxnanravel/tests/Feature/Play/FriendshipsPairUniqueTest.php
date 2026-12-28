<?php

namespace Tests\Feature\Play;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FriendshipsPairUniqueTest extends TestCase
{
    use RefreshDatabase;

    private function insertPair(int $senderId, int $recipientId, string $status = 'accepted'): void
    {
        DB::table('friendships')->insert([
            'sender_type' => User::class,
            'sender_id' => $senderId,
            'recipient_type' => User::class,
            'recipient_id' => $recipientId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_pair_unique_index_rejects_same_and_reverse_duplicates_but_allows_other_pairs(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();

        $this->insertPair($a->id, $b->id, 'accepted');

        // ทิศทางเดิมซ้ำต้องถูกปฏิเสธ
        $sameDirectionRejected = false;
        try {
            $this->insertPair($a->id, $b->id, 'pending');
        } catch (UniqueConstraintViolationException) {
            $sameDirectionRejected = true;
        }
        $this->assertTrue($sameDirectionRejected, 'ฐานข้อมูลต้องปฏิเสธแถว friendships ซ้ำทิศทางเดิม');

        // ทิศทางตรงข้ามของคู่เดิมต้องถูกปฏิเสธเช่นกัน
        $reverseDirectionRejected = false;
        try {
            $this->insertPair($b->id, $a->id, 'accepted');
        } catch (UniqueConstraintViolationException) {
            $reverseDirectionRejected = true;
        }
        $this->assertTrue($reverseDirectionRejected, 'ฐานข้อมูลต้องปฏิเสธแถว friendships ซ้ำในทิศทางตรงข้าม');

        // คู่อื่นต้องยังแทรกได้ตามปกติ
        $this->insertPair($a->id, $c->id, 'pending');

        $this->assertDatabaseCount('friendships', 2);
    }
}
