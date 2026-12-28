<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\ApiScopeAuthorizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiScopeAuthorizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_use_all_known_scopes_but_unknown_scopes_fail_closed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->assertTrue(ApiScopeAuthorizer::ownerCanUse($owner, [
            'customers:read', 'customers:contact:read', 'billing:read', 'packages:read',
            'reports:read', 'network:read', 'payments:quote', 'payments:collect',
        ]));
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, ['customers:write']));
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, []));
    }

    public function test_scopes_are_intersected_with_current_owner_permissions(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(Role::findOrCreate('Scope Permission Owner', 'web'));
        $owner->givePermissionTo(Permission::findOrCreate('network-inventory', 'web'));

        $this->assertTrue(ApiScopeAuthorizer::ownerCanUse($owner, ['network:read']));
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, ['customers:read']));
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, ['network:read', 'billing:read']));
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, ['network:read', '*']));
    }

    public function test_sensitive_scopes_require_their_specific_owner_permissions(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(Role::findOrCreate('Sensitive Scope Owner', 'web'));
        $owner->givePermissionTo([
            Permission::findOrCreate('view-customer', 'web'),
            Permission::findOrCreate('customer-official-info', 'web'),
            Permission::findOrCreate('customer-billing-info', 'web'),
            Permission::findOrCreate('package-setup', 'web'),
            Permission::findOrCreate('payment-collection', 'web'),
            Permission::findOrCreate('mikrotik-setup', 'web'),
        ]);

        $this->assertTrue(ApiScopeAuthorizer::ownerCanUse($owner, ['customers:read', 'customers:contact:read', 'billing:read', 'packages:read', 'payments:quote', 'payments:collect', 'network:read', 'reports:read']));
        $owner->revokePermissionTo('payment-collection');
        $this->assertFalse(ApiScopeAuthorizer::ownerCanUse($owner, ['payments:quote']));
    }
}
