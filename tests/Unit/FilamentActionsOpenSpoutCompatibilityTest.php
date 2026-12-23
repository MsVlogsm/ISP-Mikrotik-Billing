<?php

namespace Tests\Unit;

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use OpenSpout\Common\Entity\Style\Style;
use PHPUnit\Framework\TestCase;

class FilamentActionsOpenSpoutCompatibilityTest extends TestCase
{
    public function test_exporter_preserves_cell_style_with_openspout_five(): void
    {
        $exporter = new class(new Export, [], []) extends Exporter
        {
            public static function getColumns(): array
            {
                return [];
            }

            public static function getCompletedNotificationBody(Export $export): string
            {
                return 'Completed';
            }
        };

        $style = new Style(fontBold: true);
        $row = $exporter->makeXlsxRow(['subscriber-01'], $style);

        $this->assertSame('subscriber-01', $row->cells[0]->getValue());
        $this->assertSame($style, $row->cells[0]->style);
    }

    public function test_exporter_creates_unstyled_rows_with_openspout_five(): void
    {
        $exporter = new class(new Export, [], []) extends Exporter
        {
            public static function getColumns(): array
            {
                return [];
            }

            public static function getCompletedNotificationBody(Export $export): string
            {
                return 'Completed';
            }
        };

        $row = $exporter->makeXlsxRow(['subscriber-02']);

        $this->assertSame('subscriber-02', $row->cells[0]->getValue());
        $this->assertNull($row->cells[0]->style);
    }
}
