<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Operator Production: the Process Name list picked on the Entry page (Settings → Process List). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('msfl_prod_processes')) {
            Schema::create('msfl_prod_processes', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('msfl_prod_processes');
    }
};
