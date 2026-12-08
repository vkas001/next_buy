<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Session ↔ sales-document pivot. One row per posted POS sale recorded against
 * a terminal session; the unique index on `sales_document_id` is the
 * idempotency guard that prevents double-counting on a retry.
 */
class TerminalSessionSale extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'terminal_session_id',
        'sales_document_id',
        'company_id',
        'branch_id',
        'document_number',
        'payment_type',
        'total_amount',
        'cash_amount',
        'card_amount',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'total_amount' => 'integer',
        'cash_amount' => 'integer',
        'card_amount' => 'integer',
    ];

    public function terminalSession(): BelongsTo
    {
        return $this->belongsTo(TerminalSession::class);
    }

    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }
}
