<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * adverts.transfer_date (วันที่โอนตามสลิป) ถูกสร้างด้วย useCurrentOnUpdate() ตั้งแต่แรก
 * ⇒ บน MySQL ทุก UPDATE ของแถวจะเขียนทับวันที่โอนเป็นเวลาปัจจุบัน แอดมินจึงเห็นวันที่ผิดตอนตรวจสลิป
 * migration นี้ถอด ON UPDATE ออก (คง NOT NULL DEFAULT CURRENT_TIMESTAMP) — ไม่แตะข้อมูล
 * ค่าที่ถูกทับไปแล้วกู้จากฐานข้อมูลไม่ได้ (วันจริงอยู่ในรูปสลิปเท่านั้น)
 * SQLite ไม่มี ON UPDATE จึงข้าม
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->isMysql() || ! $this->hasOnUpdate()) {
            return;
        }

        DB::statement('ALTER TABLE `adverts` MODIFY `transfer_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    public function down(): void
    {
        if (! $this->isMysql() || $this->hasOnUpdate()) {
            return;
        }

        DB::statement('ALTER TABLE `adverts` MODIFY `transfer_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    }

    private function isMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function hasOnUpdate(): bool
    {
        $extra = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'adverts')
            ->where('COLUMN_NAME', 'transfer_date')
            ->value('EXTRA');

        return stripos((string) $extra, 'on update') !== false;
    }
};
