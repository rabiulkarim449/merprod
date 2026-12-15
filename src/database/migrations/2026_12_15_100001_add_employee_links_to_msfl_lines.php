<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Line Setup: Line Chief / Supervisor picked from HR employees (name + photo come from HR).
 * No foreign key on purpose — deleting an employee must not touch the line.
 * The names typed so far are matched to HR once: an exact (case-insensitive) name that only one
 * active employee has is linked; anything else stays as the typed name until picked on Edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('msfl_lines', 'line_chief_employee_id')) {
                $table->unsignedBigInteger('line_chief_employee_id')->nullable()->after('line_chief')->index();
            }
            if (! Schema::hasColumn('msfl_lines', 'supervisor_employee_id')) {
                $table->unsignedBigInteger('supervisor_employee_id')->nullable()->after('supervisor')->index();
            }
        });

        if (! Schema::hasTable('hr_employees')) {
            return;
        }
        foreach (DB::table('msfl_lines')->get(['id', 'line_chief', 'supervisor', 'line_chief_employee_id', 'supervisor_employee_id']) as $line) {
            foreach (['line_chief', 'supervisor'] as $field) {
                $name = trim((string) $line->{$field});
                if ($name === '' || $line->{$field . '_employee_id'}) {
                    continue;
                }
                $ids = DB::table('hr_employees')->where('status', 1)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->limit(2)->pluck('id');
                if ($ids->count() === 1) {
                    DB::table('msfl_lines')->where('id', $line->id)->update([$field . '_employee_id' => $ids->first()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('msfl_lines', function (Blueprint $table) {
            $table->dropColumn(['line_chief_employee_id', 'supervisor_employee_id']);
        });
    }
};
