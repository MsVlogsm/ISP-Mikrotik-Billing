<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SaghataGisFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_saghata_gis_map_is_available_to_authorized_admin_without_creating_network_records(): void
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->actingAs($admin)
            ->get(route('ipilot.gis.saghata'))
            ->assertOk()
            ->assertSee('Saghata FTTH GIS')
            ->assertSee('25.1351310')
            ->assertSee('89.5491160')
            ->assertSee('Historical LGED reference overlay');

        $this->assertDatabaseCount('fiber_cables', 0);
        $this->assertDatabaseCount('network_topology_nodes', 0);
    }

    public function test_saghata_gis_map_requires_authentication(): void
    {
        $this->get(route('ipilot.gis.saghata'))->assertRedirect(route('login'));
    }
}
