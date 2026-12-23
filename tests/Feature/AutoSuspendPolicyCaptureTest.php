<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduledTasksController;
use App\Models\CustomersInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutoSuspendPolicyCaptureTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_disable_evaluates_a_qualifying_postpaid_customer_without_a_policy_scope_error(): void
    {
        $pppUserId = DB::table('p_p_p_secrets')->insertGetId([
            'username' => 'auto-suspend-policy-capture-test',
            'password' => '-',
            'service' => 'pppoe',
            'profile' => 'default',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CustomersInfo::withoutEvents(function () use ($pppUserId): void {
            CustomersInfo::create([
                'customer_unique_id' => 'AUTO-SUSPEND-POLICY-CAPTURE',
                'customer_name' => 'Auto Suspend Policy Capture Test',
                'ppp_user_id' => $pppUserId,
                'status' => 'active',
                'disable_count' => 0,
            ]);
        });

        DB::table('billing_infos')->insert([
            'customer_bill_unique_id' => 'AUTO-SUSPEND-POLICY-CAPTURE',
            'monthly_rent' => 1000,
            'additional_charge' => 0,
            'vat' => 0,
            'previous_due' => 0,
            'discount' => 0,
            'advance' => 0,
            'total_amount' => 1000,
            'paid_amount' => 0,
            'due_amount' => 1,
            'billing_type' => 'postpaid',
            'auto_disable' => true,
            'auto_disable_date' => now()->addDays(2)->startOfDay(),
            'auto_disable_month' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(ScheduledTasksController::class)->userDisable();

        $this->assertDatabaseHas('customers_infos', [
            'customer_unique_id' => 'AUTO-SUSPEND-POLICY-CAPTURE',
            'status' => 'active',
        ]);
    }
}
