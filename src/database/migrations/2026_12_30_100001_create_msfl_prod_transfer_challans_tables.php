<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production → Transfer Challan: the paper that goes with pieces handed from one section to the
 * next (Cutting → Embroidery / Sewing, Sewing → Washing / Finishing …). Made from entries already
 * saved; each challan keeps a copy of its rows, so a later edit of an entry doesn't change a
 * challan already given. New tables only — no existing table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('msfl_prod_transfer_challans')) {
            Schema::create('msfl_prod_transfer_challans', function (Blueprint $table) {
                $table->id();
                $table->string('challan_no', 30)->unique();
                $table->string('transfer', 40)->index(); // TransferChallans::TYPES key
                $table->date('challan_date')->index();
                $table->unsignedBigInteger('order_po_id')->index();
                $table->string('remarks', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('msfl_prod_transfer_challan_items')) {
            Schema::create('msfl_prod_transfer_challan_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('transfer_challan_id')->index();
                $table->string('transfer', 40);
                $table->unsignedBigInteger('entry_id');
                // Copy of the entry's row when the challan was made.
                $table->date('entry_date');
                $table->unsignedTinyInteger('hour_slot')->nullable();
                $table->unsignedBigInteger('size_id')->nullable();
                $table->unsignedBigInteger('line_id')->nullable();
                $table->string('part_name', 100)->nullable();
                $table->unsignedInteger('qty')->default(0);
                $table->string('remarks', 255)->nullable();
                $table->timestamps();
                // An entry's pieces go on one challan of a transfer only (deleting the challan frees them).
                $table->unique(['transfer', 'entry_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('msfl_prod_transfer_challan_items');
        Schema::dropIfExists('msfl_prod_transfer_challans');
    }
};
