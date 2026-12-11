<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('http://bill.xlinkbd.net:8081/login');

        $response->assertStatus(200);
    }

    public function test_login_screen_includes_light_dark_and_system_theme_controls(): void
    {
        $response = $this->get('http://bill.xlinkbd.net:8081/login');

        $response->assertStatus(200);
        $response->assertSee('data-xlink-theme="light"', false);
        $response->assertSee('data-xlink-theme="dark"', false);
        $response->assertSee('data-xlink-theme="auto"', false);
        $response->assertSee('NETWORK DASHBOARD');
        $response->assertSee('Real-time ISP Infrastructure');
        $response->assertSee('xlink-login-network-panel', false);
    }

    public function test_login_screen_includes_the_language_switcher(): void
    {
        $response = $this->get('http://bill.xlinkbd.net:8081/login');

        $response->assertStatus(200);
        $response->assertSee('Change language');
        $response->assertSee('/lang/en');
        $response->assertSee('/lang/bn');
    }

    public function test_login_screen_uses_bengali_when_bengali_is_selected(): void
    {
        $response = $this->withSession(['main_site_locale' => 'bn'])
            ->get('http://bill.xlinkbd.net:8081/login');

        $response->assertStatus(200);
        $response->assertSee('নেটওয়ার্ক ড্যাশবোর্ড');
        $response->assertSee('গ্রাহক নিবন্ধন');
        $response->assertSee('ইউজারনেম');
        $response->assertSee('পাসওয়ার্ড');
        $response->assertSee('লগইন');
    }

    public function test_language_switch_stores_the_selected_locale_in_session(): void
    {
        $response = $this->withHeaders([
            'referer' => 'http://bill.xlinkbd.net:8081/login',
        ])->get('http://bill.xlinkbd.net:8081/lang/bn');

        $response->assertRedirect('http://bill.xlinkbd.net:8081/login');
        $response->assertSessionHas('main_site_locale', 'bn');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->withoutMiddleware(ValidateCsrfToken::class)->post('http://bill.xlinkbd.net:8081/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user, 'web');
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('http://bill.xlinkbd.net:8081/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }
}
