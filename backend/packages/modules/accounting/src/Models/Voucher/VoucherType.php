<?php

namespace Ibiz\Modules\Accounting\Models\Voucher;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Database\Factories\VoucherTypeFactory;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(VoucherTypeFactory::class)]
class VoucherType extends Model
{
    /** @use HasFactory<VoucherTypeFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'code',
        'affects_inventory',
        'affects_accounting',
        'is_active',
        'document_template_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    /**
     * Registry key of the numbering type that numbers vouchers.
     */
    public function numberingTypeKey(): string
    {
        return 'accounting.voucher';
    }

    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
