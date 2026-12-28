<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adverts', function (Blueprint $table) {
            // ผู้ลงที่ไม่ใช่สมาชิกไม่มี user_id (ห้ามใช้บัญชีแพลตฟอร์มแทน — จะปนกับแคมเปญจริง)
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('adverts', function (Blueprint $table) {
            $table->string('guest_name', 150)->nullable()->after('advertiser_id');
            $table->string('guest_email', 255)->nullable()->after('guest_name');
            $table->string('guest_phone', 30)->nullable()->after('guest_email');
            $table->string('guest_transfer_ref', 100)->nullable()->after('guest_phone');
            // ลิงก์ติดตามสาธารณะ — เก็บ plaintext เพราะต้องส่งซ้ำให้ guest ได้ (มติ D8)
            $table->string('tracking_token', 64)->nullable()->unique('adverts_tracking_token_unique')->after('guest_transfer_ref');
            $table->string('rejection_reason', 500)->nullable()->after('reviewed_at');
            $table->timestamp('resubmitted_at')->nullable()->after('rejection_reason');
        });
    }

    public function down(): void
    {
        $guestRows = DB::table('adverts')->whereNull('user_id')->count();
        if ($guestRows > 0) {
            throw new RuntimeException(
                "ย้อน migration ไม่ได้: adverts มี {$guestRows} แถวของผู้ลงที่ไม่ใช่สมาชิก (user_id = NULL) "
                .'ต้องตัดสินใจก่อนว่าจะลบหรือย้ายแถวเหล่านั้น'
            );
        }

        Schema::table('adverts', function (Blueprint $table) {
            $table->dropUnique('adverts_tracking_token_unique');
            $table->dropColumn([
                'guest_name', 'guest_email', 'guest_phone', 'guest_transfer_ref',
                'tracking_token', 'rejection_reason', 'resubmitted_at',
            ]);
        });

        Schema::table('adverts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
