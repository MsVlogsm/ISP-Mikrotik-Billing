<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const BASE_PERMISSIONS = [
        'view-customer',
        'all-customer',
        'customer-official-info',
        'customer-server-info',
        'customer-billing-info',
        'payment-collection',
        'payment-collection-report',
    ];

    private const NEW_PERMISSIONS = [
        'view-noc-network',
        'view-purchase-requests',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [];
        foreach (array_merge(self::BASE_PERMISSIONS, self::NEW_PERMISSIONS) as $name) {
            $permissions[] = Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
        }

        $noc = Role::firstOrCreate(['name' => 'NOC', 'guard_name' => 'web']);
        $noc->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $noc = Role::where('name', 'NOC')->where('guard_name', 'web')->first();
        if ($noc) {
            $noc->revokePermissionTo(self::NEW_PERMISSIONS);
        }

        foreach (self::NEW_PERMISSIONS as $name) {
            $permission = Permission::where('name', $name)->where('guard_name', 'web')->first();
            if (! $permission) {
                continue;
            }

            $usedByRole = DB::table('role_has_permissions')->where('permission_id', $permission->id)->exists();
            $usedByUser = DB::table('model_has_permissions')->where('permission_id', $permission->id)->exists();
            if (! $usedByRole && ! $usedByUser) {
                $permission->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
