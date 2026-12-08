<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalSessionPaymentCount extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'terminal_session_id',
        'payment_method_id',
        'counted_amount',
    ];

    protected $casts = [
        'counted_amount' => 'integer',
    ];

    public function terminalSession(): BelongsTo
    {
        return $this->belongsTo(TerminalSession::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
