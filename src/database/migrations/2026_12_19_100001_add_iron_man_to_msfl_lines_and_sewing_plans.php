<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Iron Man next to Operators / Helpers: on the line set-up (Planning → Setup → Lines) and the day's
 * sewing plan (Hourly Output). Man Power = operators + helpers + iron man. Older rows have 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['msfl_lines', 'msfl_prod_sewing_plans'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'iron_man')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->unsignedSmallInteger('iron_man')->default(0)->after('helpers');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['msfl_lines', 'msfl_prod_sewing_plans'] as $t) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, 'iron_man')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->dropColumn('iron_man');
                });
            }
        }
    }
};
