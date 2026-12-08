<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Observers;

use App\Support\Modules\ModuleEvents;
use Ibiz\Modules\Commissions\Services\CommissionService;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Projects a commission entry when a sales document becomes `posted`. The
 * commissions module owns this hook (it observes the sales model) rather than
 * the sales module, so no other module is edited. The projection is idempotent,
 * so repeated saves of a posted document never double-count.
 */
final class SalesDocumentObserver
{
    public function __construct(
        private readonly CommissionService $service,
    ) {}

    public function updated(SalesDocument $document): void
    {
        if ($document->document_status !== 'posted') {
            return;
        }

        if (ModuleEvents::activeCompanyId() === null) {
            return;
        }

        // Skip when the commissions tables are not provisioned in this company
        // DB (e.g. a suite that builds a company DB without the module), and
        // when the `company` connection is not available at all.
        try {
            if (! Schema::connection('company')->hasTable('commission_entries')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $this->service->projectForSale($document);
    }
}
