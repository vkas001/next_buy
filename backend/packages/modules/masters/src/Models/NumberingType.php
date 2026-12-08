<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catalog of numberable document families, synced from each module's
 * `payloads/numbering.yaml`. The kernel never hardcodes a document type — a new
 * module only ships a manifest entry.
 */
class NumberingType extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected $fillable = [
        'key',
        'label',
        'module_key',
        'model',
        'scopes',
        'series',
        'required',
        'default_format',
        'default_padding',
        'reset_period',
        'is_active',
    ];

    protected $casts = [
        'scopes' => 'array',
        'series' => 'array',
        'required' => 'boolean',
        'is_active' => 'boolean',
        'default_padding' => 'integer',
    ];

    public function sequences(): HasMany
    {
        return $this->hasMany(DocumentNumberSequence::class);
    }

    /**
     * Declared scope dimensions (e.g. ['branch', 'terminal', 'fiscal_year']).
     *
     * @return array<int, string>
     */
    public function scopeDimensions(): array
    {
        return array_values((array) ($this->scopes ?? []));
    }

    /**
     * Allowed series discriminators with their labels.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function seriesDefinitions(): array
    {
        $series = [];

        foreach ((array) ($this->series ?? []) as $entry) {
            if (is_string($entry)) {
                $series[] = ['key' => $entry, 'label' => $entry];

                continue;
            }

            if (is_array($entry) && isset($entry['key'])) {
                $series[] = [
                    'key' => (string) $entry['key'],
                    'label' => (string) ($entry['label'] ?? $entry['key']),
                ];
            }
        }

        return $series;
    }
}
