<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherDetail;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AuditableObserver
{
    public function created(Model $model): void
    {
        AuditLogger::logModelChange(
            $model,
            'created',
            $this->domainFor($model),
            [],
            $model->getAttributes()
        );
    }

    public function updated(Model $model): void
    {
        AuditLogger::logModelChange(
            $model,
            'updated',
            $this->domainFor($model),
            $model->getOriginal(),
            $model->getChanges()
        );
    }

    public function deleted(Model $model): void
    {
        AuditLogger::logModelChange(
            $model,
            'deleted',
            $this->domainFor($model),
            $model->getOriginal(),
            []
        );
    }

    protected function domainFor(Model $model): string
    {
        if ($model instanceof User) {
            return 'auth';
        }

        if ($model instanceof FiscalYear) {
            return 'fiscal_year';
        }

        if ($model instanceof Role || $model instanceof Permission) {
            return 'permissions';
        }

        if (
            $model instanceof Voucher
            || $model instanceof VoucherDetail
            || $model instanceof StockTransaction
        ) {
            return 'transactions';
        }

        if ($model instanceof SalesDocument || $model instanceof SalesDocumentItem || $model instanceof SalesPayment) {
            return 'sales';
        }

        return 'general';
    }
}
