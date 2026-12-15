<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator Production: operators not entered in HR yet ("New" on the Entry page / report).
 * Their days are kept in msfl_prod_operator_outputs with employee_id = −(this id), so employee_id
 * becomes signed. "Link to HR" later moves those days to the real HR employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('msfl_prod_new_operators')) {
            Schema::create('msfl_prod_new_operators', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->unsignedBigInteger('linked_employee_id')->nullable()->index(); // hr_employees.id once linked
                $table->timestamp('linked_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
        Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
            // hr_employees.id, or −msfl_prod_new_operators.id (an operator not in HR yet).
            $table->bigInteger('employee_id')->change();
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('msfl_prod_operator_outputs')->where('employee_id', '<', 0)->delete();
        Schema::table('msfl_prod_operator_outputs', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id')->change();
        });
        Schema::dropIfExists('msfl_prod_new_operators');
    }
};
