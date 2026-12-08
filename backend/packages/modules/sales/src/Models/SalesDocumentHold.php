<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A held / suspended / layaway cart (retail plan P1). The cart is stored as a
 * JSON `payload` snapshot (header attributes + line inputs) so it can be
 * resumed or converted to a sales document. `deposit_minor` is integer minor
 * units; a deposit posts DR cash / CR `ADVANCE_FROM_CUSTOMERS` via the kernel.
 */
class SalesDocumentHold extends Model
{
    use CompanyScoped, HasFactory;

    public const STATUS_HELD = 'held';

    public const STATUS_RESUMED = 'resumed';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'company_id',
        'branch_id',
        'fiscal_year_id',
        'company_customer_id',
        'hold_number',
        'status',
        'sales_document_type_id',
        'deposit_minor',
        'pickup_on',
        'payload',
        'sales_document_id',
        'created_by_user_id',
        'notes',
        'converted_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'fiscal_year_id' => 'integer',
        'company_customer_id' => 'integer',
        'sales_document_type_id' => 'integer',
        'deposit_minor' => 'integer',
        'pickup_on' => 'date',
        'payload' => 'array',
        'sales_document_id' => 'integer',
        'converted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_HELD, self::STATUS_RESUMED], true);
    }

    /**
     * The API contract names the customer bridge `customer_id`; the column is
     * `company_customer_id` (database isolation), so map it both ways.
     */
    public function getCustomerIdAttribute(): ?int
    {
        $value = $this->attributes['company_customer_id'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function setCustomerIdAttribute(mixed $value): void
    {
        $this->attributes['company_customer_id'] = $value;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_customer_id');
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
