<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D1 (เคาะ 2026-12-27) — "การเรียน" (คอร์ส ใบประกาศ ชั้นเรียน โรงเรียน) เห็นได้แค่เพื่อนโดยค่าเริ่มต้น
 *
 * แยกจาก `privacy_settings` เพราะเป็นคนละเรื่อง: ผู้ใช้อาจเปิดโปรไฟล์เป็น public
 * แต่ไม่อยากให้คนนอกรู้ว่าเรียนโรงเรียนไหน ชั้นอะไร (ผู้ใช้ส่วนใหญ่เป็นนักเรียน
 * ที่ยังไม่บรรลุนิติภาวะ) เจ้าของเปลี่ยนเป็น public เองได้
 *
 * ค่าเริ่มต้นเป็น 'friends' ทั้งแถวเก่าและแถวใหม่ — เป็นค่าที่ปิดมากกว่าเดิม
 * จึงไม่ทำให้ข้อมูลที่เคยปิดอยู่หลุดออกมา
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('user_profiles', 'learning_visibility')) {
            return;
        }

        Schema::table('user_profiles', function (Blueprint $table) {
            // string ไม่ใช่ enum — enum เปลี่ยนค่าทีหลังต้อง rebuild ตาราง
            // และ MySQL STRICT mode ต้องมี default ให้แถวเก่าเสมอ
            $table->string('learning_visibility', 16)
                ->default('friends')
                ->after('privacy_settings');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('user_profiles', 'learning_visibility')) {
            return;
        }

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn('learning_visibility');
        });
    }
};
