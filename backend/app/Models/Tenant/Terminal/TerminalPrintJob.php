<?php

namespace App\Models\Tenant\Terminal;

use App\Models\User;
use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalPrintJob extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'terminal_id',
        'job_type',
        'idempotency_key',
        'content',
        'status',
        'priority',
        'pages',
        'attempts',
        'error_message',
        'queued_at',
        'printed_at',
        'failed_at',
        'created_by',
    ];

    protected $casts = [
        'priority' => 'integer',
        'pages' => 'integer',
        'attempts' => 'integer',
        'queued_at' => 'datetime',
        'printed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
