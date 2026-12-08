<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalSession;
use App\Models\Tenant\Terminal\TerminalSessionCashCount;
use App\Models\Tenant\Terminal\TerminalSessionPaymentCount;
use App\Models\Tenant\Terminal\TerminalSessionSale;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Ibiz\Modules\Sales\Support\SalesNumberAllocator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owns the POS terminal session lifecycle (design v2-sales-terminal-design.md):
 * open → active (first sale) → suspended ↔ active → closed.
 *
 * Mirrors the Phase 1–3 sales services: all state changes run inside a
 * `company`-connection transaction, the session row is row-locked before its
 * counters change, and every monetary value is integer minor units.
 *
 * A POS sale reuses the single server-side pipeline — `SalesDocumentService`
 * (draft + server totals), `SalesPostingService` (stock + ledger) and
 * `SalesPaymentService` (receipt) — so no posting logic is duplicated. The
 * document is posted first; the session pivot/counters are recorded afterwards
 * and are idempotent per `sales_document_id`.
 */
final class TerminalSessionService
{
    public const NUMBERING_TYPE_KEY = 'sales.pos_session';

    public const NUMBER_PREFIX = 'SESS';

    public const DEFAULT_SERIES = 'pos_session';

    public function __construct(
        protected SalesDocumentService $documents,
        protected SalesPostingService $posting,
        protected SalesPaymentService $payments,
        protected SalesNumberAllocator $numbers,
    ) {}

    /**
     * Open a cashier session on a terminal. One non-closed session per terminal.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function open(int $terminalId, int $openingCash, ?string $notes, int $userId): TerminalSession
    {
        return $this->transaction(function () use ($terminalId, $openingCash, $notes, $userId): TerminalSession {
            // Lock the terminal row so two concurrent opens cannot both pass
            // the non-closed check.
            $terminal = Terminal::query()->whereKey($terminalId)->lockForUpdate()->first();

            if ($terminal === null || ! $terminal->is_active) {
                throw ValidationException::withMessages([
                    'terminal_id' => ['The selected terminal is not active.'],
                ]);
            }

            $existing = TerminalSession::query()
                ->where('terminal_id', $terminalId)
                ->whereIn('status', TerminalSession::NON_CLOSED_STATUSES)
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'terminal_id' => ['This terminal already has an open, active or suspended session.'],
                ]);
            }

            $fiscalYearId = config('tenant.fiscal_year_id') === null
                ? null
                : (int) config('tenant.fiscal_year_id');

            $session = new TerminalSession;
            $session->fill([
                'company_id' => config('tenant.company_id'),
                'branch_id' => $terminal->branch_id,
                'fiscal_year_id' => $fiscalYearId,
                'terminal_id' => (int) $terminal->id,
                'started_at' => now(),
                'status' => TerminalSession::STATUS_OPEN,
                'started_by' => $userId,
                'opening_cash_amount' => $openingCash,
                'opening_notes' => $notes,
            ]);

            $session->session_number = $this->numbers->allocate(
                self::NUMBERING_TYPE_KEY,
                self::NUMBER_PREFIX,
                self::DEFAULT_SERIES,
                TerminalSession::class,
                $fiscalYearId,
                'session_number',
                [
                    'branch_id' => $terminal->branch_id,
                    'terminal_id' => (int) $terminal->id,
                ],
            );

            $session->save();

            return $this->load($session);
        });
    }

    /**
     * Record a POS sale against an open/active session.
     *
     * Company-tier post happens first (its own transaction), then the session
     * pivot + counters are recorded idempotently in a separate transaction.
     *
     * @param  array<string, mixed>  $documentAttributes
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $payment
     * @return array{document: SalesDocument, payment: SalesPayment, session: TerminalSession}
     */
    public function recordSale(
        TerminalSession $session,
        array $documentAttributes,
        array $items,
        array $payment,
        int $userId,
    ): array {
        $locked = $this->refresh($session);

        if (! $locked->canBeClosed()) {
            throw ValidationException::withMessages([
                'status' => ['A sale can only be recorded against an open or active terminal session.'],
            ]);
        }

        $document = $this->documents->create(
            array_merge($documentAttributes, [
                'is_pos' => true,
                'terminal_session_id' => (int) $locked->id,
                'branch_id' => $documentAttributes['branch_id'] ?? $locked->branch_id,
            ]),
            $items,
            $userId,
        );

        $document = $this->posting->post($document);

        $paymentModel = $this->payments->create([
            'sales_document_id' => (int) $document->id,
            'payment_type' => $payment['payment_type'] ?? 'cash',
            'amount' => (int) $payment['amount'],
            'payment_method_id' => $payment['payment_method_id'] ?? null,
            'tender_amount' => $payment['tender_amount'] ?? null,
            'reference_number' => $payment['reference_number'] ?? null,
        ], $userId);

        $paymentModel = $this->payments->post($paymentModel);

        $session = $this->attachRecordedSale($locked, $document, $paymentModel);

        return [
            'document' => $document->fresh(['items', 'customer', 'salesDocumentType', 'branch']),
            'payment' => $paymentModel,
            'session' => $session,
        ];
    }

