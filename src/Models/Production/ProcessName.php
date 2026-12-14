<?php

namespace ME\MerchandisingSfl\Models\Production;

use Illuminate\Database\Eloquent\Model;

/** Operator Production: one Process Name of the list picked on the Entry page (stored as text on the day's row). */
class ProcessName extends Model
{
    protected $table = 'msfl_prod_processes';

    protected $fillable = ['name', 'created_by', 'updated_by'];
}
