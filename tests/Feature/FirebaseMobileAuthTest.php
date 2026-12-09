<?php

namespace Tests\Feature;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FirebaseMobileAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.firebase.project_id', 'gen-lang-client-0146728438');
        config()->set('services.firebase.api_key', 'firebase-test-api-key');
    }

    public function test_verified_firebase_email_issues_admin_scoped_sanctum_token(): void
    {
        $staff = User::factory()->create([
            'email' => 'mobile.admin@example.test',
            'password' => bcrypt('admin-password'),
        ]);
        $staff->assignRole(Role::findOrCreate('Admin', 'web'));
        $this->fakeFirebaseIdentity([
            'localId' => 'firebase-admin-uid',
            'email' => $staff->email,
            'emailVerified' => true,
            'providerUserInfo' => [['providerId' => 'password']],
        ]);

        $response = $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'valid-firebase-id-token',
            'device_name' => 'X-Link Android',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('account_type', 'admin')
            ->assertJsonPath('user.email', $staff->email)
            ->assertJsonPath('abilities.0', 'api:customers:read');

        $this->assertDatabaseHas('firebase_auth_links', [
            'firebase_uid' => 'firebase-admin-uid',
            'authenticatable_type' => User::class,
            'authenticatable_id' => $staff->getKey(),
            'provider' => 'password',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $staff->getKey(),
            'name' => 'x-link-android: X-Link Android',
        ]);
    }

    public function test_multiple_verified_firebase_providers_can_map_to_the_same_existing_staff_account(): void
    {
        $staff = User::factory()->create(['email' => 'multi-provider@example.test']);
        $staff->assignRole(Role::findOrCreate('Super Admin', 'web'));

        Http::fake([
            'identitytoolkit.googleapis.com/*' => Http::sequence()
                ->push([
                    'users' => [[
                        'localId' => 'firebase-email-provider-uid',
                        'email' => $staff->email,
                        'emailVerified' => true,
                        'providerUserInfo' => [['providerId' => 'password']],
                    ]],
                ], 200)
                ->push([
                    'users' => [[
                        'localId' => 'firebase-google-provider-uid',
                        'email' => $staff->email,
                        'emailVerified' => true,
                        'providerUserInfo' => [['providerId' => 'google.com']],
                    ]],
                ], 200),
        ]);

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'email-provider-token',
        ])->assertOk()->assertJsonPath('account_type', 'admin');

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'google-provider-token',
        ])->assertOk()->assertJsonPath('account_type', 'admin');

        $this->assertDatabaseHas('firebase_auth_links', [
            'firebase_uid' => 'firebase-email-provider-uid',
            'authenticatable_id' => $staff->getKey(),
        ]);
        $this->assertDatabaseHas('firebase_auth_links', [
            'firebase_uid' => 'firebase-google-provider-uid',
            'authenticatable_id' => $staff->getKey(),
        ]);
    }

    public function test_verified_firebase_phone_maps_only_to_the_linked_pppoe_customer(): void
    {
        $account = PPPSecrets::create([
            'username' => 'firebase-phone-customer',
            'password' => 'unused-for-firebase-test',
        ]);
        $customer = CustomersInfo::create([
            'customer_unique_id' => 'FIREBASE-PHONE-001',
            'customer_name' => 'Firebase Phone Customer',
            'status' => 'active',
            'ppp_user_id' => $account->getKey(),
            'mobile' => '01712345678',
        ]);
        $this->fakeFirebaseIdentity([
            'localId' => 'firebase-client-uid',
            'phoneNumber' => '+8801712345678',
            'providerUserInfo' => [['providerId' => 'phone']],
        ]);

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'valid-phone-id-token',
        ])->assertOk()
            ->assertJsonPath('account_type', 'client')
            ->assertJsonPath('user.customer_id', $customer->customer_unique_id)
            ->assertJsonPath('abilities.0', 'customer:portal');

        $this->assertDatabaseHas('firebase_auth_links', [
            'firebase_uid' => 'firebase-client-uid',
            'authenticatable_type' => PPPSecrets::class,
            'authenticatable_id' => $account->getKey(),
            'provider' => 'phone',
        ]);
    }

    public function test_unverified_email_cannot_be_used_to_claim_an_existing_staff_account(): void
    {
        $staff = User::factory()->create(['email' => 'unverified@example.test']);
        $staff->assignRole(Role::findOrCreate('Admin', 'web'));
        $this->fakeFirebaseIdentity([
            'localId' => 'firebase-unverified-uid',
            'email' => $staff->email,
            'emailVerified' => false,
            'providerUserInfo' => [['providerId' => 'password']],
        ]);

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'valid-firebase-id-token',
        ])->assertForbidden();

        $this->assertDatabaseMissing('firebase_auth_links', [
            'firebase_uid' => 'firebase-unverified-uid',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_firebase_identity_cannot_claim_an_ambiguous_email_and_phone_match(): void
    {
        $staff = User::factory()->create([
            'email' => 'same@example.test',
            'mobile' => '01711111111',
        ]);
        $staff->assignRole(Role::findOrCreate('Admin', 'web'));

        $account = PPPSecrets::create([
            'username' => 'firebase-ambiguous-client',
            'password' => 'unused-for-firebase-test',
        ]);
        CustomersInfo::create([
            'customer_unique_id' => 'FIREBASE-AMBIGUOUS-001',
            'customer_name' => 'Ambiguous Customer',
            'email' => 'same@example.test',
            'status' => 'active',
            'ppp_user_id' => $account->getKey(),
            'mobile' => '01711111111',
        ]);
        $this->fakeFirebaseIdentity([
            'localId' => 'firebase-ambiguous-uid',
            'email' => 'same@example.test',
            'emailVerified' => true,
            'phoneNumber' => '+8801711111111',
            'providerUserInfo' => [
                ['providerId' => 'password'],
                ['providerId' => 'phone'],
            ],
        ]);

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'valid-firebase-id-token',
        ])->assertStatus(409);

        $this->assertDatabaseCount('firebase_auth_links', 0);
    }

    public function test_invalid_firebase_id_token_is_rejected(): void
    {
        Http::fake([
            'identitytoolkit.googleapis.com/*' => Http::response(['error' => ['message' => 'INVALID_ID_TOKEN']], 400),
        ]);

        $this->postJson('/api/mobile/v1/auth/firebase', [
            'id_token' => 'invalid-token',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function fakeFirebaseIdentity(array $identity): void
    {
        Http::fake([
            'identitytoolkit.googleapis.com/*' => Http::response([
                'users' => [$identity],
            ], 200),
        ]);
    }
}
