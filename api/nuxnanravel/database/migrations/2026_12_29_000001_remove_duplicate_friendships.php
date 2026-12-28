<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ลบแถว friendships ที่ซ้ำกันในคู่เดียวกัน (ไม่สนทิศทาง) ก่อนเพิ่ม unique index
 *
 * ห้ามมี DDL ในไฟล์นี้ และห้ามอ้างตาราง friendships ซ้ำสองครั้งใน SQL เดียว
 * (เทสต์จำลองตารางนี้ด้วย TEMPORARY table ซึ่ง MySQL ไม่ยอมให้เปิดซ้ำในคิวรีเดียว)
 *
 * กติกาคัดแถวที่เก็บไว้: สถานะ accepted ชนะก่อน ถัดมาคือ id สูงสุด
 * แถวที่ถูกลบทั้งหมดจะถูกสำรองลง friendship_duplicate_repairs เพื่อให้ down() กู้คืนได้ครบทุกคอลัมน์
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ALLOWED_DUPLICATE_STATUSES = ['accepted', 'pending', 'denied'];

    public function up(): void
    {
        $deletedCount = 0;

        DB::transaction(function () use (&$deletedCount): void {
            $rows = DB::table('friendships')
                ->select([
                    'id',
                    'sender_type',
                    'sender_id',
                    'recipient_type',
                    'recipient_id',
                    'status',
                    'action_user_id',
                    'created_at',
                    'updated_at',
                ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $pairs = [];

            foreach ($rows as $row) {
                $endpoints = [
                    [(string) $row->sender_type, (int) $row->sender_id],
                    [(string) $row->recipient_type, (int) $row->recipient_id],
                ];
                usort($endpoints, static fn (array $a, array $b): int => $a <=> $b);

                $pairKey = json_encode($endpoints, JSON_THROW_ON_ERROR);
                $pairs[$pairKey]['endpoints'] ??= $endpoints;
                $pairs[$pairKey]['rows'][] = $row;
            }

            $losers = [];
            $losersById = [];

            // ตรวจทุกคู่ซ้ำให้ผ่านก่อนเริ่มเขียนหรือลบข้อมูลใด ๆ
            foreach ($pairs as $pair) {
                $group = $pair['rows'];

                if (count($group) < 2) {
                    continue;
                }

                $pairLabel = $pair['endpoints'][0][1].', '.$pair['endpoints'][1][1];

                foreach ($group as $row) {
                    if (! in_array($row->status, self::ALLOWED_DUPLICATE_STATUSES, true)) {
                        $status = (string) $row->status;

                        throw new RuntimeException(
                            "หยุดก่อน: พบแถว friendships ซ้ำที่มีสถานะไม่อยู่ในรายการที่รองรับ ({$status}) "
                            ."สำหรับคู่ ({$pairLabel}) กรุณาตรวจสอบด้วยมือก่อนรัน migration"
                        );
                    }
                }

                usort($group, static function (object $a, object $b): int {
                    $aAccepted = $a->status === 'accepted' ? 1 : 0;
                    $bAccepted = $b->status === 'accepted' ? 1 : 0;

                    if ($aAccepted !== $bAccepted) {
                        return $bAccepted <=> $aAccepted;
                    }

                    return (int) $b->id <=> (int) $a->id;
                });

                $winner = $group[0];

                foreach (array_slice($group, 1) as $loser) {
                    $entry = [
                        'row' => $loser,
                        'kept_id' => (int) $winner->id,
                        'pair_label' => $pairLabel,
                    ];
                    $losers[] = $entry;
                    $losersById[(int) $loser->id] = $entry;
                }
            }

            if ($losers === []) {
                return;
            }

            $loserIds = array_keys($losersById);

            foreach (array_chunk($loserIds, 500) as $idChunk) {
                $referenced = DB::table('friendship_groups')
                    ->select(['friendship_id'])
                    ->whereIn('friendship_id', $idChunk)
                    ->first();

                if ($referenced !== null) {
                    $pairLabel = $losersById[(int) $referenced->friendship_id]['pair_label'];

                    throw new RuntimeException(
                        "หยุดก่อน: แถว friendships ซ้ำที่จะถูกลบ (id={$referenced->friendship_id}) "
                        ."สำหรับคู่ ({$pairLabel}) ยังถูกอ้างอิงใน friendship_groups "
                        .'กรุณาตรวจสอบด้วยมือก่อนรัน migration'
                    );
                }
            }

            $repairedAt = now();
            $repairRows = [];

            foreach ($losers as $entry) {
                $row = $entry['row'];
                $repairRows[] = [
                    'friendship_id' => (int) $row->id,
                    'kept_id' => $entry['kept_id'],
                    'sender_type' => $row->sender_type,
                    'sender_id' => $row->sender_id,
                    'recipient_type' => $row->recipient_type,
                    'recipient_id' => $row->recipient_id,
                    'status' => $row->status,
                    'action_user_id' => $row->action_user_id,
                    'friendship_created_at' => $row->created_at,
                    'friendship_updated_at' => $row->updated_at,
                    'repaired_at' => $repairedAt,
                ];
            }

            foreach (array_chunk($repairRows, 500) as $chunk) {
                DB::table('friendship_duplicate_repairs')->insert($chunk);
            }

            foreach (array_chunk($loserIds, 500) as $idChunk) {
                $deletedCount += DB::table('friendships')->whereIn('id', $idChunk)->delete();
            }
        });

        if ($deletedCount > 0) {
            echo "  friendships: ลบแถวซ้ำ {$deletedCount} แถว".PHP_EOL;
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('friendship_duplicate_repairs')) {
            return;
        }

        DB::transaction(function (): void {
            $repairs = DB::table('friendship_duplicate_repairs')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($repairs->isEmpty()) {
                return;
            }

            $restoreRows = [];
            $repairIds = [];

            foreach ($repairs as $repair) {
                $repairIds[] = $repair->id;
                $restoreRows[] = [
                    'id' => $repair->friendship_id,
                    'sender_type' => $repair->sender_type,
                    'sender_id' => $repair->sender_id,
                    'recipient_type' => $repair->recipient_type,
                    'recipient_id' => $repair->recipient_id,
                    'status' => $repair->status,
                    'action_user_id' => $repair->action_user_id,
                    'created_at' => $repair->friendship_created_at,
                    'updated_at' => $repair->friendship_updated_at,
                ];
            }

            foreach (array_chunk($restoreRows, 500) as $chunk) {
                DB::table('friendships')->insert($chunk);
            }

            // ล้างบันทึกทิ้งโดยไม่ drop ตาราง — ตารางเป็นหน้าที่ของ migration 000000
            foreach (array_chunk($repairIds, 500) as $idChunk) {
                DB::table('friendship_duplicate_repairs')->whereIn('id', $idChunk)->delete();
            }
        });
    }
};
