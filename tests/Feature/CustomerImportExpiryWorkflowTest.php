<?php

namespace Tests\Feature;

use App\Models\BillingInfo;
use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\RouterList;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerImportExpiryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);
        Storage::fake('local');
    }

    private function createExistingPrepaidCustomer(string $id, string $username, string $expiry): CustomersInfo
    {
        $router = RouterList::create([
            'router_name' => 'Import Expiry Router '.$id,
            'ip_address' => '192.0.2.80',
            'username' => 'import-router-user',
            'password' => 'import-router-password',
            'action' => 'connected',
        ]);

        $ppp = PPPSecrets::create([
            'router_name' => $router->router_name,
            'username' => $username,
            'password' => 'test-password',
            'service' => 'pppoe',
            'status' => 'active',
        ]);

        $customer = CustomersInfo::create([
            'customer_unique_id' => $id,
            'customer_name' => 'Existing '.$id,
            'status' => 'active',
            'ppp_user_id' => $ppp->id,
        ]);

        BillingInfo::create([
            'customer_bill_unique_id' => $id,
            'billing_type' => 'prepaid',
            'auto_disable' => true,
            'auto_disable_date' => $expiry,
            'monthly_rent' => 500,
            'total_amount' => 500,
            'due_amount' => 500,
            'paid_amount' => 0,
        ]);

        return $customer;
    }

    public function test_legacy_import_updates_customer_id_without_changing_prepaid_expiry(): void
    {
        $expiry = now()->addDays(20)->toDateString();
        $customer = $this->createExistingPrepaidCustomer(
            'IMPORT-LEGACY-OLD',
            'import-legacy-expiry-user',
            $expiry
        );

        $csv = "PPPoE Username,Customer Unique ID,Customer Name\n"
            ."import-legacy-expiry-user,IMPORT-LEGACY-NEW,Legacy Import Updated\n";

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csv);
        $rows = \Spatie\SimpleExcel\SimpleExcelReader::create($file->getRealPath(), 'csv')->getRows()->toArray();
        $this->assertCount(1, $rows);
        $this->assertSame('import-legacy-expiry-user', $rows[0]['PPPoE Username'] ?? null);

        $response = $this->from(route('import.form'))->post(route('import'), [
            'file' => $file,
        ])->assertRedirect(route('import.form'));

        $this->assertTrue(
            $this->app['session.store']->has('success'),
            'Legacy import response session: '.json_encode($this->app['session.store']->all())
        );

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'customer_unique_id' => 'IMPORT-LEGACY-NEW',
            'customer_name' => 'Legacy Import Updated',
        ]);

        $billing = BillingInfo::where('customer_bill_unique_id', 'IMPORT-LEGACY-NEW')->firstOrFail();
        $this->assertSame('prepaid', $billing->billing_type);
        $this->assertSame($expiry, Carbon::parse($billing->auto_disable_date)->toDateString());
    }

    public function test_bulk_import_updates_customer_id_without_changing_prepaid_expiry(): void
    {
        $expiry = now()->addDays(20)->toDateString();
        $customer = $this->createExistingPrepaidCustomer(
            'IMPORT-BULK-OLD',
            'import-bulk-expiry-user',
            $expiry
        );

        $csv = "username,customer_unique_id,customer_name\n"
            ."import-bulk-expiry-user,IMPORT-BULK-NEW,Bulk Import Updated\n";

        $this->post(route('customer-bulk-import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('customers.csv', $csv),
        ])->assertRedirect(route('customer-bulk-import'));

        $this->post(route('customer-bulk-import.validate'), [
            'mapping' => [
                'username' => 'username',
                'customer_unique_id' => 'customer_unique_id',
                'customer_name' => 'customer_name',
                'mobile' => '',
                'alternative_mobile' => '',
                'address' => '',
            ],
        ])->assertRedirect(route('customer-bulk-import'));

        $this->assertSame(1, session('customer_bulk_import_summary.valid'));

        $this->post(route('customer-bulk-import.commit'))
            ->assertRedirect(route('customer-bulk-import'))
            ->assertSessionHas('bulk_import_success');

        $this->assertDatabaseHas('customers_infos', [
            'id' => $customer->id,
            'customer_unique_id' => 'IMPORT-BULK-NEW',
            'customer_name' => 'Bulk Import Updated',
        ]);

        $billing = BillingInfo::where('customer_bill_unique_id', 'IMPORT-BULK-NEW')->firstOrFail();
        $this->assertSame('prepaid', $billing->billing_type);
        $this->assertSame($expiry, Carbon::parse($billing->auto_disable_date)->toDateString());
    }
}
