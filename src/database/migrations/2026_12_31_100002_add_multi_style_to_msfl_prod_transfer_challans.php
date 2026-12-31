<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery / Return Challan with more than one style: each row (item) now keeps its own style (PO),
 * the challan's order_po_id is set only when it holds one style, and extra lines (e.g. an original
 * sample) can be added to the paper. Existing rows get their challan's style.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_prod_transfer_challans', function (Blueprint $table) {
            $table->unsignedBigInteger('order_po_id')->nullable()->change();
            if (! Schema::hasColumn('msfl_prod_transfer_challans', 'extra_lines')) {
                $table->json('extra_lines')->nullable()->after('vehicle_no'); // [{description, qty, remarks}] — paper only
            }
        });

        if (! Schema::hasColumn('msfl_prod_transfer_challan_items', 'order_po_id')) {
            Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
                $table->unsignedBigInteger('order_po_id')->nullable()->index()->after('transfer_challan_id');
            });
        }

        DB::table('msfl_prod_transfer_challan_items as i')
            ->join('msfl_prod_transfer_challans as c', 'c.id', '=', 'i.transfer_challan_id')
            ->whereNull('i.order_po_id')
            ->update(['i.order_po_id' => DB::raw('c.order_po_id')]);
    }

    public function down(): void
    {
        Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
            $table->dropIndex(['order_po_id']);
            $table->dropColumn('order_po_id');
        });
        Schema::table('msfl_prod_transfer_challans', function (Blueprint $table) {
            $table->dropColumn('extra_lines');
        });
    }
};
