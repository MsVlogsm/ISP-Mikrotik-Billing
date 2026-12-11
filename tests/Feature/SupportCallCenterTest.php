<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupportCallCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_call_centre_requires_authentication(): void
    {
        $this->get(route('xlink.support-call-centre'))
            ->assertRedirect(route('login'));
    }

    public function test_super_admin_can_open_support_call_centre_with_empty_queue(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        $this->actingAs($user)
            ->get(route('xlink.support-call-centre'))
            ->assertOk()
            ->assertSee('X-Link Call Centre')
            ->assertSee('No calls are waiting.')
            ->assertSee('No callback requests are open.');
    }

    public function test_voice_logs_destination_opens_the_call_history_tab(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        $this->actingAs($user)
            ->get(route('xlink.support-call-centre', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Call history')
            ->assertDontSee('Waiting now');
    }
}
