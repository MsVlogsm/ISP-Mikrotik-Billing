<?php

namespace Tests\Feature;

use Tests\TestCase;

class PortalMobileApiTest extends TestCase
{
    public function test_portal_dashboard_requires_a_customer_bearer_token(): void
    {
        $this->getJson('/api/portal/v1/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_portal_payment_history_requires_a_customer_bearer_token(): void
    {
        $this->getJson('/api/portal/v1/payments')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_portal_login_requires_username_and_password(): void
    {
        $this->postJson('/api/portal/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password']);
    }
}
