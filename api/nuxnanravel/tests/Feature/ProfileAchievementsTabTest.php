<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * เฟส 2 shard 2.4 — แท็บ "ความสำเร็จ" ของโปรไฟล์
 * แผนข้อ 5.2 = เห็นได้ "ทุกคน" · เลเวลอ่านจาก xp_level ไม่ใช่ level (level เพี้ยน 30 แถวบน dev)
 */
class ProfileAchievementsTabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->stranger = User::factory()->create();

        UserProfile::create([
            'user_id' => $this->owner->id,
            'privacy_settings' => 'private',
            'learning_visibility' => 'private',
        ]);
        UserProfile::create(['user_id' => $this->stranger->id]);

        DB::table('level_definitions')->insert([
            ['level' => 1, 'name' => 'Level 1', 'name_th' => 'เลเวล 1', 'xp_required' => 100, 'color' => '#94a3b8'],
            ['level' => 2, 'name' => 'Level 2', 'name_th' => 'ผู้เริ่มต้น', 'xp_required' => 300, 'color' => '#22c55e'],
            ['level' => 3, 'name' => 'Level 3', 'name_th' => 'ผู้ชำนาญ', 'xp_required' => 700, 'color' => '#3b82f6'],
        ]);
    }

    private function typingDefinition(string $key, int $id, bool $active = true): int
    {
        DB::table('typing_achievements')->insert([
            'id' => $id,
            'key' => $key,
            'name' => strtoupper($key),
            'description' => "เงื่อนไขของ {$key}",
            'icon' => '🎯',
            'condition' => '"{\"type\":\"first_game\"}"',
            'xp_reward' => 10,
            'is_active' => $active ? 1 : 0,
        ]);

        return $id;
    }

    private function achievements(?User $viewer): TestResponse
    {
        $url = "/api/users/{$this->owner->id}/achievements";

        return $viewer
            ? $this->actingAs($viewer, 'api')->getJson($url)
            : $this->getJson($url);
    }

    public function test_a_closed_profile_does_not_hide_the_achievements_tab(): void
    {
        $this->achievements($this->stranger)->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_a_guest_must_log_in_first(): void
    {
        $this->achievements(null)->assertStatus(401);
    }

    public function test_it_reads_xp_level_not_the_corrupt_level_column(): void
    {
        // สภาพจริงบน dev: level เพี้ยนไปไกลทั้งที่ยังไม่มี XP (user 256 มี level 61, xp 0)
        $this->owner->forceFill([
            'xp' => 0,
            'level' => 61,
            'xp_level' => 1,
            'current_xp' => 0,
            'xp_for_next_level' => 100,
        ])->save();

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('level.level', 1)
            ->assertJsonPath('level.name', 'เลเวล 1');
    }

    public function test_the_xp_bar_uses_the_span_of_the_current_level(): void
    {
        $this->owner->forceFill([
            'xp' => 450,
            'xp_level' => 2,
            'current_xp' => 150,
            'xp_for_next_level' => 400, // ช่วงของเลเวล 2 ไม่ใช่ยอดสะสมเป้าหมาย
        ])->save();

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('level.name', 'ผู้เริ่มต้น')
            ->assertJsonPath('level.xp_total', 450)
            ->assertJsonPath('level.progress_percent', 38) // 150/400
            ->assertJsonPath('level.is_max_level', false);
    }

    public function test_the_top_level_does_not_divide_by_zero(): void
    {
        // ที่เลเวลสูงสุด PointsService เขียน xp_for_next_level = 0
        $this->owner->forceFill([
            'xp' => 9999,
            'xp_level' => 3,
            'current_xp' => 0,
            'xp_for_next_level' => 0,
        ])->save();

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('level.progress_percent', 100)
            ->assertJsonPath('level.is_max_level', true);
    }

    public function test_a_level_without_a_definition_still_gets_a_name(): void
    {
        $this->owner->forceFill(['xp_level' => 42, 'current_xp' => 0, 'xp_for_next_level' => 0])->save();

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('level.level', 42)
            ->assertJsonPath('level.name', 'เลเวล 42');
    }

    public function test_every_active_typing_achievement_is_listed_earned_or_not(): void
    {
        $got = $this->typingDefinition('first_blood', 1);
        $this->typingDefinition('speed_demon', 2);
        $this->typingDefinition('retired', 3, false);

        DB::table('typing_user_achievements')->insert([
            'user_id' => $this->owner->id,
            'achievement_id' => $got,
            'earned_at' => '2026-12-01 10:00:00',
        ]);

        $typing = $this->achievements($this->stranger)->assertStatus(200)->json('typing');

        // ส่งทั้งที่ได้แล้วและยังไม่ได้ แต่ตัดรายการที่ปิดใช้งานออก
        $this->assertSame(['first_blood', 'speed_demon'], array_column($typing, 'key'));

        $byKey = collect($typing)->keyBy('key');
        $this->assertTrue($byKey['first_blood']['earned']);
        $this->assertNotNull($byKey['first_blood']['earned_at']);
        $this->assertFalse($byKey['speed_demon']['earned']);
        $this->assertNull($byKey['speed_demon']['earned_at']);
    }

    public function test_the_internal_condition_rule_is_not_exposed(): void
    {
        $this->typingDefinition('first_blood', 1);

        $body = $this->achievements($this->stranger)->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('condition', $body);
        $this->assertStringNotContainsString('first_game', $body);
    }

    public function test_another_users_typing_achievements_do_not_count(): void
    {
        $got = $this->typingDefinition('first_blood', 1);

        DB::table('typing_user_achievements')->insert([
            'user_id' => $this->stranger->id,
            'achievement_id' => $got,
            'earned_at' => now(),
        ]);

        $typing = $this->achievements($this->stranger)->json('typing');
        $this->assertFalse($typing[0]['earned']);
    }

    public function test_a_zero_streak_is_left_out_entirely(): void
    {
        // สภาพจริงบน dev: ทั้ง 1,122 แถวเป็น 0 ทั้ง current และ longest
        DB::table('point_streaks')->insert([
            'user_id' => $this->owner->id,
            'current_streak' => 0,
            'longest_streak' => 0,
        ]);

        $this->achievements($this->stranger)->assertStatus(200)->assertJsonPath('streak', null);
    }

    public function test_a_broken_streak_still_credits_the_longest_run(): void
    {
        DB::table('point_streaks')->insert([
            'user_id' => $this->owner->id,
            'current_streak' => 0,
            'longest_streak' => 30,
            'last_activity_date' => '2026-12-01',
        ]);

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('streak.current', 0)
            ->assertJsonPath('streak.longest', 30);
    }

    public function test_badges_are_omitted_while_the_table_is_empty(): void
    {
        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonMissingPath('badges');
    }

    public function test_badges_appear_once_the_table_has_rows(): void
    {
        $badgeId = DB::table('badges')->insertGetId([
            'name' => 'นักอ่านตัวยง',
            'description' => 'อ่านบทเรียนครบ 100 บท',
            'icon' => 'book',
            'icon_color' => '#ffffff',
            'background_color' => '#3b82f6',
            'category' => 'learning',
            'rarity' => 'common',
            'points' => 10,
        ]);

        DB::table('user_badges')->insert([
            'user_id' => $this->owner->id,
            'badge_id' => $badgeId,
        ]);

        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('badges.0.name', 'นักอ่านตัวยง');
    }

    public function test_empty_state_is_a_valid_payload_not_an_error(): void
    {
        $this->achievements($this->stranger)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('level.level', 1)
            ->assertJsonCount(0, 'typing')
            ->assertJsonPath('streak', null);
    }

    public function test_it_does_not_run_a_query_per_achievement(): void
    {
        foreach (range(1, 3) as $i) {
            $this->typingDefinition("a{$i}", $i);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->achievements($this->stranger)->assertStatus(200);
        $forThree = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(4, 9) as $i) {
            $this->typingDefinition("a{$i}", $i);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->achievements($this->stranger)->assertStatus(200);
        $forNine = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($forThree, $forNine, 'จำนวน query ต้องไม่โตตามจำนวนความสำเร็จ');
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAs($this->stranger, 'api')
            ->getJson('/api/users/no-such-user-xyz/achievements')
            ->assertStatus(404);
    }
}
