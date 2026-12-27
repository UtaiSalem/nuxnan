<?php

namespace Tests\Feature;

use App\Http\Resources\PublicUserResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `level` ที่ส่งออก API ต้องตาม `xp_level` ไม่ใช่คอลัมน์ `level` ที่เคยดริฟต์
 *
 * ข้อมูลถูกซ่อมด้วย migration 2026_12_28_000000 แล้ว แต่ resource ยังต้องกันไว้
 * เพราะเดิมมันส่ง `level` ดิบ ๆ ออกไป ⇒ เลเวล 61 ของคนที่ยังไม่มี XP สักแต้ม
 * หลุดไปโชว์ทุกที่ที่ใช้ resource สองตัวนี้
 */
class UserResourceLevelMirrorsXpLevelTest extends TestCase
{
    use RefreshDatabase;

    private function driftedUser(): User
    {
        $user = User::factory()->create();

        DB::table('users')->where('id', $user->id)->update([
            'xp' => 0,
            'level' => 61,
            'xp_level' => 1,
        ]);

        return $user->fresh();
    }

    public function test_user_resource_reports_xp_level_as_level(): void
    {
        $user = $this->driftedUser();
        $request = Request::create('/api/users/'.$user->id);
        $request->setUserResolver(fn () => $user);

        $payload = (new UserResource($user))->resolve($request);

        $this->assertSame(1, $payload['level']);
        $this->assertSame(1, $payload['xp_level']);
        $this->assertArrayHasKey('level', $payload);
    }

    public function test_public_user_resource_reports_xp_level_as_level(): void
    {
        $user = $this->driftedUser();

        $payload = (new PublicUserResource($user))->resolve(Request::create('/'));

        $this->assertSame(1, $payload['level']);
        $this->assertSame(1, $payload['xp_level']);
    }

    public function test_level_falls_back_to_the_legacy_column_when_xp_level_is_absent(): void
    {
        // คอลัมน์ `xp_level` ไม่ถูก select (เช่น query ที่เลือกคอลัมน์เอง) ⇒ ต้องไม่กลายเป็น 1 มั่ว ๆ
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['level' => 7, 'xp_level' => 7]);

        $partial = User::query()->select(['id', 'name', 'level'])->findOrFail($user->id);

        $payload = (new PublicUserResource($partial))->resolve(Request::create('/'));

        $this->assertSame(7, $payload['level']);
        $this->assertSame(7, $payload['xp_level']);
    }
}
