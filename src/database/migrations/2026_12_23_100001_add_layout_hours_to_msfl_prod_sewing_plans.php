<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Layout on the Hourly Output: the hour slots of the line's day (on this PO) when the line was
 * being laid out for the style — shown as "Layout Running" and left out of target / efficiency.
 * A list of start hours, e.g. [8, 9]; null = none.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('msfl_prod_sewing_plans') && ! Schema::hasColumn('msfl_prod_sewing_plans', 'layout_hours')) {
            Schema::table('msfl_prod_sewing_plans', function (Blueprint $table) {
                $table->json('layout_hours')->nullable()->after('iron_man');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('msfl_prod_sewing_plans') && Schema::hasColumn('msfl_prod_sewing_plans', 'layout_hours')) {
            Schema::table('msfl_prod_sewing_plans', function (Blueprint $table) {
                $table->dropColumn('layout_hours');
            });
        }
    }
};
