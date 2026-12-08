<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseType extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'alias',
        'print_name',
        'code',
        'purchase_nature',
        'tax_mode',
        'default_tax_category_id',
        'default_company_account_id',
        'supplier_account_group_id',
        'inventory_effect',
        'accounting_effect',
        'bill_sundry_enabled',
        'tds_applicable',
        'excise_applicable',
        'vat_claimable',
        'reverse_charge_applicable',
        'allow_item_entry',
        'allow_service_entry',
        'allow_expense_entry',
        'require_supplier_invoice_no',
        'require_customs_document',
        'require_pan_vat_no',
        'affect_costing',
        'is_default',
        'is_system',
        'is_active',
        'description',
        'document_template_id',
    ];

    protected $casts = [
        'inventory_effect' => 'boolean',
        'accounting_effect' => 'boolean',
        'bill_sundry_enabled' => 'boolean',
        'tds_applicable' => 'boolean',
        'excise_applicable' => 'boolean',
        'vat_claimable' => 'boolean',
        'reverse_charge_applicable' => 'boolean',
        'allow_item_entry' => 'boolean',
        'allow_service_entry' => 'boolean',
        'allow_expense_entry' => 'boolean',
        'require_supplier_invoice_no' => 'boolean',
        'require_customs_document' => 'boolean',
        'require_pan_vat_no' => 'boolean',
        'affect_costing' => 'boolean',
        'is_default' => 'boolean',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function defaultTaxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class, 'default_tax_category_id');
    }

    public function defaultAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'default_company_account_id');
    }

    public function supplierAccountGroup(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class, 'supplier_account_group_id');
    }

    /**
     * Registry key of the numbering type that numbers purchase bills.
     */
    public function numberingTypeKey(): string
    {
        return 'purchase.bill';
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
