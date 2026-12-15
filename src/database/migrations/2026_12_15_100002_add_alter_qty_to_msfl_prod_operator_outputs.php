<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator Production: the day's Alter pieces next to the Production (output). Shown on its own —
 * Achievement % stays Production ÷ Target. Older days have none (null).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('msfl_prod_operator_outputs', 'alter_qty')) {
            Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
                $table->unsignedInteger('alter_qty')->nullable()->after('output');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('msfl_prod_operator_outputs', 'alter_qty')) {
            Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
                $table->dropColumn('alter_qty');
            });
        }
    }
};
