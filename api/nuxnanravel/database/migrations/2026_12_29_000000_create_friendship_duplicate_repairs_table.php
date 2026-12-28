<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ตารางสำรองแถว friendships ที่ซ้ำกันก่อนถูกลบโดย migration 2026_12_29_000001
 *
 * แยกออกมาจาก migration ที่ลบข้อมูลจริงเพื่อเลี่ยง DDL กลาง transaction
 * (บน MySQL DDL จะทำ implicit commit ทำให้ RefreshDatabase รั่วข้ามเทสต์)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('friendship_duplicate_repairs')) {
            return;
        }

        Schema::create('friendship_duplicate_repairs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('friendship_id')->unique();
            $table->unsignedBigInteger('kept_id')->index();
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('recipient_type')->nullable();
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('status')->nullable();
            $table->bigInteger('action_user_id')->nullable();
            $table->timestamp('friendship_created_at')->nullable();
            $table->timestamp('friendship_updated_at')->nullable();
            $table->timestamp('repaired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('friendship_duplicate_repairs');
    }
};
