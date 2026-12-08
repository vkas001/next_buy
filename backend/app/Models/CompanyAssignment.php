<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class CompanyAssignment extends Model
{
    /**
     * Lives in the tenant database alongside users/companies.
     */
    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }

    protected $fillable = [
        'user_id',
        'company_id',
        'role_id',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'company_id' => 'integer',
            'role_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
