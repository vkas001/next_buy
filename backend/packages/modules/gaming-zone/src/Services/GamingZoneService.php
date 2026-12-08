<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Services;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\GamingZone\Models\GzMember;
use Ibiz\Modules\GamingZone\Models\GzMemberTransaction;
use Ibiz\Modules\GamingZone\Models\GzSession;
use Ibiz\Modules\GamingZone\Models\GzStation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gaming-zone floor engine: station session lifecycle and the member prepaid
 * balance. All writes run inside a transaction so a station is never left
 * inconsistent with its session.
 *
 * Billing (R58/R59): money is integer minor units. On end the amount is
 * `ceil(seconds / 3600 * rate_per_hour_minor)` computed with integer arithmetic
 * only — `ceil(a / b)` is `intdiv(a + b - 1, b)` — so no float ever touches a
 * monetary value. A session that lasts 0 seconds bills 0.
 *
 * Composition (Plan §6.1): money reaches the shared ledger through the
 * {@see PostTransaction} seam. A session charge posts DR member-prepaid-liability
 * (member) or DR customer receivable (walk-in) / CR service revenue; a member
 * top-up posts DR cash / CR member-prepaid-liability. `gz_members.balance_minor`
 * is the running projection of the member's `gz_member_transactions` rows.
 */
class GamingZoneService
{
    private const MEMBER_LIABILITY_ACCOUNT = 'ADVANCE_FROM_CUSTOMERS';

    private const REVENUE_ACCOUNT = 'SERVICE_SALES';

    private const RECEIVABLE_ACCOUNT = 'SUNDRY_DEBTORS';

    private const CASH_ACCOUNT = 'CASH';

    private const SOURCE_SESSION = 'gz_session';

    private const SOURCE_TOPUP = 'gz_member_topup';

    public function __construct(
        private readonly PostTransaction $ledger,
    ) {}

    /**
     * Start a session on a free, active station, snapshotting the station's
     * rate. The station flips to `in_use`.
     *
     * @param  array<string, mixed>  $data
     */
    public function startSession(array $data): GzSession
    {
        return DB::connection('company')->transaction(function () use ($data): GzSession {
            $station = GzStation::query()->findOrFail($data['station_id']);

            if (! $station->is_active) {
                throw ValidationException::withMessages([
                    'station_id' => ['The selected station is inactive.'],
                ]);
            }

            if ($station->status === GzStation::STATUS_MAINTENANCE) {
                throw ValidationException::withMessages([
                    'station_id' => ['The selected station is under maintenance.'],
                ]);
            }

            if ($station->status !== GzStation::STATUS_FREE) {
                throw ValidationException::withMessages([
                    'station_id' => ['The selected station is not free.'],
                ]);
            }

            $memberId = $data['member_id'] ?? null;

            if ($memberId) {
                $member = GzMember::query()->findOrFail($memberId);

                if (! $member->is_active) {
                    throw ValidationException::withMessages([
                        'member_id' => ['The selected member is inactive.'],
                    ]);
                }
            }

            $startedAt = isset($data['started_at']) && $data['started_at']
                ? Carbon::parse((string) $data['started_at'])
                : now();

            $ratePerHourMinor = array_key_exists('rate_per_hour_minor', $data) && $data['rate_per_hour_minor'] !== null
                ? (int) $data['rate_per_hour_minor']
                : (int) $station->hourly_rate_minor;

            $session = GzSession::query()->create([
                'station_id' => $station->id,
                'member_id' => $memberId ?: null,
                'session_no' => $this->nextSessionNo($startedAt),
                'started_at' => $startedAt,
                'rate_per_hour_minor' => $ratePerHourMinor,
                'amount_minor' => 0,
                'status' => GzSession::STATUS_ACTIVE,
            ]);

            $station->status = GzStation::STATUS_IN_USE;
            $station->save();

            return $session;
        });
    }

