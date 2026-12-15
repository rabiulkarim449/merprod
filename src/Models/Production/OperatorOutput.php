<?php

namespace ME\MerchandisingSfl\Models\Production;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ME\MerchandisingSfl\Models\Line;

/**
 * Operator Production: one operator's (HR employee's — or, negative employee_id, a NewOperator's) day: position (operation), target and output
 * (= Production: a day total, or hour by hour in `hourly` — then output is their sum) and the day's Alter
 * pieces (alter_qty). See Services\OperatorProduction.
 */
class OperatorOutput extends Model
{
    protected $table = 'msfl_prod_operator_outputs';

    protected $fillable = ['entry_date', 'employee_id', 'line_id', 'position', 'target', 'output', 'alter_qty', 'hourly', 'removed', 'remarks', 'created_by', 'updated_by'];

    protected $casts = ['entry_date' => 'date', 'hourly' => 'array', 'target' => 'integer', 'output' => 'integer', 'alter_qty' => 'integer', 'removed' => 'boolean'];

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class)->withTrashed();
    }
}
