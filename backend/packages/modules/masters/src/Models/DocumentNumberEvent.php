<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of an issued (or reversed) number. Never updated in place:
 * cancellations and credit notes are new rows referencing the original, which
 * keeps the numbering audit trail intact for CBMS and Annex 5.
 */
class DocumentNumberEvent extends Model
{
    use CompanyScoped;
    use HasFactory;

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_CREDIT_NOTE = 'credit_note';

    public const STATUS_REPRINTED = 'reprinted';

    protected $fillable = [
        'sequence_id',
        'number_value',
        'issue_guard',
        'invoice_number',
        'numbering_type_key',
        'document_type',
        'document_id',
        'status',
        'refund_of',
        'issued_at',
        'device_issued_at',
        'synced_at',
    ];

    protected $casts = [
        'number_value' => 'integer',
        'issued_at' => 'datetime',
        'device_issued_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(DocumentNumberSequence::class, 'sequence_id');
    }
}