    /**
     * Close a session with a cash count + reconciliation.
     *
     * `expected_cash_amount` is server-derived (opening + net cash sales); when
     * denomination counts are supplied the closing amount is the counted sum
     * (the count is authoritative), never the client-supplied figure.
     *
     * @param  array<string, mixed>  $data
     */
    public function close(TerminalSession $session, array $data, int $userId): TerminalSession
    {
        return $this->transaction(function () use ($session, $data, $userId): TerminalSession {
            $locked = $this->lockSession($session);

            if (! $locked->canBeClosed()) {
                throw ValidationException::withMessages([
                    'status' => ['Only an open or active terminal session can be closed.'],
                ]);
            }

            $counts = is_array($data['counts'] ?? null) ? $data['counts'] : [];
            $closingCash = (int) ($data['closing_cash'] ?? 0);

            if ($counts !== []) {
                $closingCash = 0;

                foreach ($counts as $count) {
                    $denomination = CashDenomination::query()->findOrFail((int) $count['cash_denomination_id']);
                    $quantity = (int) $count['count'];
                    $closingCash += (int) $denomination->value * $quantity;

                    TerminalSessionCashCount::updateOrCreate(
                        [
                            'terminal_session_id' => (int) $locked->id,
                            'cash_denomination_id' => (int) $denomination->id,
                        ],
                        ['quantity' => $quantity],
                    );
                }
            }

            $expected = (int) $locked->opening_cash_amount + (int) $locked->total_cash_sales;

            $locked->closing_cash_amount = $closingCash;
            $locked->expected_cash_amount = $expected;
            $locked->cash_difference = $closingCash - $expected;
            $locked->closing_notes = $data['notes'] ?? $locked->closing_notes;
            $locked->status = TerminalSession::STATUS_CLOSED;
            $locked->ended_at = now();
            $locked->ended_by = $userId;
            $locked->save();

            $this->recordPaymentCounts($locked);

            return $this->load($locked);
        });
    }

    public function suspend(TerminalSession $session): TerminalSession
    {
        return $this->transaction(function () use ($session): TerminalSession {
            $locked = $this->lockSession($session);

            if (! in_array($locked->status, [TerminalSession::STATUS_OPEN, TerminalSession::STATUS_ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only an open or active terminal session can be suspended.'],
                ]);
            }

            $locked->status = TerminalSession::STATUS_SUSPENDED;
            $locked->save();

            return $this->load($locked);
        });
    }

    public function resume(TerminalSession $session): TerminalSession
    {
        return $this->transaction(function () use ($session): TerminalSession {
            $locked = $this->lockSession($session);

            if ($locked->status !== TerminalSession::STATUS_SUSPENDED) {
                throw ValidationException::withMessages([
                    'status' => ['Only a suspended terminal session can be resumed.'],
                ]);
            }

            $locked->status = TerminalSession::STATUS_ACTIVE;
            $locked->save();

            return $this->load($locked);
        });
    }

    /**
     * Persist the session ↔ document pivot + maintain the session counters
     * under a row lock. Idempotent: an already-recorded document is a no-op.
     */
    private function attachRecordedSale(
        TerminalSession $session,
        SalesDocument $document,
        SalesPayment $payment,
    ): TerminalSession {
        return $this->transaction(function () use ($session, $document, $payment): TerminalSession {
            $locked = $this->lockSession($session);
            $documentId = (int) $document->id;

            if (TerminalSessionSale::query()->where('sales_document_id', $documentId)->exists()) {
                return $this->load($locked);
            }

            $net = $payment->netPaidAmount();
            $isCash = $payment->payment_type === 'cash';
            $cashAmount = $isCash ? $net : 0;
            $cardAmount = $isCash ? 0 : $net;

            TerminalSessionSale::create([
                'terminal_session_id' => (int) $locked->id,
                'sales_document_id' => $documentId,
                'company_id' => config('tenant.company_id'),
                'branch_id' => $document->branch_id ?? $locked->branch_id,
                'document_number' => $document->document_number,
                'payment_type' => $payment->payment_type,
                'total_amount' => (int) $document->total_amount,
                'cash_amount' => $cashAmount,
                'card_amount' => $cardAmount,
            ]);

            $locked->total_sales = (int) $locked->total_sales + (int) $document->total_amount;
            $locked->total_cash_sales = (int) $locked->total_cash_sales + $cashAmount;
            $locked->total_card_sales = (int) $locked->total_card_sales + $cardAmount;
            $locked->total_invoices = (int) $locked->total_invoices + 1;

            if ($locked->status === TerminalSession::STATUS_OPEN) {
                $locked->status = TerminalSession::STATUS_ACTIVE;
            }

            $locked->save();

            return $this->load($locked);
        });
    }

    /**
     * Record counted-vs-system payment totals per method for reconciliation.
     */
    private function recordPaymentCounts(TerminalSession $session): void
    {
        $rows = DB::connection('company')
            ->table('sales_payments as p')
            ->join('terminal_session_sales as s', 's.sales_document_id', '=', 'p.sales_document_id')
            ->where('s.terminal_session_id', (int) $session->id)
            ->whereIn('p.payment_status', SalesPayment::STATUSES_THAT_COUNT_AS_PAID)
            ->whereNotNull('p.payment_method_id')
            ->groupBy('p.payment_method_id')
            ->selectRaw('p.payment_method_id as payment_method_id, COALESCE(SUM(p.amount), 0) as counted_amount')
            ->get();

        foreach ($rows as $row) {
            TerminalSessionPaymentCount::updateOrCreate(
                [
                    'terminal_session_id' => (int) $session->id,
                    'payment_method_id' => (int) $row->payment_method_id,
                ],
                ['counted_amount' => (int) $row->counted_amount],
            );
        }
    }

    private function lockSession(TerminalSession $session): TerminalSession
    {
        return TerminalSession::query()
            ->whereKey($session->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function refresh(TerminalSession $session): TerminalSession
    {
        return TerminalSession::query()->whereKey($session->getKey())->firstOrFail();
    }

    private function load(TerminalSession $session): TerminalSession
    {
        return $session->fresh(['terminal', 'sales', 'cashCounts', 'paymentCounts']);
    }

    private function transaction(callable $callback): mixed
    {
        return DB::connection('company')->transaction($callback);
    }
}
