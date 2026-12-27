<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ซ่อมบล็อก XP ของ `users` ที่ `level` ไม่ตรงกับ `xp_level`
 *
 * ## ต้นเหตุ
 *
 * `level`, `xp_for_next_level`, `current_xp` ถูกเพิ่มเมื่อ 2026-01-13
 * (`2026_01_13_200009_add_points_fields_to_users_table`) แล้ว `PointsService::updateUserLevel()`
 * รุ่นแรก (commit 83e2c04b) คำนวณเลเวลจาก **pp** ไม่ใช่ xp:
 *
 *     $level = floor(pow($user->pp / 100, 2/3));
 *
 * สูตรนั้นให้ 0 ได้เมื่อ pp < 100 และทะลุ 50 ได้เมื่อ pp สูง — ทั้งสองค่าไม่มีอยู่ใน
 * `level_definitions` (มีแค่เลเวล 1–50) และมันเขียนแค่ 3 คอลัมน์นั้น เพราะตอนนั้น
 * ยังไม่มี `xp`/`xp_level` (เพิ่มทีหลังเมื่อ 2026-05-21 ด้วย default 0/1)
 *
 * commit fd7f4ddf เปลี่ยนมาคิดจาก `xp` + `level_definitions` และเขียน `level` กับ
 * `xp_level` **พร้อมกัน** ทุกครั้ง ดังนั้น **ไม่มีเส้นทางที่ยังมีชีวิตอยู่ที่เขียนคอลัมน์เดียว**
 * (`UserStatsRecalculationService::recalculateUser()` ก็เขียนพร้อมกัน) แถวที่เพี้ยนคือ
 * ตะกอนของแถวที่ถูกสูตรเก่าเขียนไว้แล้วไม่เคยได้ XP อีกเลย — ซ่อมแล้วจะไม่เพี้ยนซ้ำ
 *
 * ## สิ่งที่ migration นี้ทำ
 *
 * คำนวณบล็อก XP ใหม่จาก `xp` + `level_definitions` ด้วย **อัลกอริทึมเดียวกันกับ**
 * `PointsService::updateUserLevel()` เฉพาะแถวที่ `level <> xp_level` แล้วเขียนทับทั้ง 4
 * คอลัมน์ (`level`, `xp_level`, `current_xp`, `xp_for_next_level`) เพราะสูตรเก่าทิ้ง
 * `current_xp` ติดลบไว้ด้วย (เช่น user 256 = -1,090,239) ซึ่งทำให้แถบความคืบหน้าบนโปรไฟล์
 * คิดเปอร์เซ็นต์ติดลบ แก้แค่ `level` จึงยังเหลือตัวเลขผิดโชว์อยู่ดี
 *
 * ค่าเดิมถูกบันทึกลง `user_stats_recalculation_logs` (run_id ด้านล่าง) เพื่อให้ `down()`
 * คืนค่าได้จริง ไม่ใช่ no-op
 */
return new class extends Migration
{
    /**
     * run_id คงที่ เพื่อให้ `down()` หาแถวที่ migration นี้เขียนไว้เจอ
     * (คอลัมน์ `run_id` เป็น string(36) — สตริงนี้ยาว 34 ตัว พอดีไม่ถูกตัด)
     */
    private const RUN_ID = 'migration-2026-12-28-level-xp-sync';

    private const FIELDS = ['level', 'xp_level', 'current_xp', 'xp_for_next_level'];

    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('level_definitions')) {
            return;
        }

        // นิยามเลเวลคือแหล่งความจริงของสูตร ถ้าตารางว่าง (เช่น DB ที่ยังไม่ seed)
        // การคำนวณจะให้ level = 1 กับทุกคนซึ่งอันตรายกว่าการไม่ทำอะไร
        $definitions = DB::table('level_definitions')
            ->orderBy('level')
            ->get(['level', 'xp_required']);

        if ($definitions->isEmpty()) {
            return;
        }

        $canLog = Schema::hasTable('user_stats_recalculation_logs');
        $now = now();

        DB::table('users')
            ->whereColumn('level', '<>', 'xp_level')
            ->select(['id', 'xp', 'level', 'xp_level', 'current_xp', 'xp_for_next_level'])
            ->chunkById(500, function ($users) use ($definitions, $canLog, $now) {
                $logRows = [];

                foreach ($users as $user) {
                    $fixed = $this->recalculate((int) ($user->xp ?? 0), $definitions);

                    if ($canLog) {
                        foreach (self::FIELDS as $field) {
                            $before = $user->{$field};

                            if ((int) $before === $fixed[$field]) {
                                continue;
                            }

                            $logRows[] = [
                                'user_id' => $user->id,
                                'run_id' => self::RUN_ID,
                                'field' => $field,
                                'value_before' => $before,
                                'value_after' => $fixed[$field],
                                'triggered_by' => 'migration',
                                'triggered_by_user' => null,
                                'metadata' => null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    DB::table('users')->where('id', $user->id)->update($fixed);
                }

                if ($logRows !== []) {
                    DB::table('user_stats_recalculation_logs')->insert($logRows);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_stats_recalculation_logs') || ! Schema::hasTable('users')) {
            return;
        }

        DB::table('user_stats_recalculation_logs')
            ->where('run_id', self::RUN_ID)
            ->orderBy('user_id')
            ->get(['user_id', 'field', 'value_before'])
            ->groupBy('user_id')
            ->each(function ($rows, $userId) {
                $restore = [];

                foreach ($rows as $row) {
                    if (in_array($row->field, self::FIELDS, true)) {
                        $restore[$row->field] = (int) $row->value_before;
                    }
                }

                if ($restore !== []) {
                    DB::table('users')->where('id', $userId)->update($restore);
                }
            });

        DB::table('user_stats_recalculation_logs')->where('run_id', self::RUN_ID)->delete();
    }

    /**
     * สำเนาอัลกอริทึมของ `PointsService::updateUserLevel()`
     *
     * ⚠️ `xp_for_next_level` คือ **ช่วง XP ของเลเวลปัจจุบัน** (xp_required ของเลเวลถัดไป
     * ลบของเลเวลนี้) ไม่ใช่ยอดสะสมที่ต้องไปให้ถึง · ที่เลเวลสูงสุดค่านี้เป็น 0
     *
     * ผู้ใช้ที่ xp = 0 จะไม่เข้าเงื่อนไขนิยามใด ๆ (เลเวล 1 ต้องการ 100 XP) → level = 1
     * และ currentLevelXp = 0 ตามที่ service ทำ
     *
     * @param  Collection<int, object>  $definitions  เรียงตาม level จากน้อยไปมาก
     * @return array{level: int, xp_level: int, current_xp: int, xp_for_next_level: int}
     */
    private function recalculate(int $xp, $definitions): array
    {
        $current = $definitions
            ->filter(fn ($definition) => (int) $definition->xp_required <= $xp)
            ->sortByDesc(fn ($definition) => (int) $definition->level)
            ->first();

        $level = $current ? (int) $current->level : 1;

        $next = $definitions->first(fn ($definition) => (int) $definition->level === $level + 1);

        $currentLevelXp = $current ? (int) $current->xp_required : 0;

        return [
            'level' => $level,
            'xp_level' => $level,
            'current_xp' => $xp - $currentLevelXp,
            'xp_for_next_level' => $next ? ((int) $next->xp_required - $currentLevelXp) : 0,
        ];
    }
};
