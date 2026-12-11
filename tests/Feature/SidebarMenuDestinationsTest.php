<?php

namespace Tests\Feature;

use App\Livewire\Mikrotik\IpSetup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SidebarMenuDestinationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        return $user;
    }

    public function test_admin_sidebar_points_to_the_correct_destinations(): void
    {
        $user = $this->makeSuperAdmin();

        $this->actingAs($user)
            ->get(route('admin-roles'))
            ->assertOk()
            ->assertSee('href="' . route('mikrotik-ip-setup', ['tab' => 'dhcp']) . '"', false)
            ->assertSee('href="' . route('xlink.support-call-centre', ['tab' => 'history']) . '"', false)
            ->assertSee('href="' . route('admin-roles') . '"', false)
            ->assertSee('href="' . route('admin-role-permissions') . '"', false);
    }

    public function test_ip_setup_initializes_the_requested_dhcp_tab(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        Livewire::withQueryParams(['tab' => 'dhcp'])
            ->test(IpSetup::class)
            ->assertSet('activeTab', 'dhcp');
    }
}
