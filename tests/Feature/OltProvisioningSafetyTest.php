<?php

namespace Tests\Feature;

use App\Models\NetworkInventoryDevice;
use App\Models\OltProvisioningAudit;
use App\Models\User;
use App\Services\Olt\VsolCliProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use App\Services\Olt\VsolModelDetector;
use ReflectionClass;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OltProvisioningSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::findOrCreate('Super Admin', 'web');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    public function test_provisioning_ui_shows_safety_state_and_disables_execution_without_exact_model(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Unidentified VSOL', 'vendor' => 'VSOL',
            'ip_address' => '192.0.2.253', 'model' => null,
            'status' => 'unknown', 'health_status' => 'unknown',
        ]);

        $this->get(route('network-inventory.olt.provisioning', $olt))
            ->assertOk()
            ->assertSee('Safety lock')
            ->assertSee('NOT SET')
            ->assertSee('id="executeProvisioning" class="btn btn-primary" disabled', false);
    }

    public function test_exact_model_mismatch_is_audited_and_never_connects_to_the_olt(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Unidentified VSOL', 'vendor' => 'VSOL',
            'ip_address' => '192.0.2.254', 'model' => null,
            'status' => 'unknown', 'health_status' => 'unknown',
            'adapter_config' => json_encode(['vsol_model_profile' => 'v1600d_ep_series_v1_2']),
        ]);

        $this->from(route('network-inventory.olt.provisioning', $olt))
            ->post(route('network-inventory.olt.provision', $olt), [
                'profile' => 'v1600d_ep_series_v1_2',
                'action' => 'authorize_mac',
                'pon' => '0/1',
                'mac' => '00:11:22:33:44:55',
            ])
            ->assertRedirect(route('network-inventory.olt.provisioning', $olt))
            ->assertSessionHasErrors('provisioning');

        $audit = OltProvisioningAudit::firstOrFail();
        $this->assertSame('failed', $audit->status);
        $this->assertStringContainsString('exactly match', $audit->error);
        $this->assertSame('00:11:22:33:44:55', $audit->request_payload['mac']);
        $this->assertSame(0, (int) $audit->duration_ms);
    }

    public function test_olt_credentials_are_encrypted_and_cli_flags_are_saved(): void
    {
        $response = $this->post(route('network-inventory.olt.store'), [
            'name' => 'Provisioning Test OLT',
            'host' => '192.0.2.250',
            'ip_address' => '192.0.2.250',
            'vendor' => 'VSOL',
            'model' => 'V1600D',
            'username' => 'test-admin',
            'password' => 'test-secret',
            'ssh_port' => 2222,
            'ssh_enabled' => 1,
            'provisioning_enabled' => 1,
            'status' => 'unknown',
        ]);

        $response->assertRedirect(route('network-inventory.olt'));
        $olt = NetworkInventoryDevice::where('name', 'Provisioning Test OLT')->firstOrFail();
        $this->assertNotSame('test-admin', $olt->getRawOriginal('username'));
        $this->assertNotSame('test-secret', $olt->getRawOriginal('password'));
        $this->assertSame('test-admin', Crypt::decryptString($olt->getRawOriginal('username')));
        $this->assertSame('test-secret', Crypt::decryptString($olt->getRawOriginal('password')));
        $this->assertSame(2222, (int) $olt->ssh_port);
        $this->assertTrue($olt->ssh_enabled);
        $this->assertTrue($olt->provisioning_enabled);
    }

    public function test_olt_form_exposes_snmp_configuration(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type'=>'olt','name'=>'SNMP Form OLT','ip_address'=>'192.0.2.240',
            'status'=>'unknown','health_status'=>'unknown','snmp_version'=>'2C',
        ]);
        $this->get(route('network-inventory.olt.edit',$olt))
            ->assertOk()
            ->assertSee('SNMP Version')
            ->assertSee('SNMP Community')
            ->assertSee('name="snmp_community"', false);
    }

    public function test_vsol_model_detector_selects_exact_v1600d_profile(): void
    {
        $result = (new VsolModelDetector())->detect('VSOL V1600D EPON OLT Software Version 1.2');
        $this->assertSame('detected', $result['status']);
        $this->assertSame('V1600D', $result['model']);
        $this->assertSame('v1600d_ep_series_v1_2', $result['profile']);
    }

    public function test_vsol_show_version_detects_authoritative_model_and_preserves_full_build_evidence(): void
    {
        $output = implode("\n", [
            'OLT Serial Number: V2604290069',
            'OLT Device Model: V1601E04-DP',
            'Hardware Version: V1.1.4E',
            'Software Version: V1.0.2R_261019164011',
            'Current Kernel + Rootfs: B',
        ]);

        $result = (new VsolModelDetector())->detect($output);

        $this->assertSame('detected', $result['status']);
        $this->assertSame('V1601E04-DP', $result['model']);
        $this->assertSame('V2604290069', $result['evidence']['serial_no']);
        $this->assertSame('V1.1.4E', $result['evidence']['hardware_version']);
        $this->assertSame('V1.0.2R_261019164011', $result['evidence']['software_version']);
        $this->assertSame('B', $result['evidence']['rootfs']);
    }

    public function test_vsol_model_detector_does_not_guess_unknown_hardware(): void
    {
        $result = (new VsolModelDetector())->detect('VSOL EPON OLT Software Version 9.9');
        $this->assertSame('unknown', $result['status']);
    }

    public function test_discovery_route_is_available_without_enabling_provisioning(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Discovery OLT', 'vendor' => 'VSOL',
            'ip_address' => '192.0.2.252', 'model' => null,
            'status' => 'unknown', 'health_status' => 'unknown',
            'ssh_enabled' => false, 'provisioning_enabled' => false,
        ]);

        $this->get(route('network-inventory.olt.provisioning', $olt))
            ->assertOk()
            ->assertSee('Read-only: Discover VSOL version')
            ->assertSee('show version');
    }

    public function test_configured_multi_line_commands_are_not_truncated_to_the_first_line(): void
    {
        $service = new VsolCliProvisioningService();
        $reflection = new ReflectionClass($service);
        $property = $reflection->getProperty('config');
        $property->setValue($service, [
            'commands' => [
                'authorize_mac' => [
                    'configure terminal',
                    'interface epon {{pon}}',
                    'onu-auth mode mac',
                    'onu mac-auth add {{mac}}',
                    'exit',
                    'exit',
                ],
            ],
        ]);
        $method = $reflection->getMethod('command');
        $command = $method->invoke($service, 'authorize_mac', [
            'pon' => '0/1',
            'mac' => '00:11:22:33:44:55',
        ]);

        $this->assertSame(6, substr_count($command, "\n") + 1);
        $this->assertStringContainsString('onu mac-auth add 00:11:22:33:44:55', $command);
        $this->assertStringEndsWith("exit\nexit", $command);
    }
    public function test_vsol_read_only_cli_rejection_is_not_accepted_as_successful_output(): void
    {
        $service = new VsolCliProvisioningService();
        $method = (new ReflectionClass($service))->getMethod('assertCliAccepted');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('VSOL CLI rejected show version');

        $method->invoke($service, "BT-EPON-OLT> show version\n% Unknown command.", 'show version');
    }

    public function test_vsol_read_only_cli_accepts_version_output_with_config_prompt(): void
    {
        $service = new VsolCliProvisioningService();
        $method = (new ReflectionClass($service))->getMethod('assertCliAccepted');

        $method->invoke($service, "V-SOL EPON OLT Software Version V1.0.2R\nBT-EPON-OLT(config)#", 'show version');
        $this->assertTrue(true);
    }


    public function test_onu_reboot_is_blocked_when_cli_health_check_is_stale(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Stale CLI Check OLT',
            'vendor' => 'VSOL',
            'ip_address' => '192.0.2.249',
            'model' => 'V1601E04-DP',
            'firmware' => 'V1.0.2R',
            'status' => 'online',
            'health_status' => 'healthy',
            'ssh_enabled' => true,
            'provisioning_enabled' => true,
        ]);

        $mapping = \App\Models\OltOnuCustomerMapping::create([
            'olt_device_id' => $olt->id,
            'onu_id' => '7',
            'pon_port' => 'EPON0/1',
            'status' => 'online',
            'last_seen_at' => now()->subMinute(),
        ]);

        $healthCheck = OltProvisioningAudit::create([
            'olt_device_id' => $olt->id,
            'user_id' => auth()->id(),
            'action' => 'cli_health_check',
            'target' => 'read-only show version',
            'model_profile' => 'V1601E04-DP',
            'transport' => 'ssh',
            'request_payload' => ['command' => 'show version', 'read_only' => true],
            'status' => 'success',
        ]);
        $healthCheck->forceFill(['created_at' => now()->subMinutes(16)])->save();

        $this->post(route('network-inventory.olt.onu.reboot', [$olt, $mapping]), [
            'confirmation' => 'REBOOT',
        ])
            ->assertRedirect()
            ->assertSessionHas('onu_reboot_success', false)
            ->assertSessionHas('onu_reboot_message', fn ($message) => str_contains($message, 'last 15 minutes'));

        $this->assertDatabaseMissing('olt_provisioning_audits', [
            'olt_device_id' => $olt->id,
            'action' => 'reboot_onu',
        ]);
    }

}
