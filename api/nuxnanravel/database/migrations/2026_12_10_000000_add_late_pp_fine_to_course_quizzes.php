<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('course_quizzes', 'late_pp_fine')) {
            Schema::table('course_quizzes', function (Blueprint $table) {
                $table->unsignedInteger('late_pp_fine')->default(0)->after('passing_score');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('course_quizzes', 'late_pp_fine')) {
            Schema::table('course_quizzes', fn (Blueprint $table) => $table->dropColumn('late_pp_fine'));
        }
    }
};
