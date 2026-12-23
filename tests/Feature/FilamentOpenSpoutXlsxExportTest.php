<?php

namespace Tests\Feature;

use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Style\Style;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\TestCase;

class OpenSpoutFiveIntegrationTestExporter extends Exporter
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
}

class FilamentOpenSpoutXlsxExportTest extends TestCase
{
    public function test_filament_export_job_writes_readable_xlsx_with_cell_styles(): void
    {
        Storage::fake('local');

        $exportId = 928374;
        $directory = 'filament_exports/'.$exportId;
        $disk = Storage::disk('local');

        $disk->put($directory.'/headers.csv', '"Customer ID","Customer Name"'.PHP_EOL);
        $disk->put($directory.'/page-1.csv', '"FC-OPENSP0UT-01","OpenSpout Export Test"'.PHP_EOL);

        $export = (new Export)->forceFill([
            'id' => $exportId,
            'file_disk' => 'local',
            'file_name' => 'subscriber-export',
            'exporter' => OpenSpoutFiveIntegrationTestExporter::class,
            'total_rows' => 1,
            'processed_rows' => 1,
        ]);

        (new CreateXlsxFile($export, [
            'customer_id' => 'Customer ID',
            'customer_name' => 'Customer Name',
        ]))->handle();

        $xlsxPath = $disk->path($directory.'/subscriber-export.xlsx');

        $this->assertFileExists($xlsxPath);
        $this->assertSame([
            [
                'Customer ID' => 'FC-OPENSP0UT-01',
                'Customer Name' => 'OpenSpout Export Test',
            ],
        ], SimpleExcelReader::create($xlsxPath)->getRows()->toArray());
    }
}
