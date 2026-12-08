<?php

declare(strict_types=1);

namespace App\Services\Parties;

use App\Models\PartyType;
use App\Models\PartyTypeField;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * Reads the central party-type catalog for a company category and turns the
 * per-type field config into server-side validation for the party `attributes`
 * JSON blob. The kernel stays category-agnostic: only composition + vocabulary
 * vary, never business logic.
 */
class PartyTypeCatalog
{
    /**
     * Party types usable by a category (universal `*` + the category's own),
     * each with its active field config attached.
     *
     * @return Collection<int, PartyType>
     */
    public function forCategory(?string $categoryKey): Collection
    {
        return PartyType::query()
            ->forCategory($categoryKey)
            ->with(['fields' => fn ($q) => $q->where('is_active', true)])
            ->get();
    }

    public function find(?string $categoryKey, string $typeKey): ?PartyType
    {
        return $this->forCategory($categoryKey)
            ->firstWhere('key', $typeKey);
    }

    /**
     * Allowed `party_type` values for a category.
     *
     * @return array<int, string>
     */
    public function allowedKeys(?string $categoryKey): array
    {
        return $this->forCategory($categoryKey)
            ->pluck('key')
            ->all();
    }

    /**
     * Validation rules for the `attributes` payload of a given party type.
     *
     * @return array<string, mixed>
     */
    public function attributeRules(?string $categoryKey, ?string $typeKey): array
    {
        if ($typeKey === null || $typeKey === '') {
            return [];
        }

        $type = $this->find($categoryKey, $typeKey);

        if (! $type) {
            return [];
        }

        $rules = [];
        foreach ($type->fields as $field) {
            $rules['attributes.'.$field->key] = $field->validationRules();
        }

        return $rules;
    }

    /**
     * Validate the payload against the type's field config and return only the
     * configured keys (unknown keys are dropped, not stored).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function validateAttributes(?string $categoryKey, ?string $typeKey, array $attributes): array
    {
        $type = $typeKey ? $this->find($categoryKey, $typeKey) : null;

        if (! $type) {
            return [];
        }

        $rules = [];
        foreach ($type->fields as $field) {
            $rules[$field->key] = $field->validationRules();
        }

        $validated = Validator::make($attributes, $rules)->validate();

        // Keep only configured keys, preserving configured defaults for blanks.
        $clean = [];
        foreach ($type->fields as $field) {
            if (array_key_exists($field->key, $validated)) {
                $clean[$field->key] = $validated[$field->key];
            }
        }

        return $clean;
    }

    /**
     * The vocabulary payload the UI renders dynamic party screens from.
     *
     * @return array<int, array<string, mixed>>
     */
    public function vocabulary(?string $categoryKey): array
    {
        return $this->forCategory($categoryKey)
            ->map(fn (PartyType $type): array => [
                'key' => $type->key,
                'label' => $type->label,
                'plural' => $type->plural,
                'fields' => $type->fields
                    ->map(fn (PartyTypeField $field): array => $field->toConfig())
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }
}
