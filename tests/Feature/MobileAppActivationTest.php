<?php

namespace Tests\Feature;

use App\Models\MobileAppDevice;
use App\Models\MobileAppPairingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileAppActivationTest extends TestCase
{
    use RefreshDatabase;

    private function createPairingSession(?string $token = null, ?\Illuminate\Support\Carbon $expiresAt = null): array
    {
        $token ??= Str::random(64);
        $session = MobileAppPairingSession::query()->create([
            'id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt ?? now()->addMinutes(5),
        ]);

        return [$session, $token];
    }

    private function pairingPayload(MobileAppPairingSession $session, string $token, ?string $installationId = null): array
    {
        return [
            'pairing_id' => $session->getKey(),
            'pairing_token' => $token,
            'installation_id' => $installationId ?? (string) Str::uuid(),
            'device_name' => 'X-Link Android QA',
            'manufacturer' => 'Google',
            'model' => 'Pixel QA',
            'platform' => 'android',
            'os_version' => '15',
            'app_version' => '1.0.0',
        ];
    }

    public function test_mobile_installation_can_claim_a_valid_pairing_qr_once(): void
    {
        [$session, $token] = $this->createPairingSession();
        $installationId = (string) Str::uuid();

        $this->postJson('/api/mobile/v1/devices/pair', $this->pairingPayload($session, $token, $installationId))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('api_base_url', 'https://bill.xlinkbd.net/api')
            ->assertJsonPath('device.installation_id', $installationId);

        $this->assertDatabaseHas('mobile_app_devices', [
            'installation_id' => $installationId,
            'device_name' => 'X-Link Android QA',
            'platform' => 'android',
        ]);
        $this->assertNotNull($session->fresh()->claimed_at);
        $this->assertSame(1, MobileAppDevice::query()->count());
    }

    public function test_expired_pairing_qr_is_rejected(): void
    {
        [$session, $token] = $this->createPairingSession(expiresAt: now()->subSecond());

        $this->postJson('/api/mobile/v1/devices/pair', $this->pairingPayload($session, $token))
            ->assertStatus(410)
            ->assertJsonPath('message', 'The activation QR code has expired. Generate a new QR code from the Admin Panel.');

        $this->assertDatabaseCount('mobile_app_devices', 0);
    }

    public function test_pairing_qr_cannot_be_claimed_by_a_different_installation_after_use(): void
    {
        [$session, $token] = $this->createPairingSession();
        $firstInstallation = (string) Str::uuid();

        $this->postJson('/api/mobile/v1/devices/pair', $this->pairingPayload($session, $token, $firstInstallation))
            ->assertOk();

        $this->postJson('/api/mobile/v1/devices/pair', $this->pairingPayload($session, $token))
            ->assertStatus(409);

        $this->assertDatabaseCount('mobile_app_devices', 1);
    }

    public function test_pairing_qr_token_is_verified_before_registering_device(): void
    {
        [$session, $token] = $this->createPairingSession();
        $payload = $this->pairingPayload($session, $token);
        $payload['pairing_token'] = Str::random(64);

        $this->postJson('/api/mobile/v1/devices/pair', $payload)
            ->assertForbidden();

        $this->assertDatabaseCount('mobile_app_devices', 0);
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]