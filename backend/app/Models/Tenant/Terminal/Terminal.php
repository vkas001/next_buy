<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Terminal extends Model
{
    use CompanyScoped, HasFactory;

    /**
     * `company_id` is intentionally NOT fillable: terminals live in the company
     * database (CompanyScoped), so company isolation is by connection, not by a
     * column predicate. The column exists for backwards compatibility only.
     */
    protected $fillable = [
        'branch_id',
        'terminal_type_id',
        'terminal_code',
        'name',
        'serial_number',
        'mac_address',
        'ip_address',
        'status',
        'is_active',
        'default_company_account_id',
        'document_template_id',
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'terminal_type_id' => 'integer',
        'default_company_account_id' => 'integer',
        'document_template_id' => 'integer',
        'last_heartbeat_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function terminalType(): BelongsTo
    {
        return $this->belongsTo(TerminalType::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TerminalSession::class);
    }

    public function heartbeatLogs(): HasMany
    {
        return $this->hasMany(TerminalHeartbeatLog::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(TerminalPrintJob::class);
    }

    /**
     * Resolves to the company-tier `company_accounts` row, not the tenant-tier
     * `accounts` row: the FK on `terminals.default_company_account_id` targets
     * `company_accounts`.
     */
    public function defaultAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'default_company_account_id');
    }

    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class);
    }
}
