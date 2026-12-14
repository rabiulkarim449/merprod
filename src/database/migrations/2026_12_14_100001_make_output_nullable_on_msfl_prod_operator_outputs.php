<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator Production: a row without output keeps only the operator's line / position / target
 * for the next days (set on the Entry page before any piece is counted) — output NULL = not production.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
            $table->unsignedInteger('output')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('msfl_prod_operator_outputs')->whereNull('output')->delete();
        Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
            $table->unsignedInteger('output')->default(0)->change();
        });
    }
};
