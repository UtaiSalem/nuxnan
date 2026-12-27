<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * ซ่อม user_profiles.cover_image ที่ชี้ไฟล์ซึ่งไม่มีอยู่จริงบนดิสก์
 *
 * ตรวจไฟล์ตอนรัน ไม่ hardcode รายการจากเครื่อง dev เพราะไฟล์บน prod ต่างกัน
 * ถ้ามีไฟล์ใน covers/{user_id}/ ให้เรียงชื่อแล้วชี้ตัวท้ายสุด (timestamp ใหม่สุด)
 * โดยไม่กรอง prefix ของชื่อไฟล์ ถ้าไม่มีไฟล์ให้ชี้เลยจึงล้างเป็น null
 *
 * ย้อนกลับได้จริง: ค่าเดิมถูกบันทึกลง cover_image_repairs (สร้างโดย
 * migration 2026_12_27_020000) ก่อนเขียนทับ down() อ่านตารางนั้นคืนค่ากลับ
 * ทีละแถวแล้วล้างบันทึกทิ้ง ตัวตารางเป็นหน้าที่ของ 020000 ที่จะ drop
 */
return new class extends Migration
{
    public function up(): void
    {
        $candidates = DB::table('user_profiles')
            ->whereNotNull('cover_image')
            ->where('cover_image', '<>', '')
            ->count();

        // ฐานข้อมูลเปล่าไม่มีอะไรให้ซ่อม ต้องไม่ไปติดด่านตรวจ storage
        if ($candidates === 0) {
            return;
        }

        $disk = Storage::disk('public');

        // กัน deploy โดยที่ storage ยังไม่ถูก mount/sync แล้ว null ทั้งตาราง
        if (! $disk->exists('covers')) {
            throw new RuntimeException(
                'หยุดก่อน: ไม่พบโฟลเดอร์ covers บน public disk ('.$disk->path('covers').') '
                .'ถ้า storage ยังไม่ถูก mount/sync migration นี้จะล้าง path ทิ้งทั้งตาราง '
                .'ให้ตรวจ storage ก่อนแล้วค่อยรันใหม่'
            );
        }

        $cleared = 0;
        $repointed = 0;

        // ไม่กรอง cover_image ใน query นี้ เพราะการล้างเป็น null จะทำให้
        // result set หด และ offset ของ chunk() ข้ามแถวในชุดถัดไป
        DB::table('user_profiles')
            ->select(['user_id', 'cover_image'])
            ->orderBy('user_id')
            ->chunk(500, function ($profiles) use ($disk, &$cleared, &$repointed) {
                foreach ($profiles as $profile) {
                    $path = $profile->cover_image;

                    if ($path === null || $path === '') {
                        continue;
                    }

                    // URL เต็มไม่ได้อยู่บนดิสก์เรา
                    if (filter_var($path, FILTER_VALIDATE_URL)) {
                        continue;
                    }

                    // path เก่าบางแถวมี `/` หรือ `storage/` นำหน้า
                    $clean = preg_replace('#^/?(storage/)?#', '', $path);

                    if ($disk->exists($clean)) {
                        continue;
                    }

                    $replacement = null;
                    $directory = 'covers/'.$profile->user_id;

                    if ($disk->exists($directory)) {
                        $files = $disk->files($directory);
                        sort($files, SORT_STRING);

                        if ($files !== []) {
                            $replacement = $files[count($files) - 1];
                        }
                    }

                    DB::table('cover_image_repairs')->insert([
                        'user_id' => $profile->user_id,
                        'old_path' => $path,
                        'new_path' => $replacement,
                        'action' => $replacement === null ? 'cleared' : 'repointed',
                        'repaired_at' => now(),
                    ]);

                    // ไม่ใช้ Eloquent เพื่อเลี่ยง SoftDeletes และไม่ปลุก observer
                    DB::table('user_profiles')
                        ->where('user_id', $profile->user_id)
                        ->update(['cover_image' => $replacement]);

                    $replacement === null ? $cleared++ : $repointed++;
                }
            });

        echo "  cover images: ชี้ใหม่ {$repointed} แถว · ล้างเป็น null {$cleared} แถว".PHP_EOL;
    }

    public function down(): void
    {
        if (! Schema::hasTable('cover_image_repairs')) {
            return;
        }

        DB::table('cover_image_repairs')->orderBy('id')->chunk(500, function ($repairs) {
            foreach ($repairs as $repair) {
                DB::table('user_profiles')
                    ->where('user_id', $repair->user_id)
                    ->update(['cover_image' => $repair->old_path]);
            }
        });

        // ล้างบันทึกทิ้ง แต่ไม่ drop ตาราง — ตารางเป็นของ migration 020000
        // (drop ที่นี่ = DDL กลาง transaction ซึ่งพังบน MySQL ตอนรันเทสต์)
        DB::table('cover_image_repairs')->delete();
    }
};
