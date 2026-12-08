<?php

namespace App\Models\Tenant\Terminal;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TerminalSession extends Model
{
    use CompanyScoped, HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_TERMINATED = 'terminated';

    /**
     * Statuses that keep a terminal occupied — a new session may not be opened
     * on a terminal while any of these is present (design §3.0).
     *
     * @var array<int, string>
     */
    public const NON_CLOSED_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'fiscal_year_id',
        'terminal_id',
        'session_number',
        'started_at',
        'ended_at',
        'status',
        'token',
        'started_by',
        'ended_by',
        'opening_cash_amount',
        'closing_cash_amount',
        'expected_cash_amount',
        'cash_difference',
        'total_sales',
        'total_cash_sales',
        'total_card_sales',
        'total_invoices',
        'opening_notes',
        'closing_notes',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'fiscal_year_id' => 'integer',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'opening_cash_amount' => 'integer',
        'closing_cash_amount' => 'integer',
        'expected_cash_amount' => 'integer',
        'cash_difference' => 'integer',
        'total_sales' => 'integer',
        'total_cash_sales' => 'integer',
        'total_card_sales' => 'integer',
        'total_invoices' => 'integer',
    ];

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * A session that still occupies its terminal (open / active / suspended).
     */
    public function isNonClosed(): bool
    {
        return in_array($this->status, self::NON_CLOSED_STATUSES, true);
    }

    public function canBeClosed(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_ACTIVE], true);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function salesDocuments(): BelongsToMany
    {
        return $this->belongsToMany(SalesDocument::class, 'terminal_session_sales')
            ->withTimestamps();
    }

    public function sales(): HasMany
    {
        return $this->hasMany(TerminalSessionSale::class);
    }

    public function cashCounts(): HasMany
    {
        return $this->hasMany(TerminalSessionCashCount::class);
    }

    public function paymentCounts(): HasMany
    {
        return $this->hasMany(TerminalSessionPaymentCount::class);
    }

    public function getComputedClosingAmount(): float
    {
        return $this->cashCounts->sum(fn ($count) => $count->quantity * $count->cashDenomination->value);
    }

    public function getExpectedAmountByCategory(string $category): float
    {
        return $this->salesDocuments()
            ->join('sales_document_payments', 'sales_documents.id', '=', 'sales_document_payments.sales_document_id')
            ->join('payment_methods', 'sales_document_payments.payment_method_id', '=', 'payment_methods.id')
            ->where('payment_methods.category', $category)
            ->sum('sales_document_payments.amount');
    }
}
