<?php

namespace Tests\Feature;

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Style\Style;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class FilamentXlsxExportIntegrationTest extends TestCase
{
    public function test_filament_xlsx_job_writes_a_valid_styled_workbook(): void
    {
        Storage::fake('local');

        $export = new Export();
        $export->setAttribute('id', 73421);
        $export->setAttribute('file_disk', 'local');
        $export->setAttribute('file_name', 'subscriber-export');

        $exporter = new class($export, [], []) extends Exporter
        {
            public static function getColumns(): array
            {
                return [];
            }

            public static function getCompletedNotificationBody(Export $export): string
            {
                return 'Completed';
            }

            public function getXlsxCellStyle(): ?Style
            {
                return new Style(fontBold: true);
            }
        };

        $export->setAttribute('exporter', $exporter::class);

        Storage::disk('local')->put('filament_exports/73421/headers.csv', "Subscriber ID,Full Name\n");
        Storage::disk('local')->put('filament_exports/73421/chunk-000.csv', "SUB-0001,Regression Subscriber\n");

        (new CreateXlsxFile($export, [
            'subscriber_id' => 'Subscriber ID',
            'full_name' => 'Full Name',
        ]))->handle();

        $path = 'filament_exports/73421/subscriber-export.xlsx';

        $this->assertTrue(Storage::disk('local')->exists($path));

        $spreadsheet = IOFactory::load(Storage::disk('local')->path($path));

        try {
            $sheet = $spreadsheet->getActiveSheet();

            $this->assertSame([
                ['Subscriber ID', 'Full Name'],
                ['SUB-0001', 'Regression Subscriber'],
            ], $sheet->toArray());

            $this->assertTrue($sheet->getStyle('A2')->getFont()->getBold());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
