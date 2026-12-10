<?php

namespace Tests\Feature;

use Tests\TestCase;

class CustomerListMobileSelectionTest extends TestCase
{
    public function test_customer_list_keeps_select_all_and_pagination_inside_the_mobile_table_layout(): void
    {
        $view = file_get_contents(resource_path('views/livewire/customer-list.blade.php'));

        $this->assertStringContainsString('customer-table-container', $view);
        $this->assertStringContainsString('scrollX: true', $view);
        $this->assertStringContainsString("rowId: 'customer_unique_id'", $view);
        $this->assertStringContainsString("headerCheckbox: 'select-page'", $view);
        $this->assertStringContainsString('table.rows({ selected: true }).data().toArray()', $view);
        $this->assertStringNotContainsString("$('.customer-select:checked')", $view);
        $this->assertStringContainsString('flex-wrap: wrap', $view);
    }
}
