<?php

namespace Tests\Feature;

use App\Models\ServiceDistrict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoverageAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_coverage_lookup_returns_the_configured_city_status(): void
    {
        $district = ServiceDistrict::create([
            'name' => 'Dhaka City', 'code' => 'DHK', 'division_name' => 'Dhaka',
            'coverage_status' => 'available', 'coverage_note' => 'Selected service zones are connected.',
            'is_active' => true,
        ]);

        $this->get(route('coverage.index', ['division' => 'Dhaka', 'city_id' => $district->id]))
            ->assertOk()->assertSee('Minimalist Coverage Engine')->assertSee('Service Available')
            ->assertSee('Selected service zones are connected.');
    }

    public function test_unconfigured_city_does_not_claim_service_is_unavailable(): void
    {
        $district = ServiceDistrict::create([
            'name' => 'Gazipur', 'code' => 'GZP', 'division_name' => 'Dhaka',
            'coverage_status' => null, 'is_active' => true,
        ]);

        $this->get(route('coverage.index', ['division' => 'Dhaka', 'city_id' => $district->id]))
            ->assertOk()->assertSee('Please Contact Us to Confirm')->assertSee('not been configured');
    }

    public function test_inactive_districts_are_not_exposed_on_public_coverage_lookup(): void
    {
        ServiceDistrict::create([
            'name' => 'Inactive City', 'division_name' => 'Dhaka',
            'coverage_status' => 'available', 'is_active' => false,
        ]);

        $this->get(route('coverage.index'))->assertOk()->assertDontSee('Inactive City');
    }
}
