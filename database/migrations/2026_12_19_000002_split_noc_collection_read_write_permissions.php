<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $read = Permission::firstOrCreate([
            'name' => 'view-payment-collections',
            'guard_name' => 'web',
        ]);
        $write = Permission::firstOrCreate([
            'name' => 'payment-collection',
            'guard_name' => 'web',
        ]);

        $noc = Role::firstOrCreate(['name' => 'NOC', 'guard_name' => 'web']);
        $noc->givePermissionTo($read);
        $noc->revokePermissionTo($write);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $noc = Role::where('name', 'NOC')->where('guard_name', 'web')->first();
        if ($noc) {
            $write = Permission::firstOrCreate([
                'name' => 'payment-collection',
                'guard_name' => 'web',
            ]);
            $noc->givePermissionTo($write);
            $noc->revokePermissionTo('view-payment-collections');
        }

        $read = Permission::where('name', 'view-payment-collections')->where('guard_name', 'web')->first();
        if ($read) {
            $usedByRole = DB::table('role_has_permissions')->where('permission_id', $read->id)->exists();
            $usedByUser = DB::table('model_has_permissions')->where('permission_id', $read->id)->exists();
            if (! $usedByRole && ! $usedByUser) {
                $read->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
