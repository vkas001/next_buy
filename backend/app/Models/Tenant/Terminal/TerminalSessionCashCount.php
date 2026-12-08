<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalSessionCashCount extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'terminal_session_id',
        'cash_denomination_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function terminalSession(): BelongsTo
    {
        return $this->belongsTo(TerminalSession::class);
    }

    public function cashDenomination(): BelongsTo
    {
        return $this->belongsTo(CashDenomination::class);
    }
}
