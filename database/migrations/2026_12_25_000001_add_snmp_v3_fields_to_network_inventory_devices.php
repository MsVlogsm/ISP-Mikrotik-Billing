<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_inventory_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_security_name')) {
                $table->string('snmp_v3_security_name', 120)->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_security_level')) {
                $table->string('snmp_v3_security_level', 32)->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_auth_protocol')) {
                $table->string('snmp_v3_auth_protocol', 16)->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_auth_passphrase')) {
                $table->text('snmp_v3_auth_passphrase')->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_privacy_protocol')) {
                $table->string('snmp_v3_privacy_protocol', 16)->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_privacy_passphrase')) {
                $table->text('snmp_v3_privacy_passphrase')->nullable();
            }
            if (! Schema::hasColumn('network_inventory_devices', 'snmp_v3_context_name')) {
                $table->string('snmp_v3_context_name', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach ([
            'snmp_v3_security_name',
            'snmp_v3_security_level',
            'snmp_v3_auth_protocol',
            'snmp_v3_auth_passphrase',
            'snmp_v3_privacy_protocol',
            'snmp_v3_privacy_passphrase',
            'snmp_v3_context_name',
        ] as $column) {
            if (Schema::hasColumn('network_inventory_devices', $column)) {
                Schema::table('network_inventory_devices', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
