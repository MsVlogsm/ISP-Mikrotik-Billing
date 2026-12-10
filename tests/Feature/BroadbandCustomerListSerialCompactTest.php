<?php

namespace Tests\Feature;

use Tests\TestCase;

class BroadbandCustomerListSerialCompactTest extends TestCase
{
    public function test_broadband_customer_list_displays_serial_numbers_and_uses_compact_rows(): void
    {
        $view = file_get_contents(resource_path('views/xlink/broadband/customer-list.blade.php'));

        $this->assertStringContainsString('<th aria-sort=', $view);
        $this->assertStringContainsString('</a></th><th>CID</th>', $view);
        $this->assertStringContainsString('{{ $customers->firstItem() + $loop->index }}</td>', $view);
        $this->assertStringContainsString("broadband-customer-table--due-compact' : 'table-sm'", $view);
        $this->assertStringContainsString('<td colspan="14"', $view);
    }

    public function test_broadband_customer_list_can_toggle_serial_order_ascending_and_descending(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/BroadbandController.php'));
        $view = file_get_contents(resource_path('views/xlink/broadband/customer-list.blade.php'));

        $this->assertStringContainsString("\$slDirection = \$request->input('sl_direction') === 'asc' ? 'asc' : 'desc';", $controller);
        $this->assertStringContainsString("\$query->orderBy('id', \$slDirection)->paginate(\$rows)->withQueryString();", $controller);
        $this->assertStringContainsString("'slDirection' => \$slDirection", $controller);
        $this->assertStringContainsString("request()->fullUrlWithQuery(['sl_direction' => \$nextSlDirection, 'page' => null])", $view);
        $this->assertSame(2, substr_count($view, 'aria-sort="{{ $slDirection ==='));
        $this->assertStringContainsString('Sort serial high to low', $view);
        $this->assertStringContainsString('Sort serial low to high', $view);
    }
}
