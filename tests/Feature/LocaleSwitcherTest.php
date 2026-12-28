<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocaleSwitcherTest extends TestCase
{
    public function test_bengali_language_route_persists_the_main_site_locale(): void
    {
        $this->from('/')->get('/lang/bn')
            ->assertRedirect('/');

        $this->assertSame('bn', session('main_site_locale'));
    }

    public function test_english_language_route_persists_the_main_site_locale(): void
    {
        $this->withSession(['main_site_locale' => 'bn'])
            ->from('/')->get('/lang/en')
            ->assertRedirect('/');

        $this->assertSame('en', session('main_site_locale'));
    }

    public function test_guest_login_renders_the_inline_language_switcher_and_bengali_copy(): void
    {
        $this->withSession(['main_site_locale' => 'bn'])
            ->get('/login')
            ->assertOk()
            ->assertSee('xlink-language-switcher__toggle', false)
            ->assertSee('/lang/bn', false)
            ->assertSee('নেটওয়ার্ক ড্যাশবোর্ড')
            ->assertDontSee('xlink-standalone-language', false);
    }

    public function test_unsupported_locale_does_not_replace_the_current_locale(): void
    {
        $this->withSession(['main_site_locale' => 'bn'])
            ->from('/')->get('/lang/fr')
            ->assertRedirect('/');

        $this->assertSame('bn', session('main_site_locale'));
    }
}
