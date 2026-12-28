<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เพิ่มคอลัมน์ virtual pair_low_id / pair_high_id และ unique index friendships_pair_unique
 * เพื่อกันไม่ให้เกิดแถว friendships ซ้ำคู่เดิมทั้งทิศทางเดียวกันและทิศทางตรงข้าม
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        $hasLow = Schema::hasColumn('friendships', 'pair_low_id');
        $hasHigh = Schema::hasColumn('friendships', 'pair_high_id');
        $hasIndex = Schema::hasIndex('friendships', 'friendships_pair_unique');

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $clauses = [];

            if (! $hasLow) {
                $clauses[] = 'ADD COLUMN `pair_low_id` BIGINT UNSIGNED GENERATED ALWAYS AS (LEAST(`sender_id`, `recipient_id`)) VIRTUAL';
            }

            if (! $hasHigh) {
                $clauses[] = 'ADD COLUMN `pair_high_id` BIGINT UNSIGNED GENERATED ALWAYS AS (GREATEST(`sender_id`, `recipient_id`)) VIRTUAL';
            }

            if (! $hasIndex) {
                $clauses[] = 'ADD UNIQUE INDEX `friendships_pair_unique` (`sender_type`, `recipient_type`, `pair_low_id`, `pair_high_id`)';
            }

            if ($clauses !== []) {
                DB::statement('ALTER TABLE `friendships` '.implode(', ', $clauses));
            }

            return;
        }

        if (! $hasLow) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->unsignedBigInteger('pair_low_id')->virtualAs('min(sender_id, recipient_id)');
            });
        }

        if (! $hasHigh) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->unsignedBigInteger('pair_high_id')->virtualAs('max(sender_id, recipient_id)');
            });
        }

        if (! $hasIndex) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->unique(
                    ['sender_type', 'recipient_type', 'pair_low_id', 'pair_high_id'],
                    'friendships_pair_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('friendships', 'friendships_pair_unique')) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->dropUnique('friendships_pair_unique');
            });
        }

        if (Schema::hasColumn('friendships', 'pair_low_id')) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->dropColumn('pair_low_id');
            });
        }

        if (Schema::hasColumn('friendships', 'pair_high_id')) {
            Schema::table('friendships', function (Blueprint $table) {
                $table->dropColumn('pair_high_id');
            });
        }
    }
};
