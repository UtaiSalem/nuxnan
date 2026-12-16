<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite rebuilds the table to change CHECK constraints. Keep both enums.
    public $withinTransaction = false;

    public function up(): void
    {
        $this->setTypes(['transfer_in', 'transfer_out']);
    }

    public function down(): void
    {
        $this->setTypes([]);
    }

    private function setTypes(array $extra): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        Schema::withoutForeignKeyConstraints(function () use ($extra) {
            DB::transaction(function () use ($extra) {
                Schema::table('points_transactions', function (Blueprint $table) use ($extra) {
                    $table->enum('transaction_type', ['earn', 'spend', 'refund', 'transfer', 'admin_adjust', 'conversion', ...$extra])->change();
                    $table->enum('status', ['pending', 'completed', 'failed', 'cancelled'])->default('completed')->change();
                });
            });
        });
    }
};
