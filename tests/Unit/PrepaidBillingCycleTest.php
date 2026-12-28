<?php

namespace Tests\Unit;

use App\Services\PrepaidBillingCycle;
use Tests\TestCase;

class PrepaidBillingCycleTest extends TestCase
{
    public function test_next_expiry_uses_connection_day_instead_of_payment_day(): void
    {
        $this->assertSame(
            '2026-11-23',
            PrepaidBillingCycle::nextExpiryDate('2026-09-23', '2026-10-23')->toDateString()
        );
    }

    public function test_existing_expiry_is_aligned_within_its_original_month(): void
    {
        $this->assertSame(
            '2026-11-23',
            PrepaidBillingCycle::alignToConnectionDay('2026-09-23', '2026-11-22')->toDateString()
        );
    }

    public function test_month_end_clamping_does_not_drift_the_original_anchor(): void
    {
        $this->assertSame(
            '2026-02-28',
            PrepaidBillingCycle::alignToConnectionDay('2026-01-31', '2026-02-15')->toDateString()
        );
        $this->assertSame(
            '2026-03-31',
            PrepaidBillingCycle::nextExpiryDate('2026-01-31', '2026-02-28')->toDateString()
        );
    }

    public function test_payment_before_future_expiry_advances_to_next_anchored_cycle(): void
    {
        $currentExpiry = PrepaidBillingCycle::alignToConnectionDay('2026-09-23', '2026-11-22');
        $this->assertSame(
            '2026-12-23',
            PrepaidBillingCycle::nextExpiryDate('2026-09-23', $currentExpiry)->toDateString()
        );
    }

    public function test_one_full_prepaid_payment_renews_expired_cycle(): void
    {
        $this->assertSame(
            '2026-12-03',
            PrepaidBillingCycle::expiryAfterPayment('2026-10-03', '2026-11-03', 500, 500, 500, '2026-11-03')->toDateString()
        );
    }

    public function test_multiple_month_prepaid_payment_extends_by_paid_cycles(): void
    {
        $this->assertSame(
            '2027-03-03',
            PrepaidBillingCycle::expiryAfterPayment('2026-10-03', '2026-11-03', 500, 2000, 500, '2026-11-03')->toDateString()
        );
    }

    public function test_existing_prepaid_credit_reconciles_to_paid_cycles(): void
    {
        $this->assertSame(
            '2027-03-03',
            PrepaidBillingCycle::expiryFromBalance('2026-10-03', '2026-11-03', -1500, 500, '2026-11-03')
                ?->toDateString()
        );
    }

    public function test_new_payment_is_added_to_existing_prepaid_credit(): void
    {
        $this->assertSame(
            '2027-04-03',
            PrepaidBillingCycle::expiryAfterPayment('2026-10-03', '2026-11-03', -1500, 500, 500, '2026-11-03')
                ?->toDateString()
        );
    }

    public function test_payment_extends_an_already_future_expiry(): void
    {
        $this->assertSame(
            '2027-01-03',
            PrepaidBillingCycle::expiryAfterPayment('2026-10-03', '2026-12-03', 500, 500, 500, '2026-11-03')
                ?->toDateString()
        );
    }

    public function test_repeated_prepaid_receipts_add_one_cycle_each_without_double_counting_credit(): void
    {
        $anchor = '2026-10-03';
        $reference = '2026-11-03';

        $expiry = PrepaidBillingCycle::expiryAfterPayment($anchor, '2026-11-03', 500, 500, 500, $reference);
        $this->assertSame('2026-12-03', $expiry->toDateString());

        $expiry = PrepaidBillingCycle::expiryAfterPayment($anchor, $expiry, 0, 500, 500, $reference);
        $this->assertSame('2027-01-03', $expiry->toDateString());

        $expiry = PrepaidBillingCycle::expiryAfterPayment($anchor, $expiry, -500, 500, 500, $reference);
        $this->assertSame('2027-02-03', $expiry->toDateString());

        $expiry = PrepaidBillingCycle::expiryAfterPayment($anchor, $expiry, -1000, 500, 500, $reference);
        $this->assertSame('2027-03-03', $expiry->toDateString());
    }

    public function test_partial_payment_that_does_not_clear_prepaid_due_grants_no_cycle(): void
    {
        $this->assertNull(
            PrepaidBillingCycle::expiryAfterPayment('2026-10-03', '2026-11-03', 500, 250, 500, '2026-11-03')
        );
    }


    public function test_date_to_date_renewal_uses_collection_date_not_original_connection_day(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-10-15 22:45:00',
            '2026-10-10',
            500,
            500,
            500,
            'date_to_date'
        );

        $this->assertSame('2026-11-15', $expiry?->toDateString());
    }

    public function test_fixed_thirty_day_renewal_adds_exactly_thirty_days_from_collection_date(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-10-15 22:45:00',
            '2026-10-10',
            500,
            500,
            500,
            'fixed_30_days'
        );

        $this->assertSame('2026-11-14', $expiry?->toDateString());
    }

    public function test_payment_that_only_clears_current_due_does_not_extend_existing_future_validity(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-11-22 10:00:00',
            '2026-12-15',
            500,
            500,
            500,
            'date_to_date'
        );

        $this->assertSame('2026-12-15', $expiry?->toDateString());
    }

    public function test_advance_payment_appends_only_newly_purchased_cycles_after_future_expiry(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-11-22 10:00:00',
            '2026-12-15',
            500,
            1000,
            500,
            'date_to_date'
        );

        $this->assertSame('2027-01-15', $expiry?->toDateString());
    }

    public function test_expired_prepaid_account_with_zero_due_gets_one_cycle_for_one_month_payment(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-12-15 10:00:00',
            '2026-12-14',
            0,
            500,
            500,
            'date_to_date'
        );

        $this->assertSame('2027-01-15', $expiry?->toDateString());
    }

    public function test_date_to_date_restores_collection_anchor_after_month_end_clamping(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-01-31 10:00:00',
            '2026-01-10',
            500,
            1000,
            500,
            'date_to_date'
        );

        $this->assertSame('2026-03-31', $expiry?->toDateString());
    }

    public function test_collection_date_expiry_does_not_extend_when_prepaid_due_remains(): void
    {
        $expiry = PrepaidBillingCycle::expiryAfterPaymentDate(
            '2026-10-15 10:00:00',
            '2026-10-10',
            500,
            250,
            500,
            'date_to_date'
        );

        $this->assertNull($expiry);
    }

}
