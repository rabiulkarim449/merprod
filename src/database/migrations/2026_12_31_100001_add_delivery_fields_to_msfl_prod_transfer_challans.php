<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer Challan → Delivery / Return Challan: when Embroidery or Washing is done outside, the paper
 * sent with the pieces (Delivery) and the one they come back with (Return) names the outside factory,
 * the receiver and the vehicle. Their quantities may be less than the entry; the rest goes on another
 * challan, so an entry may now sit on more than one challan (its pieces add up to no more than the entry).
 * Adds columns only (existing challans become kind "transfer"); swaps the unique key for a plain index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_prod_transfer_challans', function (Blueprint $table) {
            if (! Schema::hasColumn('msfl_prod_transfer_challans', 'kind')) {
                $table->string('kind', 10)->default('transfer')->after('transfer'); // transfer | delivery | return
                $table->string('to_name', 150)->nullable()->after('order_po_id');   // outside factory
                $table->string('to_address', 255)->nullable()->after('to_name');
                $table->string('to_contact', 50)->nullable()->after('to_address');
                $table->string('receiver_name', 100)->nullable()->after('to_contact');
                $table->string('receiver_contact', 50)->nullable()->after('receiver_name');
                $table->string('vehicle_no', 50)->nullable()->after('receiver_contact');
            }
        });

        Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
            $table->index(['transfer', 'entry_id'], 'msfl_ptci_transfer_entry_index');
        });
        Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
            $table->dropUnique(['transfer', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
            $table->unique(['transfer', 'entry_id']);
        });
        Schema::table('msfl_prod_transfer_challan_items', function (Blueprint $table) {
            $table->dropIndex('msfl_ptci_transfer_entry_index');
        });
        Schema::table('msfl_prod_transfer_challans', function (Blueprint $table) {
            $table->dropColumn(['kind', 'to_name', 'to_address', 'to_contact', 'receiver_name', 'receiver_contact', 'vehicle_no']);
        });
    }
};
