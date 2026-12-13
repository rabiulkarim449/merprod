<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Line Setup fields shown on the Hourly Sewing Production dashboard: Line Chief, Supervisor
 * (were typed on the dashboard per day) and the line's standing Recovery Action / Owner-due.
 * The names last typed on the dashboard are carried over, so nothing has to be entered again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('msfl_lines', function (Blueprint $table) {
            $table->string('line_chief', 100)->nullable()->after('efficiency_percent');
            $table->string('supervisor', 100)->nullable()->after('line_chief');
            $table->string('recovery_action', 255)->nullable()->after('supervisor');
            $table->string('owner_due', 100)->nullable()->after('recovery_action');
        });

        if (! Schema::hasTable('msfl_report_inputs')) {
            return;
        }
        // Dashboard line rows look like "d:YYYY-MM-DD|l:<line id>": the newest one per line + field wins.
        $typed = DB::table('msfl_report_inputs')->where('report', 'hourly_sewing_board')
            ->whereIn('field', ['line_chief', 'supervisor'])->where('row_key', 'not like', '%|p:%')
            ->orderByDesc('row_key')->get(['row_key', 'field', 'value']);
        $done = [];
        foreach ($typed as $row) {
            $lineId = (int) substr($row->row_key, strrpos($row->row_key, ':') + 1);
            if ($lineId && ! isset($done[$lineId][$row->field]) && filled($row->value)) {
                DB::table('msfl_lines')->where('id', $lineId)->whereNull($row->field)->update([$row->field => $row->value]);
                $done[$lineId][$row->field] = true;
            }
        }
    }

    public function down(): void
    {
        Schema::table('msfl_lines', function (Blueprint $table) {
            $table->dropColumn(['line_chief', 'supervisor', 'recovery_action', 'owner_due']);
        });
    }
};
