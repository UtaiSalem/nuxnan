<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL treats NULLs as distinct, so this index does not protect platform
        // scopes with scope_id IS NULL. Those use transactional version allocation
        // and the resolver's deterministic version/id ordering instead.
        Schema::table('revenue_share_policies', function (Blueprint $table) {
            $table->unique(['scope_type', 'scope_id', 'version'], 'rsp_scope_version_unique');
        });
    }

    public function down(): void
    {
        Schema::table('revenue_share_policies', function (Blueprint $table) {
            $table->dropUnique('rsp_scope_version_unique');
        });
    }
};
