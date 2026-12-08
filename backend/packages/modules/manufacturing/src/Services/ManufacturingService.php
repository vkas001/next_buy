<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Services;

use Ibiz\Modules\Manufacturing\Models\MfgBom;
use Ibiz\Modules\Manufacturing\Models\MfgBomLine;
use Ibiz\Modules\Manufacturing\Models\MfgProductionOrder;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bill-of-materials + production order engine.
 *
 * Every write runs inside a transaction. The production order status machine
 * is server-enforced and idempotent; over-production beyond a small tolerance
 * is rejected.
 */
class ManufacturingService
{
    /**
     * Absolute quantity tolerance (decimal 3 scale) allowed past the planned
     * quantity before recording production is rejected.
     */
    public const OVER_PRODUCTION_TOLERANCE = 0.001;

    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * Create a bill of materials with its nested component lines.
     *
     * @param  array<string, mixed>  $data
     */
    public function createBom(array $data): MfgBom
    {
        return DB::transaction(function () use ($data): MfgBom {
            $lines = (array) ($data['lines'] ?? []);
            unset($data['lines']);

            $data['output_quantity'] = $data['output_quantity'] ?? 1;
            $data['is_active'] = $data['is_active'] ?? true;

            $bom = MfgBom::query()->create($data);
            $this->replaceLines($bom, $lines);

            return $bom->load('lines');
        });
    }

    /**
     * Update a bill of materials. When `lines` is present it replaces the full
     * line set; when absent the existing lines are left untouched.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateBom(MfgBom $bom, array $data): MfgBom
    {
        return DB::transaction(function () use ($bom, $data): MfgBom {
            $hasLines = array_key_exists('lines', $data);
            $lines = (array) ($data['lines'] ?? []);
            unset($data['lines']);

            if ($data !== []) {
                $bom->update($data);
            }

            if ($hasLines) {
                $this->replaceLines($bom, $lines);
            }

            return $bom->refresh()->load('lines');
        });
    }

    /**
     * Create a production order from a BOM, snapshotting the planned quantity
     * and allocating a gapless order number.
     *
     * @param  array<string, mixed>  $data
     */
    public function createProductionOrder(array $data): MfgProductionOrder
    {
        return DB::transaction(function () use ($data): MfgProductionOrder {
            $bom = MfgBom::query()->findOrFail($data['bom_id']);

            $order = MfgProductionOrder::query()->create([
                'order_no' => $this->numbering->allocate($this->numberingContext()),
                'bom_id' => $bom->id,
                'quantity_planned' => $data['quantity_planned'],
                'quantity_produced' => 0,
                'status' => MfgProductionOrder::STATUS_DRAFT,
                'planned_start' => $data['planned_start'] ?? null,
                'planned_end' => $data['planned_end'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            return $order->load('bom.lines');
        });
    }

    /**
     * Move a production order along its lifecycle; illegal moves are rejected
     * and an idempotent repeat is a no-op.
     */
    public function transition(MfgProductionOrder $order, string $to): MfgProductionOrder
    {
        if (! in_array($to, MfgProductionOrder::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => ["Unknown status [{$to}]."]]);
        }

        if (! $order->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot move a production order from [{$order->status}] to [{$to}]."],
            ]);
        }

        if ($order->status === $to) {
            return $order; // idempotent
        }

        $order->status = $to;

        match ($to) {
            MfgProductionOrder::STATUS_IN_PROGRESS => $order->started_at = now(),
            MfgProductionOrder::STATUS_COMPLETED => $order->completed_at = now(),
            default => null,
        };

        $order->save();

        return $order;
    }

    /**
     * Record produced quantity against an in-progress order. Over-production
     * beyond the tolerance throws a validation error.
     */
    public function recordProduction(MfgProductionOrder $order, mixed $quantity): MfgProductionOrder
    {
        if ($order->status !== MfgProductionOrder::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages([
                'status' => ['Production can only be recorded while the order is in progress.'],
            ]);
        }

        $quantity = (float) $quantity;

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['The produced quantity must be greater than zero.'],
            ]);
        }

        $planned = (float) $order->quantity_planned;
        $produced = (float) $order->quantity_produced;

        if (($produced + $quantity) > ($planned + self::OVER_PRODUCTION_TOLERANCE)) {
            throw ValidationException::withMessages([
                'quantity' => ["Recording {$quantity} would exceed the planned quantity of {$planned}."],
            ]);
        }

        $order->quantity_produced = $produced + $quantity;
        $order->save();

        return $order;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function replaceLines(MfgBom $bom, array $lines): void
    {
        $bom->lines()->delete();

        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            MfgBomLine::query()->create([
                'bom_id' => $bom->id,
                'component_item_id' => $line['component_item_id'] ?? null,
                'description' => $line['description'] ?? null,
                'quantity' => $line['quantity'] ?? 0,
                'unit_cost_minor' => $line['unit_cost_minor'] ?? null,
            ]);
        }
    }

    /**
     * @return array{numbering_type_key: string, series: string|null, sequence_format: string, document_type: string}
     */
    private function numberingContext(): array
    {
        return [
            'numbering_type_key' => 'manufacturing.production_order',
            'series' => null,
            'sequence_format' => 'MO{YY}{MM}{DD}{NUMBER}',
            'document_type' => 'production_order',
        ];
    }
}
