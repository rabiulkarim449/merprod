<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator Production: one row per operator (HR employee) per day: the operation they worked
 * (position), the day's target (typed by IE, carried to the next days until changed) and the
 * pieces they made (a day total, or hour by hour in `hourly`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('msfl_prod_operator_outputs')) {
            return;
        }
        Schema::create('msfl_prod_operator_outputs', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->unsignedBigInteger('employee_id'); // hr_employees.id
            $table->unsignedBigInteger('line_id')->nullable(); // msfl_lines.id
            $table->string('position', 150)->nullable();
            $table->unsignedInteger('target')->nullable();
            $table->unsignedInteger('output')->default(0);
            $table->json('hourly')->nullable(); // {"8": 60, "9": 72, ...}
            $table->string('remarks', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['entry_date', 'employee_id'], 'msfl_op_out_day_emp_unique');
            $table->index(['employee_id', 'entry_date'], 'msfl_op_out_emp_day_index');
            $table->index(['line_id', 'entry_date'], 'msfl_op_out_line_day_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('msfl_prod_operator_outputs');
    }
};
