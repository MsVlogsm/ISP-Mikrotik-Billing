<?php

namespace Tests\Unit;

use Tests\TestCase;

class VsolHardwareMetricOidTest extends TestCase
{
    public function test_v1600d4_profile_uses_live_verified_cpu_and_memory_scalar_oids(): void
    {
        $hardwareOids = config('olt_vsol.snmp_profiles.v1600d4_auth_info_table.hardware_oids');

        $this->assertSame('1.3.6.1.4.1.37950.1.1.5.10.12.3.0', $hardwareOids['cpu_percent']);
        $this->assertSame('1.3.6.1.4.1.37950.1.1.5.10.12.4.0', $hardwareOids['memory_percent']);
    }
    public function test_v1600d4_profile_uses_live_verified_chassis_temperature_scalar_oid(): void
    {
        $hardwareOids = config('olt_vsol.snmp_profiles.v1600d4_auth_info_table.hardware_oids');

        $this->assertSame('1.3.6.1.4.1.37950.1.1.5.10.12.5.9.0', $hardwareOids['chassis_temp_c']);
    }

}
