<?php

namespace Tests\Feature;

use App\Http\Controllers\MikrotikController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Mockery\MockInterface;

class DashboardLayoutEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['role_permission_matrix' => require base_path('config/role_permission_matrix.php')]);
        $this->withoutVite();
    }

    public function test_business_dashboard_is_limited_to_finance_authorized_staff(): void
    {
        $noc = $this->userWithRole('NOC');
        $this->actingAs($noc)->get(route('business-dashboard'))->assertForbidden();

        $finance = $this->userWithRole('Finance Dashboard QA');
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $this->mockDashboardTelemetry();

        $this->actingAs($finance)
            ->get(route('business-dashboard'))
            ->assertOk()
            ->assertSee('Business Overview')
            ->assertSee('Sales & Subscriber Growth', false);
    }

    public function test_network_dashboard_is_limited_to_network_authorized_staff_and_excludes_finance(): void
    {
        $noc = $this->userWithRole('NOC');
        $noc->givePermissionTo(Permission::findOrCreate('view-noc-network', 'web'));
        $this->mockDashboardTelemetry();

        $this->actingAs($noc)
            ->get(route('network-dashboard'))
            ->assertOk()
            ->assertSee('Network Health Overview')
            ->assertSee('Live PPPoE by Router')
            ->assertSee('Network Device Health')
            ->assertDontSee('Yesterday Collection')
            ->assertDontSee('Monthly Collection Analysis')
            ->assertDontSee('Sales & Subscriber Growth')
            ->assertDontSee('Customer Account Analysis')
            ->assertDontSee('Open Tickets')
            ->assertDontSee('Pending KYC')
            ->assertDontSee('৳');
    }

    public function test_main_dashboard_hides_network_widgets_from_staff_without_network_permission(): void
    {
        $staff = $this->userWithRole('Dashboard QA');
        $this->mockDashboardTelemetry();

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Network Device Health')
            ->assertDontSee('Network Health Overview')
            ->assertDontSee('Live PPPoE by Router');

        $noc = $this->userWithRole('NOC');
        $noc->givePermissionTo(Permission::findOrCreate('view-noc-network', 'web'));
        $this->mockDashboardTelemetry();

        $this->actingAs($noc)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Network Device Health')
            ->assertSee('Network Health Overview')
            ->assertSee('Live PPPoE by Router');
    }

    public function test_dashboard_layout_rejects_spans_not_offered_by_the_editor(): void
    {
        $finance = $this->userWithRole('Finance Dashboard QA');
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $this->actingAs($finance);

        foreach ([3, 4] as $span) {
            $this->putJson(route('dashboard.layout.update', ['dashboardType' => 'business']), [
                'layout' => [
                    'widgets' => [
                        'business-overview' => ['visible' => true, 'order' => 0, 'span' => $span, 'tone' => 'default'],
                    ],
                ],
            ])->assertStatus(422);
        }
    }

    public function test_dashboard_layout_is_saved_per_user_and_dashboard_type(): void
    {
        $finance = $this->userWithRole('Finance Dashboard QA');
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $this->actingAs($finance);

        $layout = [
            'widgets' => [
                'business-overview' => ['visible' => true, 'order' => 0, 'span' => 2, 'tone' => 'blue'],
                'business-split' => ['visible' => false, 'order' => 1, 'span' => 1, 'tone' => 'default'],
            ],
        ];

        $this->putJson(route('dashboard.layout.update', ['dashboardType' => 'business']), ['layout' => $layout])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('layout.widgets.business-overview.span', 2);

        $this->getJson(route('dashboard.layout.show', ['dashboardType' => 'business']))
            ->assertOk()
            ->assertJsonPath('layout.widgets.business-split.visible', false);

        $otherFinanceUser = $this->userWithRole('Finance Dashboard QA');
        $otherFinanceUser->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $this->actingAs($otherFinanceUser)
            ->getJson(route('dashboard.layout.show', ['dashboardType' => 'business']))
            ->assertOk()
            ->assertJsonPath('layout', null);

        $this->actingAs($finance);
        $this->deleteJson(route('dashboard.layout.destroy', ['dashboardType' => 'business']))
            ->assertOk()
            ->assertJsonPath('reset', true);

        $this->getJson(route('dashboard.layout.show', ['dashboardType' => 'business']))
            ->assertOk()
            ->assertJsonPath('layout', null);
    }

    public function test_dashboard_layout_rejects_unknown_widgets_and_finance_user_cannot_edit_network_layout(): void
    {
        $finance = $this->userWithRole('Finance Dashboard QA');
        $finance->givePermissionTo(Permission::findOrCreate('payment-collection-report', 'web'));
        $this->actingAs($finance);

        $this->putJson(route('dashboard.layout.update', ['dashboardType' => 'business']), [
            'layout' => [
                'widgets' => [
                    'unexpected-widget' => ['visible' => true, 'order' => 0, 'span' => 1, 'tone' => 'default'],
                ],
            ],
        ])->assertStatus(422);

        $this->getJson(route('dashboard.layout.show', ['dashboardType' => 'network']))->assertForbidden();

        $noc = $this->userWithRole('NOC');
        $noc->givePermissionTo(Permission::findOrCreate('view-noc-network', 'web'));
        $this->actingAs($noc)->putJson(route('dashboard.layout.update', ['dashboardType' => 'network']), [
            'layout' => [
                'widgets' => [
                    'business-overview' => ['visible' => true, 'order' => 0, 'span' => 1, 'tone' => 'default'],
                ],
            ],
        ])->assertStatus(422);
    }

    public function test_live_telemetry_requires_noc_permission_or_super_admin_role(): void
    {
        $staff = $this->userWithRole('Dashboard QA');
        $this->actingAs($staff)->getJson(route('dashboard.live-telemetry'))->assertForbidden();

        $noc = $this->userWithRole('NOC');
        $noc->givePermissionTo(Permission::findOrCreate('view-noc-network', 'web'));
        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getLivePppTelemetry')->once()->andReturn([
                'status' => 'unavailable', 'total' => null, 'successful_routers' => 0,
                'router_count' => 0, 'routers' => [],
            ]);
        });
        $this->actingAs($noc)->getJson(route('dashboard.live-telemetry'))->assertOk();

        $superAdmin = $this->userWithRole('Super Admin');
        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getLivePppTelemetry')->once()->andReturn([
                'status' => 'unavailable', 'total' => null, 'successful_routers' => 0,
                'router_count' => 0, 'routers' => [],
            ]);
        });
        $this->actingAs($superAdmin)->getJson(route('dashboard.live-telemetry'))->assertOk();
    }

    private function mockDashboardTelemetry(): void
    {
        $this->mock(MikrotikController::class, function (MockInterface $mock): void {
            $mock->shouldReceive('systemOverview')->once()->andReturn([]);
            $mock->shouldReceive('getLivePppTelemetry')->once()->andReturn([
                'status' => 'unavailable',
                'total' => null,
                'successful_routers' => 0,
                'router_count' => 0,
                'routers' => [],
            ]);
        });
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'web');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }
}
