<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator Production: "removed" marks the day an operator was taken off the entry list (× on the
 * Entry page) — from that day they are not listed or carried forward until added again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('msfl_prod_operator_outputs', 'removed')) {
            Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
                $table->boolean('removed')->default(false)->after('hourly');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('msfl_prod_operator_outputs', 'removed')) {
            \Illuminate\Support\Facades\DB::table('msfl_prod_operator_outputs')->where('removed', true)->delete();
            Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
                $table->dropColumn('removed');
            });
        }
    }
};
