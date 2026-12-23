<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::where('name', 'NOC')->where('guard_name', 'web')->first();
        $permission = Permission::firstOrCreate([
            'name' => 'payment-collection-report',
            'guard_name' => 'web',
        ]);

        $role?->revokePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::where('name', 'NOC')->where('guard_name', 'web')->first();
        $permission = Permission::firstOrCreate([
            'name' => 'payment-collection-report',
            'guard_name' => 'web',
        ]);

        $role?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};