    /**
     * End an active session: compute the amount, post the charge to the ledger,
     * free the station and debit the linked member's balance. Idempotent for an
     * already-ended session.
     */
    public function endSession(GzSession $session, ?string $endedAt = null): GzSession
    {
        if ($session->status === GzSession::STATUS_ENDED) {
            return $session;
        }

        if ($session->status !== GzSession::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => ["Cannot end a session in status [{$session->status}]."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($session, $endedAt): GzSession {
            $ended = $endedAt ? Carbon::parse($endedAt) : now();

            if ($ended->lessThan($session->started_at)) {
                throw ValidationException::withMessages([
                    'ended_at' => ['The end time cannot be before the session start time.'],
                ]);
            }

            $session->ended_at = $ended;
            $session->amount_minor = self::computeAmountMinor(
                $session->started_at,
                $ended,
                (int) $session->rate_per_hour_minor,
            );
            $session->status = GzSession::STATUS_ENDED;
            $session->save();

            $this->releaseStation($session);

            if ((int) $session->amount_minor > 0) {
                $this->postSessionCharge($session);
            }

            if ($session->member_id) {
                $this->debitMember((int) $session->member_id, (int) $session->amount_minor, (int) $session->id);
            }

            return $session->refresh();
        });
    }

    /**
     * Cancel an active session without billing; the station is freed.
     */
    public function cancelSession(GzSession $session): GzSession
    {
        if ($session->status === GzSession::STATUS_CANCELLED) {
            return $session;
        }

        if ($session->status !== GzSession::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => ["Cannot cancel a session in status [{$session->status}]."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($session): GzSession {
            $session->status = GzSession::STATUS_CANCELLED;
            $session->amount_minor = 0;
            $session->ended_at = now();
            $session->save();

            $this->releaseStation($session);

            return $session->refresh();
        });
    }

    /**
     * Add to a member's prepaid balance and post the prepaid-liability voucher
     * (DR cash / CR member prepaid liability).
     */
    public function topUp(GzMember $member, int $amountMinor): GzMember
    {
        if ($amountMinor <= 0) {
            throw ValidationException::withMessages([
                'amount_minor' => ['The top-up amount must be greater than zero.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($member, $amountMinor): GzMember {
            $member->balance_minor = (int) $member->balance_minor + $amountMinor;
            $member->save();

            $transaction = GzMemberTransaction::query()->create([
                'member_id' => $member->id,
                'type' => GzMemberTransaction::TYPE_TOPUP,
                'amount_minor' => $amountMinor,
                'balance_after_minor' => (int) $member->balance_minor,
            ]);

            $this->ledger->post(self::SOURCE_TOPUP, (int) $transaction->id, $this->companyId(), [
                ['account' => self::CASH_ACCOUNT, 'type' => 'D', 'amount' => $amountMinor, 'narration' => 'Member top-up'],
                ['account' => self::MEMBER_LIABILITY_ACCOUNT, 'type' => 'C', 'amount' => $amountMinor, 'narration' => 'Member prepaid balance'],
            ]);

            return $member->refresh();
        });
    }

    /**
     * Time-based charge: `ceil(seconds / 3600 * rate_per_hour_minor)` using
     * integer arithmetic only.
     */
    public static function computeAmountMinor(Carbon $startedAt, Carbon $endedAt, int $ratePerHourMinor): int
    {
        $seconds = max(0, $endedAt->getTimestamp() - $startedAt->getTimestamp());

        if ($seconds === 0 || $ratePerHourMinor === 0) {
            return 0;
        }

        // ceil(seconds * rate / 3600) == intdiv(seconds * rate + (3600 - 1), 3600)
        return intdiv($seconds * $ratePerHourMinor + 3599, 3600);
    }

    /**
     * Post a session charge: a member consumes their prepaid balance (DR
     * liability / CR revenue); a walk-in is billed to the customer receivable.
     */
    private function postSessionCharge(GzSession $session): void
    {
        $settlement = $session->member_id
            ? self::MEMBER_LIABILITY_ACCOUNT
            : self::RECEIVABLE_ACCOUNT;

        $amount = (int) $session->amount_minor;

        $this->ledger->post(self::SOURCE_SESSION, (int) $session->id, $this->companyId(), [
            ['account' => $settlement, 'type' => 'D', 'amount' => $amount, 'narration' => 'Gaming session '.$session->session_no],
            ['account' => self::REVENUE_ACCOUNT, 'type' => 'C', 'amount' => $amount, 'narration' => 'Gaming revenue'],
        ]);
    }

    private function releaseStation(GzSession $session): void
    {
        if (! $session->station_id) {
            return;
        }

        $station = GzStation::query()->find($session->station_id);

        if ($station && $station->status === GzStation::STATUS_IN_USE) {
            $station->status = GzStation::STATUS_FREE;
            $station->save();
        }
    }

    /**
     * Consume a member's prepaid balance for a session, recording the debit
     * movement that backs `gz_members.balance_minor`.
     */
    private function debitMember(int $memberId, int $amountMinor, ?int $sessionId = null): void
    {
        $member = GzMember::query()->find($memberId);

        if (! $member) {
            return;
        }

        if ((int) $member->balance_minor < $amountMinor) {
            throw ValidationException::withMessages([
                'member_id' => ['The member has insufficient balance for this session.'],
            ]);
        }

        $member->balance_minor = (int) $member->balance_minor - $amountMinor;
        $member->save();

        GzMemberTransaction::query()->create([
            'member_id' => $memberId,
            'type' => GzMemberTransaction::TYPE_DEBIT,
            'amount_minor' => $amountMinor,
            'balance_after_minor' => (int) $member->balance_minor,
            'session_id' => $sessionId,
        ]);
    }

    private function companyId(): string
    {
        return (string) (config('tenant.company_id') ?? '');
    }

    /**
     * Sequential per-day session number: `S{YYMMDD}{NNNNN}`, retried until
     * unique. Called inside the start transaction.
     */
    private function nextSessionNo(Carbon $at): string
    {
        $prefix = 'S'.$at->format('ymd');

        $sequence = GzSession::query()
            ->where('session_no', 'like', $prefix.'%')
            ->count();

        do {
            $sequence++;
            $candidate = $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        } while (GzSession::query()->where('session_no', $candidate)->exists());

        return $candidate;
    }
}
