<?php

namespace Tests\Unit;

use App\Services\Olt\VsolFirmwareVersion;
use PHPUnit\Framework\TestCase;

class VsolFirmwareVersionTest extends TestCase
{
    public function test_it_normalizes_the_exact_timestamped_vsol_build_to_its_release_family(): void
    {
        $this->assertSame('V1.0.2R', VsolFirmwareVersion::release('V1.0.2R_261019164011'));
        $this->assertTrue(VsolFirmwareVersion::matches('V1.0.2R_261019164011', 'V1.0.2R'));
    }

    public function test_it_does_not_accept_a_different_release_or_malformed_build_suffix(): void
    {
        $this->assertFalse(VsolFirmwareVersion::matches('V1.0.3R_261019164011', 'V1.0.2R'));
        $this->assertFalse(VsolFirmwareVersion::matches('V1.0.2R_261019', 'V1.0.2R'));
    }
}
