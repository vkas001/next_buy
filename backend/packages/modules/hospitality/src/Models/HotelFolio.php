<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A guest folio — the running bill for a stay.
 *
 * The guest party profile, the originating reservation and the posted sales
 * document are SOFT references (no cross-module FK): `guest_party_profile_id`
 * points at the shared party master, `reservation_id` at the appointments
 * capability (D11) and `sales_document_id` at a sales-module document created
 * by `FolioService::postToInvoice()`. Charges live in `hotel_folio_lines`;
 * `total_minor` is recomputed from them when the folio is closed.
 */
class HotelFolio extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_CLOSED,
    ];

    protected $fillable = [
        'guest_party_profile_id',
        'reservation_id',
        'room_id',
        'folio_no',
        'opened_at',
        'closed_at',
        'status',
        'total_minor',
        'sales_document_id',
    ];

    protected $casts = [
        'guest_party_profile_id' => 'integer',
        'reservation_id' => 'integer',
        'room_id' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'total_minor' => 'integer',
        'sales_document_id' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(HotelFolioLine::class, 'folio_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
