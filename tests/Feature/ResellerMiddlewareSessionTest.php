<?php

namespace Tests\\Feature;

use App\\Models\\Reseller;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Spatie\\Permission\\Models\\Role;
use Tests\\TestCase;

class ResellerMiddlewareSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_without_reseller_profile_is_forbidden_without_being_logged_out(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user->assignRole($role);

        $this->actingAs($user)
            ->get('/reseller/dashboard')
            ->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }

    public function test_suspended_reseller_is_forbidden_without_being_logged_out(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Reseller', 'guard_name' => 'web']);
        $user->assignRole($role);

        Reseller::create([
            'user_id' => $user->id,
            'company' => 'Suspended Reseller',
            'commission_percentage' => 0,
            'balance' => 0,
            'status' => 'suspended',
        ]);

        $this->actingAs($user)
            ->get('/reseller/dashboard')
            ->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }
}
