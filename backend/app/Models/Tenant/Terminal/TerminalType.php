<?php

namespace App\Models\Tenant\Terminal;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TerminalType extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }
}
