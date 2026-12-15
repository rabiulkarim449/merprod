<?php

namespace ME\MerchandisingSfl\Models\Production;

use Illuminate\Database\Eloquent\Model;

/**
 * Operator Production: an operator not entered in HR yet (ID shows "New"). Their days are kept with
 * employee_id = −id (see key()); "Link to HR" moves them to the HR employee (linked_employee_id).
 */
class NewOperator extends Model
{
    protected $table = 'msfl_prod_new_operators';

    protected $fillable = ['name', 'linked_employee_id', 'linked_at', 'created_by', 'updated_by'];

    protected $casts = ['linked_at' => 'datetime'];

    /** The operator key used in msfl_prod_operator_outputs.employee_id (negative). */
    public function key(): int
    {
        return -$this->id;
    }

    public static function idFromKey(int $key): ?int
    {
        return $key < 0 ? -$key : null;
    }
}
