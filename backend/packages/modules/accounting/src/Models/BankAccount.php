<?php

namespace Ibiz\Modules\Accounting\Models;

use App\Traits\TenantScoped;
use Database\Factories\Tenant\Accounting\BankAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankAccount extends Model
{
    /** @use HasFactory<BankAccountFactory> */
    use HasFactory, TenantScoped;

    /**
     * Bank accounts belong to a tenant-shared ledger account and live in the
     * tenant database; pin the connection so morph eager loads never inherit a
     * company connection.
     */
    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }

    protected static function booted(): void
    {
        static::deleting(function () {
            abort(409, 'Bank account records cannot be deleted. Deactivate the bank account instead.');
        });
    }

    protected $fillable = [
        'bankable_id',
        'bankable_type',
        'bank_name',
        'account_number',
        'account_holder_name',
        'bank_code',
        'branch_name',
        'swift_code',
        'routing_number',
        'account_type',
        'opening_balance',
        'opening_balance_date',
        'description',
        'is_default',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'opening_balance' => 'integer',
        'opening_balance_date' => 'date',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Bank account belongs to an account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bankable_id');
    }

    public function bankable()
    {
        return $this->morphTo();
    }

    /**
     * Scope for active bank accounts
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
