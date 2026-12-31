<?php

namespace ME\MerchandisingSfl\Models\Production;

use App\Models\User;
use App\Traits\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Services\TransferChallans;

/**
 * Production → Transfer Challan: pieces handed from one section to the next (see TransferChallans).
 * Its rows are a copy of the entries it was made from (items).
 */
class TransferChallan extends Model
{
    use \ME\MerchandisingSfl\Models\Concerns\BuyerScoped;

    /** Report pages: how this row reaches its buyer (see BuyerVisibility). */
    public const BUYER_VIA = ['po', 'order_po_id'];

    use HasAudit;
    use SoftDeletes;

    protected $table = 'msfl_prod_transfer_challans';

    protected $fillable = [
        'challan_no', 'transfer', 'kind', 'challan_date', 'order_po_id',
        'to_name', 'to_address', 'to_contact', 'receiver_name', 'receiver_contact', 'vehicle_no', 'extra_lines',
        'remarks', 'created_by',
    ];

    /** kind => [title, number prefix]: transfer (in-house), delivery / return (Embroidery or Washing outside). */
    public const KINDS = [
        'transfer' => ['Transfer Challan', 'TC'],
        'delivery' => ['Delivery Challan', 'DC'],
        'return' => ['Return Challan', 'RC'],
    ];

    protected $casts = ['challan_date' => 'date', 'extra_lines' => 'array'];

    public function orderPo(): BelongsTo
    {
        return $this->belongsTo(OrderPo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferChallanItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The transfer's settings row (from, to, hourly …). */
    public function type(): array
    {
        return TransferChallans::TYPES[$this->transfer] ?? ['from' => '?', 'to' => '?', 'hourly' => false];
    }

    public function title(): string
    {
        return self::KINDS[$this->kind ?? 'transfer'][0] ?? 'Transfer Challan';
    }

    /** Delivery / Return challan of an outside factory (not an in-house transfer). */
    public function isOutsidePaper(): bool
    {
        return in_array($this->kind, ['delivery', 'return'], true);
    }

    public function isHourly(): bool
    {
        return (bool) ($this->type()['hourly'] ?? false);
    }

    /**
     * Next Challan No for a date: prefix (TC / DC / RC, see KINDS) + ddmmyy + 3-digit serial, e.g.
     * TC301226001. One series per prefix; restarts each day. Deleted challans keep their number.
     */
    public static function nextNo(\DateTimeInterface $date, string $kind = 'transfer'): string
    {
        $prefix = (self::KINDS[$kind][1] ?? 'TC') . $date->format('dmy');
        $last = static::withTrashed()->where('challan_no', 'like', $prefix . '%')->orderByDesc('challan_no')->value('challan_no');

        return $prefix . str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 3, '0', STR_PAD_LEFT);
    }
}
