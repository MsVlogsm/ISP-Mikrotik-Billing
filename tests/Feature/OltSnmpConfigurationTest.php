<?php

namespace Tests\Feature;

use App\Models\NetworkInventoryDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OltSnmpConfigurationTest extends TestCase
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

    public function test_create_encrypts_snmp_v3_passphrases_and_merges_custom_oid_settings(): void
    {
        $response = $this->post(route('network-inventory.olt.store'), [
            'name' => 'Generic SNMPv3 OLT',
            'host' => '192.0.2.100',
            'ip_address' => '192.0.2.100',
            'vendor' => 'Generic',
            'model' => 'Generic OLT',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA256',
            'snmp_v3_auth_passphrase' => 'auth-passphrase-123',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => 'privacy-passphrase-123',
            'snmp_v3_context_name' => 'xlink',
            'adapter_config' => json_encode(['community' => 'legacy-readonly', 'hardware_oids' => ['cpu_percent' => '1.3.6.1.4.1.1']]),
            'onu_oids' => [
                'onu_id' => '1.3.6.1.4.1.99999.1.1',
                'pon_port' => '1.3.6.1.4.1.99999.1.2',
                'rx_power' => '1.3.6.1.4.1.99999.1.3',
            ],
            'onu_power_divisors' => ['rx_power' => '10', 'tx_power' => '100'],
            'status' => 'unknown',
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('network-inventory.olt'));

        $olt = NetworkInventoryDevice::where('name', 'Generic SNMPv3 OLT')->firstOrFail();
        $this->assertSame('olt-reader', $olt->snmp_v3_security_name);
        $this->assertSame('authPriv', $olt->snmp_v3_security_level);
        $this->assertNotSame('auth-passphrase-123', $olt->getRawOriginal('snmp_v3_auth_passphrase'));
        $this->assertNotSame('privacy-passphrase-123', $olt->getRawOriginal('snmp_v3_privacy_passphrase'));
        $this->assertSame('auth-passphrase-123', $olt->snmp_v3_auth_passphrase);
        $this->assertSame('privacy-passphrase-123', $olt->snmp_v3_privacy_passphrase);
        $config = json_decode($olt->adapter_config, true);
        $this->assertSame('1.3.6.1.4.1.1', $config['hardware_oids']['cpu_percent']);
        $this->assertSame('1.3.6.1.4.1.99999.1.1', $config['onu_oids']['onu_id']);
        $this->assertSame('1.3.6.1.4.1.99999.1.2', $config['onu_oids']['pon_port']);
        $this->assertSame(10, (int) $config['onu_power_divisors']['rx_power']);
        $this->assertSame(100, (int) $config['onu_power_divisors']['tx_power']);
    }

    public function test_update_preserves_saved_v3_passphrases_when_password_inputs_are_blank_and_merges_existing_adapter_config(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Existing Generic OLT',
            'ip_address' => '192.0.2.101',
            'vendor' => 'Generic',
            'status' => 'unknown',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA',
            'snmp_v3_auth_passphrase' => 'saved-auth-passphrase',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => 'saved-privacy-passphrase',
            'adapter_config' => json_encode([
                'hardware_oids' => ['cpu_percent' => '1.3.6.1.4.1.1'],
                'onu_oids' => ['onu_id' => '1.3.6.1.4.1.99999.1.1'],
            ]),
        ]);

        $this->put(route('network-inventory.olt.update', $olt), [
            'name' => 'Existing Generic OLT Updated',
            'host' => '192.0.2.101',
            'ip_address' => '192.0.2.101',
            'vendor' => 'Generic',
            'status' => 'unknown',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA',
            'snmp_v3_auth_passphrase' => '',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => '',
            'adapter_config' => $olt->adapter_config,
            'onu_oids' => ['pon_port' => '1.3.6.1.4.1.99999.1.2'],
            'onu_power_divisors' => ['rx_power' => '1', 'tx_power' => '1'],
            'status' => 'unknown',
        ])->assertRedirect(route('network-inventory.olt'));

        $olt->refresh();
        $this->assertSame('saved-auth-passphrase', $olt->snmp_v3_auth_passphrase);
        $this->assertSame('saved-privacy-passphrase', $olt->snmp_v3_privacy_passphrase);
        $config = json_decode($olt->adapter_config, true);
        $this->assertSame('1.3.6.1.4.1.1', $config['hardware_oids']['cpu_percent']);
        $this->assertSame('1.3.6.1.4.1.99999.1.1', $config['onu_oids']['onu_id']);
        $this->assertSame('1.3.6.1.4.1.99999.1.2', $config['onu_oids']['pon_port']);
    }

    public function test_edit_form_never_prefills_snmp_v3_passphrases(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Form Generic OLT',
            'ip_address' => '192.0.2.102',
            'vendor' => 'Generic',
            'status' => 'unknown',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authPriv',
            'snmp_v3_auth_protocol' => 'SHA',
            'snmp_v3_auth_passphrase' => 'never-render-this-auth',
            'snmp_v3_privacy_protocol' => 'AES',
            'snmp_v3_privacy_passphrase' => 'never-render-this-privacy',
            'adapter_config' => json_encode(['onu_oids' => ['onu_id' => '1.3.6.1.4.1.99999.1.1']]),
        ]);

        $this->get(route('network-inventory.olt.edit', $olt))
            ->assertOk()
            ->assertSee('SNMPv3 Security Name')
            ->assertSee('SNMPv3 Auth Passphrase')
            ->assertSee('SNMPv3 Privacy Passphrase')
            ->assertSee('name="onu_oids[onu_id]"', false)
            ->assertSee('1.3.6.1.4.1.99999.1.1')
            ->assertDontSee('never-render-this-auth')
            ->assertDontSee('never-render-this-privacy');
    }

    public function test_invalid_custom_oid_and_incomplete_snmp_v3_authentication_are_rejected(): void
    {
        $invalidOid = $this->post(route('network-inventory.olt.store'), [
            'name' => 'Invalid OID OLT',
            'host' => '192.0.2.103',
            'vendor' => 'Generic',
            'snmp_version' => '2C',
            'snmp_community' => 'readonly',
            'onu_oids' => ['onu_id' => 'sysDescr'],
            'status' => 'unknown',
        ]);
        $invalidOid->assertSessionHasErrors('onu_oids.onu_id');

        $missingAuth = $this->post(route('network-inventory.olt.store'), [
            'name' => 'Missing Auth OLT',
            'host' => '192.0.2.104',
            'vendor' => 'Generic',
            'snmp_version' => '3',
            'snmp_v3_security_name' => 'olt-reader',
            'snmp_v3_security_level' => 'authNoPriv',
            'snmp_v3_auth_protocol' => 'SHA',
            'snmp_v3_auth_passphrase' => '',
            'status' => 'unknown',
        ]);
        $missingAuth->assertSessionHasErrors('snmp_v3_auth_passphrase');
    }

    public function test_v3_passphrases_are_hidden_from_model_serialization(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Serialized Generic OLT',
            'status' => 'unknown',
            'snmp_v3_auth_passphrase' => 'serialized-auth-secret',
            'snmp_v3_privacy_passphrase' => 'serialized-privacy-secret',
        ]);

        $serialized = $olt->toArray();

        $this->assertArrayNotHasKey('snmp_v3_auth_passphrase', $serialized);
        $this->assertArrayNotHasKey('snmp_v3_privacy_passphrase', $serialized);
        $this->assertStringNotContainsString('serialized-auth-secret', json_encode($serialized));
        $this->assertStringNotContainsString('serialized-privacy-secret', json_encode($serialized));
    }
}
