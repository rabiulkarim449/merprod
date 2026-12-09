<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Extra cutting % (allowance) entered on the cutting form: each size may be cut up to ceil(order qty × (1 + %)). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_prod_cuttings', function (Blueprint $table) {
            $table->decimal('extra_cut_percent', 5, 2)->nullable()->after('bundle_size');
        });
    }

    public function down(): void
    {
        Schema::table('msfl_prod_cuttings', function (Blueprint $table) {
            $table->dropColumn('extra_cut_percent');
        });
    }
};
