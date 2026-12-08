<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a KOT. `order_line_id` is a soft reference; the name is snapshot.
 */
class CafeTicketItem extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'ticket_id',
        'order_line_id',
        'name',
        'quantity',
        'notes',
    ];

    protected $casts = [
        'ticket_id' => 'integer',
        'order_line_id' => 'integer',
        'quantity' => 'decimal:3',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(CafeTicket::class, 'ticket_id');
    }
}
