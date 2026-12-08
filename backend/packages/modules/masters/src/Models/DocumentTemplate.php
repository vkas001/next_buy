<?php

namespace Ibiz\Modules\Masters\Models;

use App\Models\Tenant\Terminal\Terminal;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentTemplate extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'is_default',
        'config',
        'header_template',
        'body_template',
        'footer_template',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'config' => 'json',
    ];

    protected $appends = ['used_by'];

    public function salesDocumentTypes(): HasMany
    {
        return $this->hasMany(SalesDocumentType::class, 'document_template_id');
    }

    public function voucherTypes(): HasMany
    {
        return $this->hasMany(VoucherType::class, 'document_template_id');
    }

    public function purchaseTypes(): HasMany
    {
        return $this->hasMany(PurchaseType::class, 'document_template_id');
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class, 'document_template_id');
    }

    public function getUsedByAttribute(): array
    {
        $usedBy = [];

        if ($this->relationLoaded('salesDocumentTypes')) {
            foreach ($this->salesDocumentTypes as $sdt) {
                $usedBy[] = ['type' => 'sales_document_type', 'id' => $sdt->id, 'name' => $sdt->name, 'code' => $sdt->code];
            }
        }

        if ($this->relationLoaded('voucherTypes')) {
            foreach ($this->voucherTypes as $vt) {
                $usedBy[] = ['type' => 'voucher_type', 'id' => $vt->id, 'name' => $vt->name, 'code' => $vt->code];
            }
        }

        if ($this->relationLoaded('purchaseTypes')) {
            foreach ($this->purchaseTypes as $pt) {
                $usedBy[] = ['type' => 'purchase_type', 'id' => $pt->id, 'name' => $pt->name, 'code' => $pt->code];
            }
        }

        if ($this->relationLoaded('terminals')) {
            foreach ($this->terminals as $term) {
                $usedBy[] = ['type' => 'terminal', 'id' => $term->id, 'name' => $term->name, 'code' => ''];
            }
        }

        return $usedBy;
    }
}
