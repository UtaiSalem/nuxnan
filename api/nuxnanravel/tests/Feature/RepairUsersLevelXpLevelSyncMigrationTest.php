<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * เทสต์ของ migration `2026_12_28_000000_repair_users_level_out_of_sync_with_xp_level`
 *
 * โจทย์: `users.level` เคยถูกสูตรเก่า (คิดจาก pp) เขียนคนเดียวจนหลุดจาก `xp_level`
 * ไปไกล — เลเวล 61 ทั้งที่นิยามมีถึง 50 และ `current_xp` ติดลบ
 */
class RepairUsersLevelXpLevelSyncMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path(
            'migrations/2026_12_28_000000_repair_users_level_out_of_sync_with_xp_level.php'
        );
    }

    /**
     * นิยามเลเวลชุดย่อที่ใช้ตัวเลขจริงจาก DB dev (เลเวล 1 ต้องการ 100 XP)
     * ⇒ ผู้ใช้ที่ xp = 0 จะไม่เข้าเงื่อนไขนิยามใดเลย ซึ่งเป็นเคสของแถวที่เพี้ยนทั้งหมด
     */
    private function seedLevelDefinitions(): void
    {
        $now = now();
        $rows = [];

        foreach ([1 => 100, 2 => 282, 3 => 519, 4 => 800, 5 => 1118] as $level => $required) {
            $rows[] = [
                'level' => $level,
                'name' => "Level {$level}",
                'name_th' => "เลเวล {$level}",
                'xp_required' => $required,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('level_definitions')->insert($rows);
    }

    /**
     * @param  array<string, int>  $xpBlock
     */
    private function makeUser(string $key, array $xpBlock): int
    {
        return DB::table('users')->insertGetId(array_merge([
            'name' => "level repair {$key}",
            'email' => "level-repair-{$key}@x.test",
            'password' => 'x',
            'username' => "level-repair-{$key}",
            'reference_code' => "R-{$key}",
            'personal_code' => "P-{$key}",
            'created_at' => now(),
            'updated_at' => now(),
        ], $xpBlock));
    }

    /**
     * @return array<string, int>
     */
    private function xpBlock(int $id): array
    {
        $row = DB::table('users')
            ->where('id', $id)
            ->first(['level', 'xp_level', 'current_xp', 'xp_for_next_level']);

        return [
            'level' => (int) $row->level,
            'xp_level' => (int) $row->xp_level,
            'current_xp' => (int) $row->current_xp,
            'xp_for_next_level' => (int) $row->xp_for_next_level,
        ];
    }

    public function test_it_repairs_a_level_that_drifted_above_the_highest_definition(): void
    {
        $this->seedLevelDefinitions();

        // เคสจริงของ user 256 บน dev: ไม่มี XP สักแต้มแต่ level = 61
        $id = $this->makeUser('ghost-61', [
            'xp' => 0,
            'level' => 61,
            'xp_level' => 1,
            'current_xp' => -1090239,
            'xp_for_next_level' => 48819,
        ]);

        $this->migration()->up();

        $this->assertSame([
            'level' => 1,
            'xp_level' => 1,
            'current_xp' => 0,
            'xp_for_next_level' => 282,
        ], $this->xpBlock($id));
    }

    public function test_it_repairs_a_level_that_drifted_below_the_lowest_definition(): void
    {
        $this->seedLevelDefinitions();

        // เคสจริงของ user 127: level = 0 ซึ่งต่ำกว่าเลเวลต่ำสุดที่มีจริง (1)
        $id = $this->makeUser('zero', [
            'xp' => 0,
            'level' => 0,
            'xp_level' => 1,
            'current_xp' => 42,
            'xp_for_next_level' => 100,
        ]);

        $this->migration()->up();

        $this->assertSame([
            'level' => 1,
            'xp_level' => 1,
            'current_xp' => 0,
            'xp_for_next_level' => 282,
        ], $this->xpBlock($id));
    }

    public function test_it_recalculates_from_xp_not_from_a_blind_copy_of_xp_level(): void
    {
        $this->seedLevelDefinitions();

        // xp = 600 ⇒ เลเวลที่ถูกคือ 3 (xp_required 519) ไม่ใช่ 2 ที่ `xp_level` จำไว้
        $id = $this->makeUser('from-xp', [
            'xp' => 600,
            'level' => 9,
            'xp_level' => 2,
            'current_xp' => -5320,
            'xp_for_next_level' => 3162,
        ]);

        $this->migration()->up();

        $this->assertSame([
            'level' => 3,
            'xp_level' => 3,
            'current_xp' => 81,              // 600 - 519
            'xp_for_next_level' => 281,      // 800 - 519
        ], $this->xpBlock($id));
    }

    public function test_it_leaves_rows_that_are_already_in_sync_untouched(): void
    {
        $this->seedLevelDefinitions();

        // ตรงกันอยู่แล้ว — ถึง `current_xp` จะไม่ตรงกับสูตร ก็ไม่ใช่งานของ migration นี้
        $sane = $this->makeUser('sane', [
            'xp' => 300,
            'level' => 2,
            'xp_level' => 2,
            'current_xp' => 18,
            'xp_for_next_level' => 237,
        ]);

        $fresh = $this->makeUser('fresh', [
            'xp' => 0,
            'level' => 1,
            'xp_level' => 1,
            'current_xp' => 0,
            'xp_for_next_level' => 100,
        ]);

        $this->migration()->up();

        $this->assertSame([
            'level' => 2,
            'xp_level' => 2,
            'current_xp' => 18,
            'xp_for_next_level' => 237,
        ], $this->xpBlock($sane));

        $this->assertSame([
            'level' => 1,
            'xp_level' => 1,
            'current_xp' => 0,
            'xp_for_next_level' => 100,
        ], $this->xpBlock($fresh));

        $this->assertDatabaseCount('user_stats_recalculation_logs', 0);
    }

    public function test_rows_past_the_first_chunk_page_are_not_skipped(): void
    {
        $this->seedLevelDefinitions();

        $now = now();
        $rows = [];

        for ($i = 1; $i <= 505; $i++) {
            $rows[] = [
                'name' => "level chunk {$i}",
                'email' => "level-chunk-{$i}@x.test",
                'password' => 'x',
                'username' => "level-chunk-{$i}",
                'reference_code' => "RC{$i}",
                'personal_code' => "PC{$i}",
                'xp' => 0,
                'level' => 7,
                'xp_level' => 1,
                'current_xp' => -2000,
                'xp_for_next_level' => 2345,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('users')->insert($rows);

        $this->migration()->up();

        // chunkById ต้องไม่ข้ามแถว ถึงแม้เงื่อนไข where จะหลุดหายไปหลัง update
        $this->assertSame(0, DB::table('users')->whereColumn('level', '<>', 'xp_level')->count());
        $this->assertSame(505, DB::table('users')->where('xp_for_next_level', 282)->count());
    }

    public function test_down_restores_every_original_value_and_clears_its_own_log(): void
    {
        $this->seedLevelDefinitions();

        $broken = [
            'xp' => 0,
            'level' => 31,
            'xp_level' => 1,
            'current_xp' => -187556,
            'xp_for_next_level' => 18102,
        ];

        $id = $this->makeUser('rollback', $broken);

        $migration = $this->migration();
        $migration->up();

        $this->assertSame(1, $this->xpBlock($id)['level']);

        $migration->down();

        $this->assertSame([
            'level' => 31,
            'xp_level' => 1,
            'current_xp' => -187556,
            'xp_for_next_level' => 18102,
        ], $this->xpBlock($id));

        $this->assertDatabaseCount('user_stats_recalculation_logs', 0);
    }

    public function test_it_does_nothing_when_level_definitions_are_not_seeded(): void
    {
        // ไม่ seed นิยาม — การคำนวณจะยัด level = 1 ให้ทุกคน ซึ่งแย่กว่าไม่ทำอะไร
        $id = $this->makeUser('no-definitions', [
            'xp' => 5000,
            'level' => 12,
            'xp_level' => 4,
            'current_xp' => 10,
            'xp_for_next_level' => 20,
        ]);

        $this->migration()->up();

        $this->assertSame([
            'level' => 12,
            'xp_level' => 4,
            'current_xp' => 10,
            'xp_for_next_level' => 20,
        ], $this->xpBlock($id));

        $this->assertDatabaseCount('user_stats_recalculation_logs', 0);
    }
}
