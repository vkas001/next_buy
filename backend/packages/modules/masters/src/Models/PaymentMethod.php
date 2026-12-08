<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Database\Factories\PaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UseFactory(PaymentMethodFactory::class)]
class PaymentMethod extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes;

    const CATEGORY_CASH = 'cash';

    const CATEGORY_CARD = 'card';

    const CATEGORY_BANK = 'bank';

    const CATEGORY_ONLINE = 'online';

    const CATEGORY_CREDIT = 'credit';

    const CATEGORY_OTHER = 'other';

    /**
     * Canonical payment methods seeded for every company. Single source of
     * truth shared by masters PaymentMethodSeeder (provisioning) and
     * CompanyAccountingBootstrapService (company-create path).
     *
     * @var array<int, array{name: string, code: string, category: string}>
     */
    public const SEEDED_METHODS = [
        ['name' => 'Cash', 'code' => 'cash', 'category' => self::CATEGORY_CASH],
        ['name' => 'Credit Card', 'code' => 'card', 'category' => self::CATEGORY_CARD],
        ['name' => 'Cheque', 'code' => 'cheque', 'category' => self::CATEGORY_BANK],
        ['name' => 'QR / Online Payment', 'code' => 'online', 'category' => self::CATEGORY_ONLINE],
        ['name' => 'Credit', 'code' => 'credit', 'category' => self::CATEGORY_CREDIT],
    ];

    protected $fillable = [
        'company_account_id',
        'name',
        'code',
        'category',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function companyAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_account_id');
    }

    public function isCash(): bool
    {
        return $this->category === self::CATEGORY_CASH;
    }

    public function isCard(): bool
    {
        return $this->category === self::CATEGORY_CARD;
    }
}
