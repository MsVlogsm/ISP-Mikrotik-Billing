<?php

namespace Tests\Feature;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\TestCase;

class SimpleExcelReaderFormatRegressionTest extends TestCase
{
    public function test_simple_excel_reader_parses_csv_and_xlsx_files(): void
    {
        foreach (['csv', 'xlsx'] as $format) {
            $temporaryBase = tempnam(sys_get_temp_dir(), 'xlink-import-format-');
            $this->assertNotFalse($temporaryBase);
            $path = $temporaryBase.'.'.$format;
            unlink($temporaryBase);

            try {
                if ($format === 'csv') {
                    file_put_contents(
                        $path,
                        '"PPPoE Username","Customer Unique ID"'.PHP_EOL.
                        '"format-regression-user","FC-READER-01"'.PHP_EOL
                    );
                } else {
                    $spreadsheet = new Spreadsheet();
                    $spreadsheet->getActiveSheet()->fromArray([
                        ['PPPoE Username', 'Customer Unique ID'],
                        ['format-regression-user', 'FC-READER-01'],
                    ], null, 'A1');

                    $writer = $format === 'xlsx'
                        ? new Xlsx($spreadsheet)
                        : new Ods($spreadsheet);

                    $writer->save($path);
                    $spreadsheet->disconnectWorksheets();
                }

                $this->assertSame([
                    [
                        'PPPoE Username' => 'format-regression-user',
                        'Customer Unique ID' => 'FC-READER-01',
                    ],
                ], SimpleExcelReader::create($path)->getRows()->toArray(), strtoupper($format).' import failed.');
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
