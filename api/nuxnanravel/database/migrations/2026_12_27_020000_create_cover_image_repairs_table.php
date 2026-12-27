<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ที่เก็บค่าเดิมของ user_profiles.cover_image ก่อนถูกซ่อม
 *
 * แยกออกมาจาก migration ที่ซ่อมข้อมูลจริง (2026_12_27_020001) โดยตั้งใจ:
 * MySQL ทำ implicit commit เมื่อเจอ DDL ⇒ ถ้า `Schema::create` อยู่ใน
 * migration ที่เทสต์เรียก up() เอง transaction ของ RefreshDatabase จะถูก
 * commit กลางคัน แล้วข้อมูลเทสต์รั่วข้ามเคส (sqlite ไม่แสดงอาการนี้)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cover_image_repairs')) {
            return;
        }

        Schema::create('cover_image_repairs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            // ไม่ผูก FK กับ users เพราะบันทึกนี้ต้องรอดแม้ผู้ใช้ถูกลบภายหลัง
            $table->text('old_path');
            $table->text('new_path')->nullable();
            $table->string('action', 16)->default('cleared');
            $table->timestamp('repaired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cover_image_repairs');
    }
};
