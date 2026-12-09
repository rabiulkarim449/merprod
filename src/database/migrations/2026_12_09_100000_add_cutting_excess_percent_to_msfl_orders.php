<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-order cutting allowance: how many % above each size's order qty may be cut (null = config default). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_orders', function (Blueprint $table) {
            $table->decimal('cutting_excess_percent', 5, 2)->nullable()->after('is_quick_entry');
        });
    }

    public function down(): void
    {
        Schema::table('msfl_orders', function (Blueprint $table) {
            $table->dropColumn('cutting_excess_percent');
        });
    }
};
