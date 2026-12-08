<?php

namespace Ibiz\Modules\Billing\Models;

use App\Models\Tenant\Foundation\Attribute;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class BillSundryType extends Model
{
    use CompanyScoped;
    use HasFactory;

    public function preservesExplicitNullBranchId(): bool
    {
        return true;
    }

    protected $fillable = [
        'name',
        'alias',
        'calc_type',
        'apply_on',
        'nature',
        'default_rate',
        'account_id',
        'affects_tax_summary',
        'sort_order',
        'is_active',
        'description',
    ];

    protected $casts = [
        'default_rate' => 'decimal:3',
        'affects_tax_summary' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function attributes(): MorphMany
    {
        return $this->morphMany(Attribute::class, 'attributable');
    }
}
