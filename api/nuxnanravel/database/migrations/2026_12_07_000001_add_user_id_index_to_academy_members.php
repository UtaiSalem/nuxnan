<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('academy_members', 'am_user_status_academy_idx')) {
            Schema::table('academy_members', function (Blueprint $table) {
                $table->index(['user_id', 'status', 'academy_id'], 'am_user_status_academy_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('academy_members', 'am_user_status_academy_idx')) {
            Schema::table('academy_members', function (Blueprint $table) {
                $table->dropIndex('am_user_status_academy_idx');
            });
        }
    }
};
