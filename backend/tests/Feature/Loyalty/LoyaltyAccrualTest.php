<?php

declare(strict_types=1);

namespace Tests\Feature\Loyalty;

use Ibiz\Modules\Loyalty\Models\LoyaltyAccount;
use Ibiz\Modules\Loyalty\Models\LoyaltyEntry;
use Ibiz\Modules\Loyalty\Observers\SalesDocumentObserver;
use Ibiz\Modules\Loyalty\Services\LoyaltyService;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoyaltyAccrualTest extends LoyaltyTenantTestCase
{
    use InteractsWithLoyaltyCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installLoyaltyModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_accrues_points_when_a_sale_is_posted(): void
    {
        $this->onCompany((int) $this->company->id, function (): void {
            $party = $this->makeLoyaltyCustomer();
            $account = LoyaltyAccount::create([
                'party_profile_id' => $party->id,
                'name' => 'Jane Doe',
                'account_no' => 'L-00001',
            ]);

            // NPR 2,500.00 = 250,000 paisa => 25 points at 10,000 paisa/point.
            $document = $this->fakeSale((int) $party->company_account_id, 250000, 'posted');

            $entry = app(LoyaltyService::class)->accrueForSale($document);

            $this->assertNotNull($entry);
            $this->assertSame(25, (int) $entry->points);

            $account->refresh();
            $this->assertSame(25, (int) $account->current_points);
            $this->assertSame(25, (int) $account->lifetime_points);

            // Idempotent: the same document never accrues twice.
            $this->assertNull(app(LoyaltyService::class)->accrueForSale($document));
            $this->assertSame(1, LoyaltyEntry::query()->where('loyalty_account_id', $account->id)->count());
        });
    }

    public function test_tier_is_derived_from_lifetime_points(): void
    {
        $this->onCompany((int) $this->company->id, function (): void {
            $party = $this->makeLoyaltyCustomer();
            $account = LoyaltyAccount::create([
                'party_profile_id' => $party->id,
                'name' => 'VIP',
                'account_no' => 'L-00002',
            ]);

            app(LoyaltyService::class)->accrue($account, 5000, 'manual');

            $this->assertSame('gold', LoyaltyAccount::query()->findOrFail($account->id)->tier);
        });
    }

    public function test_observer_ignores_documents_that_are_not_posted(): void
    {
        $this->onCompany((int) $this->company->id, function (): void {
            $party = $this->makeLoyaltyCustomer();
            LoyaltyAccount::create([
                'party_profile_id' => $party->id,
                'name' => 'Jane Doe',
                'account_no' => 'L-00003',
            ]);

            app(SalesDocumentObserver::class)->updated(
                $this->fakeSale((int) $party->company_account_id, 250000, 'draft')
            );

            $this->assertSame(0, LoyaltyEntry::query()->count());
        });
    }

    public function test_observer_accrues_for_a_posted_document(): void
    {
        $this->onCompany((int) $this->company->id, function (): void {
            $party = $this->makeLoyaltyCustomer();
            $account = LoyaltyAccount::create([
                'party_profile_id' => $party->id,
                'name' => 'Jane Doe',
                'account_no' => 'L-00004',
            ]);

            app(SalesDocumentObserver::class)->updated(
                $this->fakeSale((int) $party->company_account_id, 100000, 'posted')
            );

            $this->assertSame(10, (int) LoyaltyAccount::query()->findOrFail($account->id)->current_points);
        });
    }

    public function test_points_ledger_entries_are_append_only(): void
    {
        $this->onCompany((int) $this->company->id, function (): void {
            $account = LoyaltyAccount::create(['name' => 'Jane Doe', 'account_no' => 'L-00005']);
            $entry = app(LoyaltyService::class)->accrue($account, 50, 'manual');

            $entry->points = 999;

            $this->expectException(RuntimeException::class);
            $entry->save();
        });
    }

    /**
     * A customer party has a company-account bridge; loyalty accounts link to
     * the party profile (soft reference), so the sale resolves through it.
     */
    private function makeLoyaltyCustomer(): PartyProfile
    {
        $company = DB::connection('company');
        $suffix = uniqid();

        $accountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => crc32('CUST-'.$suffix),
            'code' => 'CUST-'.$suffix,
            'alias' => 'Customer '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return PartyProfile::create([
            'company_account_id' => $accountId,
            'party_type' => 'customer',
            'is_customer' => true,
            'is_active' => true,
        ]);
    }

    /**
     * A hydrated (unsaved) sales document — accrual only reads its attributes,
     * so no `sales_documents` row is needed.
     */
    private function fakeSale(int $customerAccountId, int $totalAmount, string $status): SalesDocument
    {
        $document = new SalesDocument;
        $document->forceFill([
            'id' => 12345,
            'document_number' => 'INV-TEST-0001',
            'company_customer_id' => $customerAccountId,
            'total_amount' => $totalAmount,
            'document_status' => $status,
        ]);

        return $document;
    }
}
