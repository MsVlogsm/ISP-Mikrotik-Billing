<?php

namespace Tests\Feature;

use App\Models\PPPSecrets;
use App\Models\RouterList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerImportSpreadsheetFormatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);
        Storage::fake('local');
    }

    public function test_customer_bulk_import_preview_validate_and_commit_supports_csv_xlsx_xls_and_ods(): void
    {
        $router = RouterList::create([
            'router_name' => 'Spreadsheet Format Regression Router',
            'ip_address' => '192.0.2.91',
            'username' => 'spreadsheet-router-user',
            'password' => 'spreadsheet-router-password',
            'action' => 'connected',
        ]);

        $headers = [
            'PPPoE Username',
            'Customer Unique ID',
            'Customer Name',
            'Mobile',
            'Alternative Mobile',
            'Address',
        ];

        foreach (['csv', 'xlsx', 'xls', 'ods'] as $format) {
            $username = 'format-regression-'.$format;
            $customerId = 'FORMAT-REGRESSION-'.strtoupper($format);
            $values = [
                $username,
                $customerId,
                'Spreadsheet Regression '.strtoupper($format),
                '01700000123',
                '01800000123',
                'Format Regression Address',
            ];

            PPPSecrets::create([
                'router_name' => $router->router_name,
                'username' => $username,
                'password' => 'spreadsheet-test-password',
                'service' => 'pppoe',
                'status' => 'active',
            ]);

            $file = UploadedFile::fake()->createWithContent(
                'customers.'.$format,
                $this->makeSpreadsheetFixture($format, $headers, $values),
            );

            $this->from(route('customer-bulk-import'))
                ->post(route('customer-bulk-import.preview'), ['file' => $file])
                ->assertRedirect(route('customer-bulk-import'))
                ->assertSessionHasNoErrors();

            $this->assertSame($headers, session('customer_bulk_import_headers'));
            $this->assertSame($customerId, session('customer_bulk_import_preview_rows.0.Customer Unique ID'));

            $this->post(route('customer-bulk-import.validate'), [
                'mapping' => [
                    'username' => 'PPPoE Username',
                    'customer_unique_id' => 'Customer Unique ID',
                    'customer_name' => 'Customer Name',
                    'mobile' => 'Mobile',
                    'alternative_mobile' => '',
                    'address' => 'Address',
                ],
            ])->assertRedirect(route('customer-bulk-import'));

            $this->assertSame(1, session('customer_bulk_import_summary.valid'));

            $this->post(route('customer-bulk-import.commit'))
                ->assertRedirect(route('customer-bulk-import'))
                ->assertSessionHas('bulk_import_success');

            $this->assertDatabaseHas('customers_infos', [
                'customer_unique_id' => $customerId,
                'customer_name' => 'Spreadsheet Regression '.strtoupper($format),
                'mobile' => '01700000123',
            ]);
        }
    }

    public function test_customer_bulk_import_rejects_xls_and_ods_workbooks_that_exceed_memory_limits(): void
    {
        foreach ([
            ['xls', 10002, 2],
            ['ods', 10002, 2],
            ['ods', 1, 101],
            ['ods', 10002, 10],
        ] as [$format, $rows, $columns]) {
            $file = UploadedFile::fake()->createWithContent(
                'oversized.'.$format,
                $this->makeOversizedSpreadsheetFixture($format, $rows, $columns),
            );

            $this->from(route('customer-bulk-import'))
                ->post(route('customer-bulk-import.preview'), ['file' => $file])
                ->assertRedirect(route('customer-bulk-import'))
                ->assertSessionHasErrors('file');

            $error = session('errors')->getBag('default')->first('file');
            $this->assertStringContainsString('import size limit', $error);
        }
    }

    private function makeOversizedSpreadsheetFixture(string $format, int $rows, int $columns): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValueExplicit('A1', 'PPPoE Username', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B1', 'Customer Unique ID', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('A2', 'oversized-user', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B2', 'OVERSIZED-CUSTOMER', DataType::TYPE_STRING);
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        $sheet->setCellValueExplicit($lastColumn.$rows, 'oversized-boundary', DataType::TYPE_STRING);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'customer-import-oversized-');

        try {
            $writer = $format === 'xls'
                ? new Xls($spreadsheet)
                : new Ods($spreadsheet);

            $writer->save($temporaryPath);

            return file_get_contents($temporaryPath);
        } finally {
            @unlink($temporaryPath);
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function makeSpreadsheetFixture(string $format, array $headers, array $values): string
    {
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'w+b');
            fputcsv($stream, $headers);
            fputcsv($stream, $values);
            rewind($stream);
            $content = stream_get_contents($stream);
            fclose($stream);

            return $content;
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ([$headers, $values] as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
            }
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'customer-import-format-');

        try {
            $writer = match ($format) {
                'xlsx' => new Xlsx($spreadsheet),
                'xls' => new Xls($spreadsheet),
                default => new Ods($spreadsheet),
            };

            $writer->save($temporaryPath);

            return file_get_contents($temporaryPath);
        } finally {
            @unlink($temporaryPath);
            $spreadsheet->disconnectWorksheets();
        }
    }
}
