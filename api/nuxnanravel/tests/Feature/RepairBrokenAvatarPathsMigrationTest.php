<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RepairBrokenAvatarPathsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_27_000001_repair_broken_user_avatar_paths.php');
    }

    private function makeUser(?string $path): User
    {
        return User::create([
            'name' => 'Avatar repair',
            'email' => uniqid('avatar').'@x.test',
            'password' => bcrypt('x'),
            'username' => uniqid('avatar'),
            'reference_code' => uniqid('R'),
            'personal_code' => uniqid('P'),
            'profile_photo_path' => $path,
        ]);
    }

    private function path(int $id): ?string
    {
        return DB::table('users')->where('id', $id)->value('profile_photo_path');
    }

    public function test_path_is_repointed_when_another_file_of_that_user_exists(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('avatars/999/999_old_gone.jpg');

        // ไฟล์จริงอยู่ แต่ชื่อไม่ตรงกับที่ DB จำไว้
        Storage::disk('public')->put("avatars/{$user->id}/{$user->id}_real.jpg", 'x');

        $this->migration()->up();

        $this->assertSame("avatars/{$user->id}/{$user->id}_real.jpg", $this->path($user->id));
        $this->assertDatabaseHas('avatar_path_repairs', [
            'user_id' => $user->id,
            'action' => 'repointed',
        ]);
    }

    public function test_path_is_cleared_when_no_file_exists_at_all(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('avatars/123/123_gone.jpg');
        Storage::disk('public')->put('avatars/keep.txt', 'x'); // ให้ผ่านด่านตรวจ storage

        $this->migration()->up();

        $this->assertNull($this->path($user->id));
        $this->assertDatabaseHas('avatar_path_repairs', [
            'user_id' => $user->id,
            'action' => 'cleared',
            'new_path' => null,
        ]);
    }

    public function test_rows_past_the_first_chunk_page_are_not_skipped(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/keep.txt', 'x');

        $now = now();
        $users = [];

        for ($i = 1; $i <= 505; $i++) {
            $users[] = [
                'name' => 'Avatar repair '.$i,
                'email' => "avatar-chunk-{$i}@x.test",
                'password' => 'x',
                'username' => "avatar-chunk-{$i}",
                'reference_code' => "R{$i}",
                'personal_code' => "P{$i}",
                'profile_photo_path' => "avatars/missing/{$i}_gone.jpg",
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('users')->insert($users);

        $this->migration()->up();

        $this->assertDatabaseCount('avatar_path_repairs', 505);
        $this->assertSame(0, DB::table('users')->whereNotNull('profile_photo_path')->count());
    }

    public function test_existing_file_and_external_url_are_left_alone(): void
    {
        Storage::fake('public');
        $withFile = $this->makeUser(null);
        $good = "avatars/{$withFile->id}/{$withFile->id}_good.jpg";
        DB::table('users')->where('id', $withFile->id)->update(['profile_photo_path' => $good]);
        Storage::disk('public')->put($good, 'x');

        $social = $this->makeUser('https://lh3.googleusercontent.com/a/photo.jpg');

        $this->migration()->up();

        $this->assertSame($good, $this->path($withFile->id));
        $this->assertSame('https://lh3.googleusercontent.com/a/photo.jpg', $this->path($social->id));
        $this->assertDatabaseCount('avatar_path_repairs', 0);
    }

    public function test_storage_prefix_is_stripped_before_the_existence_check(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(null);
        DB::table('users')->where('id', $user->id)
            ->update(['profile_photo_path' => "/storage/avatars/{$user->id}/{$user->id}_a.jpg"]);
        Storage::disk('public')->put("avatars/{$user->id}/{$user->id}_a.jpg", 'x');

        $this->migration()->up();

        // ไฟล์มีอยู่จริงหลังตัด prefix ⇒ ต้องไม่ถูกแตะ
        $this->assertSame("/storage/avatars/{$user->id}/{$user->id}_a.jpg", $this->path($user->id));
        $this->assertDatabaseCount('avatar_path_repairs', 0);
    }

    public function test_down_restores_every_original_value(): void
    {
        Storage::fake('public');
        $cleared = $this->makeUser('avatars/123/123_gone.jpg');
        $repointed = $this->makeUser('avatars/999/999_old_gone.jpg');
        Storage::disk('public')->put("avatars/{$repointed->id}/{$repointed->id}_real.jpg", 'x');

        $migration = $this->migration();
        $migration->up();

        $this->assertNull($this->path($cleared->id));
        $this->assertSame("avatars/{$repointed->id}/{$repointed->id}_real.jpg", $this->path($repointed->id));

        $migration->down();

        $this->assertSame('avatars/123/123_gone.jpg', $this->path($cleared->id));
        $this->assertSame('avatars/999/999_old_gone.jpg', $this->path($repointed->id));
        // ตารางเป็นของ migration 000000 — 000001 แค่ล้างบันทึกของตัวเองทิ้ง
        $this->assertDatabaseCount('avatar_path_repairs', 0);
    }

    public function test_it_aborts_instead_of_wiping_when_storage_is_not_mounted(): void
    {
        Storage::fake('public');
        $user = $this->makeUser('avatars/123/123_gone.jpg');
        // ไม่สร้างโฟลเดอร์ avatars เลย = จำลอง storage ที่ยังไม่ถูก mount/sync

        $this->expectException(RuntimeException::class);

        try {
            $this->migration()->up();
        } finally {
            // ของสำคัญ: ต้องไม่มีแถวไหนถูกล้างก่อนจะโยน
            $this->assertSame('avatars/123/123_gone.jpg', $this->path($user->id));
        }
    }

    public function test_it_does_nothing_on_a_database_with_no_avatar_paths(): void
    {
        Storage::fake('public');
        $this->makeUser(null);

        // ไม่มีโฟลเดอร์ avatars แต่ก็ต้องไม่โยน เพราะไม่มีอะไรให้ซ่อม
        $this->migration()->up();

        $this->assertDatabaseCount('avatar_path_repairs', 0);
    }
}
