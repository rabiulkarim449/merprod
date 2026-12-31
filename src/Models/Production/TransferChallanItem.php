<?php

namespace ME\MerchandisingSfl\Models\Production;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Size;

/** One row of a Transfer Challan: a copy of one entry (date / hour, size, line, part, pcs) when the challan was made. */
class TransferChallanItem extends Model
{
    protected $table = 'msfl_prod_transfer_challan_items';

    protected $fillable = ['transfer_challan_id', 'order_po_id', 'transfer', 'entry_id', 'entry_date', 'hour_slot', 'size_id', 'line_id', 'part_name', 'qty', 'remarks'];

    protected $casts = ['entry_date' => 'date'];

    public function challan(): BelongsTo
    {
        return $this->belongsTo(TransferChallan::class, 'transfer_challan_id');
    }

    /** The style (PO) of this row: a Delivery / Return Challan may hold more than one. */
    public function orderPo(): BelongsTo
    {
        return $this->belongsTo(OrderPo::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class)->withTrashed();
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class)->withTrashed();
    }
}
