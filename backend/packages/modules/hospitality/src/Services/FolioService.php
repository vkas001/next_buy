<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Services;

use Ibiz\Modules\Hospitality\Models\HotelFolio;
use Ibiz\Modules\Hospitality\Models\HotelFolioLine;
use Ibiz\Modules\Sales\Services\SalesDocumentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Folio lifecycle: open a folio, post charge lines, close it (recomputing the
 * total from the posted lines) and post the folio to a sales document. Every
 * write runs inside a transaction and charge amounts are computed server-side
 * in integer minor units.
 *
 * The sales-module integration is a SOFT, optional dependency: the folio is
 * only posted to an invoice when the sales module is reachable (its public
 * `SalesDocumentService` is bound in the container). There is never a hard
 * cross-module foreign key — `hotel_folios.sales_document_id` is a plain
 * reference.
 */
class FolioService
{
    /**
     * Open a new folio and allocate its gapless folio number.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data): HotelFolio
    {
        return DB::transaction(function () use ($data): HotelFolio {
            $data['folio_no'] = $this->allocateFolioNo();
            $data['status'] = HotelFolio::STATUS_OPEN;
            $data['opened_at'] = now();
            $data['total_minor'] = 0;

            return HotelFolio::query()->create($data);
        });
    }

    /**
     * Post a charge line to an open folio. `amount_minor` is derived from the
     * quantity and unit price, never taken from the client.
     *
     * @param  array<string, mixed>  $data
     */
    public function addLine(HotelFolio $folio, array $data): HotelFolioLine
    {
        if (! $folio->isOpen()) {
            throw ValidationException::withMessages([
                'folio' => ['Charges cannot be added to a closed folio.'],
            ]);
        }

        return DB::transaction(function () use ($folio, $data): HotelFolioLine {
            $quantity = (float) ($data['quantity'] ?? 1);
            $unitPrice = (int) ($data['unit_price_minor'] ?? 0);

            $line = HotelFolioLine::query()->create([
                'folio_id' => $folio->id,
                'description' => (string) $data['description'],
                'quantity' => $quantity,
                'unit_price_minor' => $unitPrice,
                'amount_minor' => (int) round($quantity * $unitPrice),
            ]);

            $this->recomputeTotal($folio);

            return $line;
        });
    }

    /**
     * Close an open folio, recomputing `total_minor` from its lines. Closing an
     * already-closed folio is an idempotent no-op.
     */
    public function close(HotelFolio $folio): HotelFolio
    {
        if (! $folio->isOpen()) {
            return $folio;
        }

        return DB::transaction(function () use ($folio): HotelFolio {
            $folio->total_minor = $this->lineTotal($folio);
            $folio->status = HotelFolio::STATUS_CLOSED;
            $folio->closed_at = now();
            $folio->save();

            return $folio;
        });
    }

    /**
     * Post a folio to a sales document (an "invoice") through the sales
     * module's public service.
     *
     * The folio may be open or closed; its server-computed total is carried
     * onto the document as a document-level sundry, so the document total
     * equals the folio total without inventing per-line inventory items
     * (folio charges are free-text, not SKUs). Posting is idempotent: once a
     * document id is stored it is never replaced.
     *
     * @param  array<string, mixed>  $options  optional sales_document_type_id / branch_id
     */
    public function postToInvoice(HotelFolio $folio, int $createdByUserId, array $options = []): HotelFolio
    {
        if ($folio->sales_document_id !== null) {
            return $folio;
        }

        $service = $this->salesDocumentService();

        return DB::transaction(function () use ($folio, $service, $createdByUserId, $options): HotelFolio {
            $total = $folio->isOpen() ? $this->lineTotal($folio) : (int) $folio->total_minor;

            $attributes = array_filter([
                'sales_document_type_id' => $options['sales_document_type_id'] ?? null,
                'branch_id' => $options['branch_id'] ?? null,
                'document_date' => now()->toDateString(),
                'reference_no' => $folio->folio_no,
                'notes' => 'Posted from hotel folio '.$folio->folio_no,
                'bill_sundry_amount' => $total,
            ], fn (mixed $value): bool => $value !== null);

            $document = $service->create($attributes, [], $createdByUserId);

            $folio->sales_document_id = (int) $document->id;
            $folio->save();

            return $folio;
        });
    }

    /**
     * Resolve the sales module's public document service, or fail with a
     * client-safe 422 when the module is not installed/reachable. Both guards
     * are runtime checks — the class autoloads even when the module is not
     * enabled, so the container binding is what proves availability.
     */
    private function salesDocumentService(): SalesDocumentService
    {
        if (! class_exists(SalesDocumentService::class) || ! app()->bound(SalesDocumentService::class)) {
            throw ValidationException::withMessages([
                'sales' => ['The sales module is required to post this folio to an invoice.'],
            ]);
        }

        return app(SalesDocumentService::class);
    }

    private function recomputeTotal(HotelFolio $folio): void
    {
        $folio->total_minor = $this->lineTotal($folio);
        $folio->save();
    }

    private function lineTotal(HotelFolio $folio): int
    {
        return (int) HotelFolioLine::query()
            ->where('folio_id', $folio->id)
            ->sum('amount_minor');
    }

    /**
     * Sequential folio number scoped to the business day, e.g. F2609280001.
     * The unique index remains the backstop against a race.
     */
    private function allocateFolioNo(): string
    {
        $prefix = 'F'.now()->format('ymd');

        $last = HotelFolio::query()
            ->where('folio_no', 'like', $prefix.'%')
            ->orderByDesc('folio_no')
            ->value('folio_no');

        $sequence = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
