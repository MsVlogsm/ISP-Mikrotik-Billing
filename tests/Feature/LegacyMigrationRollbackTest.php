<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyMigrationRollbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_payment_submission_rollback_preserves_the_legacy_table(): void
    {
        $this->assertTrue(Schema::hasTable('customer_payment_submissions'));

        DB::table('migrations')->updateOrInsert(
            ['migration' => '2026_12_04_000003_add_manual_payment_submissions_and_coverage_fields'],
            ['batch' => 1]
        );

        $migration = require database_path('migrations/2026_12_07_000013_create_customer_payment_submissions_table.php');
        $migration->down();

        $this->assertTrue(Schema::hasTable('customer_payment_submissions'));
    }

}
