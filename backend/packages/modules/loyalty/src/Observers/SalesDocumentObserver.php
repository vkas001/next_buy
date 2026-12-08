<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Observers;

use App\Support\Modules\ModuleEvents;
use Ibiz\Modules\Loyalty\Services\LoyaltyService;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Accrues loyalty points when a sales document becomes `posted`. The loyalty
 * module owns this hook (it observes the sales model) rather than the sales
 * module, so no other module is edited. Accrual is idempotent, so repeated
 * saves of a posted document never double-count.
 */
final class SalesDocumentObserver
{
    public function __construct(
        private readonly LoyaltyService $service,
    ) {}

    public function updated(SalesDocument $document): void
    {
        if ($document->document_status !== 'posted') {
            return;
        }

        if (ModuleEvents::activeCompanyId() === null) {
            return;
        }

        // Skip when the loyalty tables are not provisioned in this company DB
        // (e.g. a suite/test that builds a company DB without the module), and
        // when the `company` connection is not available at all.
        try {
            if (! Schema::connection('company')->hasTable('loyalty_entries')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $this->service->accrueForSale($document);
    }
}
