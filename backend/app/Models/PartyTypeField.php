<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * Field config for a party type: drives the dynamic form (label/type/options)
 * and the server-side validation of the party `attributes` JSON blob.
 */
class PartyTypeField extends Model
{
    use HasFactory;

    /** Field types the dynamic forms understand. */
    public const TYPES = ['text', 'textarea', 'number', 'money', 'select', 'boolean', 'date', 'email', 'phone'];

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'party_type_id',
        'key',
        'label',
        'type',
        'is_required',
        'options',
        'default',
        'validation',
        'placeholder',
        'help',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'options' => 'array',
        'default' => 'array',
        'validation' => 'array',
    ];

    /**
     * @return BelongsTo<PartyType, $this>
     */
    public function partyType(): BelongsTo
    {
        return $this->belongsTo(PartyType::class);
    }

    /**
     * Allowed option values for a select field.
     *
     * @return array<int, string>
     */
    public function optionValues(): array
    {
        return array_values(array_map(
            static function (array $option): string {
                return (string) ($option['value'] ?? $option['label'] ?? '');
            },
            $this->options ?? []
        ));
    }

    /**
     * Build the Laravel validation rules for this field's value inside the
     * `attributes` payload. Money is integer minor units (paisa/cents).
     *
     * @return array<int, mixed>
     */
    public function validationRules(): array
    {
        $required = $this->is_required ? 'required' : 'nullable';
        $validation = $this->validation ?? [];

        return match ($this->type) {
            'number' => array_merge(
                [$required, 'numeric'],
                isset($validation['min']) ? ['min:'.$validation['min']] : [],
                isset($validation['max']) ? ['max:'.$validation['max']] : [],
            ),
            'money' => array_merge(
                [$required, 'integer', 'min:0'],
                isset($validation['max']) ? ['max:'.$validation['max']] : [],
            ),
            'boolean' => [$required, 'boolean'],
            'date' => [$required, 'date'],
            'email' => [$required, 'email', 'max:255'],
            'phone' => [$required, 'string', 'max:30'],
            'select' => array_merge([$required, 'string'], [Rule::in($this->optionValues())]),
            'textarea' => [$required, 'string', 'max:'.($validation['maxLength'] ?? 2000)],
            default => [$required, 'string', 'max:'.($validation['maxLength'] ?? 255)],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toConfig(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'required' => (bool) $this->is_required,
            'options' => $this->options,
            'default' => $this->default[0] ?? null,
            'placeholder' => $this->placeholder,
            'help' => $this->help,
        ];
    }
}
