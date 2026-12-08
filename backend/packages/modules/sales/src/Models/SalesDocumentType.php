<?php

namespace Ibiz\Modules\Sales\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesDocumentType extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'alias',
        'is_default',
        'is_system',
        'is_active',
        'reserve_stock',
        'document_template_id',
        'description',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'reserve_stock' => 'boolean',
    ];

    /**
     * Registry key of the numbering type that numbers this document family.
     */
    public function numberingTypeKey(): string
    {
        return 'sales.invoice';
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
