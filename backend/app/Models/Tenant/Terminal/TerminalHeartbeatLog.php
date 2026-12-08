<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalHeartbeatLog extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'terminal_id',
        'status',
        'cpu_usage',
        'memory_usage',
        'disk_usage',
        'battery_level',
        'ip_address',
        'additional_data',
        'logged_at',
    ];

    protected $casts = [
        'cpu_usage' => 'decimal:2',
        'memory_usage' => 'decimal:2',
        'disk_usage' => 'decimal:2',
        'battery_level' => 'decimal:2',
        'additional_data' => 'array',
        'logged_at' => 'datetime',
    ];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }
}
