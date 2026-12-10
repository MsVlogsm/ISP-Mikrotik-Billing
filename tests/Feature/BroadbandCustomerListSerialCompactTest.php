<?php

namespace Tests\Feature;

use Tests\TestCase;

class BroadbandCustomerListSerialCompactTest extends TestCase
{
    public function test_broadband_customer_list_displays_serial_numbers_and_uses_compact_rows(): void
    {
        $view = file_get_contents(resource_path('views/xlink/broadband/customer-list.blade.php'));

        $this->assertStringContainsString('<th>SL</th><th>CID</th>', $view);
        $this->assertStringContainsString('{{ $customers->firstItem() + $loop->index }}</td>', $view);
        $this->assertStringContainsString("broadband-customer-table--due-compact' : 'table-sm'", $view);
        $this->assertStringContainsString('<td colspan="14"', $view);
    }
}
