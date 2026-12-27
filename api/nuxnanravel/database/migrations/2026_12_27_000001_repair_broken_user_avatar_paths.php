<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ซ่อม users.profile_photo_path ที่ชี้ไฟล์ซึ่งไม่มีอยู่จริงบนดิสก์
 *
 * **ตรวจไฟล์ตอนรัน ไม่ hardcode รายการจากเครื่อง dev** — ไฟล์บน prod กับ dev
 * ไม่เหมือนกัน ถ้าฝังรายการ id จาก dev ลงไปจะไปล้างรูปที่ prod มีจริง
 *
 * ทำสองอย่าง ไม่ใช่อย่างเดียว (ยืมตรรกะจาก `fix:avatar-paths`):
 *   1. ชี้ใหม่ — path เดิมหาย แต่ยังมีไฟล์ของผู้ใช้คนนั้นใน `avatars/{id}/`
 *      (ชื่อขึ้นต้นด้วย `{id}_`) ⇒ อัปเดตให้ชี้ไฟล์นั้น **ห้าม null ทิ้ง**
 *      บน dev เคสนี้มี 122 แถว การ null ทิ้งทื่อ ๆ = ลบรูปที่ยังอยู่จริง
 *   2. ล้างเป็น null — ไม่มีไฟล์ให้ชี้เลยจริง ๆ (บน dev 182 แถว)
 *
 * ย้อนกลับได้จริง: ค่าเดิมถูกบันทึกลง `avatar_path_repairs` (สร้างโดย
 * migration 2026_12_27_000000) ก่อนเขียนทับ down() อ่านตารางนั้นคืนค่ากลับ
 * ทีละแถวแล้วล้างบันทึกทิ้ง ตัวตารางเป็นหน้าที่ของ 000000 ที่จะ drop
 */
return new class extends Migration
{
    public function up(): void
    {
        $candidates = DB::table('users')
            ->whereNotNull('profile_photo_path')
            ->where('profile_photo_path', '<>', '')
            ->count();

        // ฐานข้อมูลเปล่า (เช่นตอนรันเทสต์) ไม่มีอะไรให้ซ่อม และต้องไม่ไปติด
        // ด่านตรวจ storage ข้างล่าง ไม่งั้นเครื่องที่ยังไม่มีโฟลเดอร์ avatars
        // จะ migrate ไม่ผ่านทั้งชุด
        if ($candidates === 0) {
            return;
        }

        $disk = Storage::disk('public');

        // กันเคสที่ร้ายที่สุด: deploy โดยที่ storage ยังไม่ถูก mount/sync
        // ถ้าไม่กัน migration จะมองว่า "ไม่มีไฟล์สักอัน" แล้ว null ทั้งตาราง
        if (! $disk->exists('avatars')) {
            throw new RuntimeException(
                'หยุดก่อน: ไม่พบโฟลเดอร์ avatars บน public disk ('.$disk->path('avatars').') '
                .'ถ้า storage ยังไม่ถูก mount/sync migration นี้จะล้าง path ทิ้งทั้งตาราง '
                .'ให้ตรวจ storage ก่อนแล้วค่อยรันใหม่'
            );
        }

        $cleared = 0;
        $repointed = 0;

        // ไม่กรอง profile_photo_path ใน query นี้ เพราะการล้างเป็น null จะทำให้
        // result set หด และ offset ของ chunk() ข้ามแถวในชุดถัดไป
        DB::table('users')
            ->select(['id', 'profile_photo_path'])
            ->orderBy('id')
            ->chunk(500, function ($users) use ($disk, &$cleared, &$repointed) {
                foreach ($users as $user) {
                    $path = $user->profile_photo_path;

                    if ($path === null || $path === '') {
                        continue;
                    }

                    // รูปจาก social login เป็น URL เต็ม ไม่ได้อยู่บนดิสก์เรา
                    if (filter_var($path, FILTER_VALIDATE_URL)) {
                        continue;
                    }

                    // path เก่าบางแถวมี `/` หรือ `storage/` นำหน้า
                    $clean = preg_replace('#^/?(storage/)?#', '', $path);

                    if ($disk->exists($clean)) {
                        continue;
                    }

                    $replacement = null;
                    foreach ($disk->files('avatars/'.$user->id) as $file) {
                        if (Str::startsWith(basename($file), $user->id.'_')) {
                            $replacement = $file;
                            break;
                        }
                    }

                    DB::table('avatar_path_repairs')->insert([
                        'user_id' => $user->id,
                        'old_path' => $path,
                        'new_path' => $replacement,
                        'action' => $replacement === null ? 'cleared' : 'repointed',
                        'repaired_at' => now(),
                    ]);

                    // ไม่ใช้ Eloquent เพื่อไม่ให้ชน SoftDeletes (แถวที่ถูกลบก็ต้องซ่อม)
                    // และไม่ปลุก model event / observer ระหว่าง migrate
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['profile_photo_path' => $replacement]);

                    $replacement === null ? $cleared++ : $repointed++;
                }
            });

        echo "  avatar paths: ชี้ใหม่ {$repointed} แถว · ล้างเป็น null {$cleared} แถว".PHP_EOL;
    }

    public function down(): void
    {
        if (! Schema::hasTable('avatar_path_repairs')) {
            return;
        }

        DB::table('avatar_path_repairs')->orderBy('id')->chunk(500, function ($repairs) {
            foreach ($repairs as $repair) {
                DB::table('users')
                    ->where('id', $repair->user_id)
                    ->update(['profile_photo_path' => $repair->old_path]);
            }
        });

        // ล้างบันทึกทิ้ง แต่ไม่ drop ตาราง — ตารางเป็นของ migration 000000
        // (drop ที่นี่ = DDL กลาง transaction ซึ่งพังบน MySQL ตอนรันเทสต์)
        DB::table('avatar_path_repairs')->delete();
    }
};
