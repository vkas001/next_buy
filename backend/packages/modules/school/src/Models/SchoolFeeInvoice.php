<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolFeeInvoice extends Model
{
    use CompanyScoped;

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_UNPAID, self::STATUS_PARTIAL, self::STATUS_PAID, self::STATUS_CANCELLED];

    protected $fillable = [
        'student_id', 'structure_id', 'invoice_no', 'period', 'issued_on',
        'due_on', 'total_minor', 'paid_minor', 'status', 'cancelled_at',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'structure_id' => 'integer',
        'issued_on' => 'date:Y-m-d',
        'due_on' => 'date:Y-m-d',
        'total_minor' => 'integer',
        'paid_minor' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(SchoolFeeStructure::class, 'structure_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(SchoolFeeReceipt::class, 'invoice_id');
    }
}
