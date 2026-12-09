<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $productManager = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'NOC', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Support', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Employee', 'guard_name' => 'web']);

        $admin->givePermissionTo([
            'create-user',
            'edit-user',
            'delete-user',
            'create-web-content',
            'edit-web-content',
            'delete-web-content',
            'payment-submissions',
        ]);

        $productManager->givePermissionTo([
            'create-web-content',
            'edit-web-content',
            'delete-web-content',
        ]);
    }
}