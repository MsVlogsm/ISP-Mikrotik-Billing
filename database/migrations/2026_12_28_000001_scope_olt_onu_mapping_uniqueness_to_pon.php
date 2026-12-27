<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'olt_onu_customer_mappings';

    private const LEGACY_INDEX = 'olt_onu_customer_mappings_olt_device_id_onu_id_unique';

    private const PON_INDEX = 'olt_onu_mappings_olt_pon_onu_unique';

    public function up(): void
    {
        if (Schema::hasIndex(self::TABLE, self::LEGACY_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_INDEX);
            });
        }

        if (! Schema::hasIndex(self::TABLE, ['olt_device_id', 'pon_port', 'onu_id'], 'unique')) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['olt_device_id', 'pon_port', 'onu_id'], self::PON_INDEX);
            });
        }
    }

    public function down(): void
    {
        $hasRepeatedOnuIdsAcrossPons = DB::table(self::TABLE)
            ->select('olt_device_id', 'onu_id')
            ->whereNotNull('onu_id')
            ->groupBy('olt_device_id', 'onu_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasRepeatedOnuIdsAcrossPons) {
            throw new RuntimeException('Cannot restore the legacy OLT/ONU unique index while ONU IDs are present on multiple PON ports.');
        }

        if (Schema::hasIndex(self::TABLE, self::PON_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::PON_INDEX);
            });
        }

        if (! Schema::hasIndex(self::TABLE, self::LEGACY_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['olt_device_id', 'onu_id'], self::LEGACY_INDEX);
            });
        }
    }
};
