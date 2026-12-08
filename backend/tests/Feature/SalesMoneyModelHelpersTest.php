<?php

namespace Tests\Feature;

use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Tests\TestCase;

/**
 * R58: the sales money accessors do integer minor-unit math only — no casts to
 * float and no re-rounding of already-scaled integers.
 */
class SalesMoneyModelHelpersTest extends TestCase
{
    public function test_returned_amount_sums_credit_notes_as_scaled_integers(): void
    {
        $document = (new SalesDocument)->forceFill([
            'document_status' => 'posted',
            'total_amount' => 100000,
            'credit_notes_total_sum' => 25000,
        ]);

        $this->assertSame(25000, $document->returned_amount);
    }

    public function test_returned_amount_is_negative_for_credit_note_reversals(): void
    {
        $document = (new SalesDocument)->forceFill([
            'document_status' => 'posted',
            'total_amount' => 100000,
            'credit_notes_total_sum' => -25000,
        ]);

        $this->assertSame(-25000, $document->returned_amount);
    }

    public function test_payment_status_compares_integer_scaled_units(): void
    {
        $paid = (new SalesDocument)->forceFill([
            'document_status' => 'posted',
            'total_amount' => 10000,
            'paid_amount' => 10000,
        ]);
        $this->assertSame('paid', $paid->payment_status);

        $partial = (new SalesDocument)->forceFill([
            'document_status' => 'posted',
            'total_amount' => 10000,
            'amount_paid' => 4000,
        ]);
        $this->assertSame('partial', $partial->payment_status);

        $unpaid = (new SalesDocument)->forceFill([
            'document_status' => 'posted',
            'total_amount' => 10000,
        ]);
        $this->assertSame('unpaid', $unpaid->payment_status);
    }

    public function test_net_paid_amount_uses_integer_scaled_units(): void
    {
        $payment = (new SalesPayment)->forceFill([
            'payment_status' => SalesPayment::STATUS_CAPTURED,
            'amount' => 10000,
            'captured_amount' => 10000,
            'refunded_amount' => 2500,
            'change_due' => 500,
        ]);

        $this->assertSame(7000, $payment->netPaidAmount());

        $failed = (new SalesPayment)->forceFill([
            'payment_status' => SalesPayment::STATUS_FAILED,
            'amount' => 10000,
        ]);

        $this->assertSame(0, $failed->netPaidAmount());
    }
}
