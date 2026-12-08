<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pivot controlling which modules are available per industry category.
 *
 * Lives in the central DB, references app_modules (central) and
 * company_categories.key (tenant DB). A module with NO row here is
 * considered universal — available for every category.
 */
class ModuleCategory extends Model
{
    use HasFactory;

    /**
     * The central connection from tenancy config — resolves to the shared
     * central DB (mysql/mariadb in production, sqlite in tests).
     */
    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'app_module_id',
        'category_key',
        'default_in_category',
    ];

    protected $casts = [
        'default_in_category' => 'boolean',
    ];

    public function module()
    {
        return $this->belongsTo(AppModule::class, 'app_module_id');
    }
}
