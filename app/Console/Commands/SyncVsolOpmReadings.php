<?php

namespace App\Console\Commands;

use App\Models\NetworkInventoryDevice;
use App\Models\OltOnuCustomerMapping;
use App\Services\Olt\OltReadOnlyAdapterManager;
use App\Services\Olt\VsolSshOpmCollector;
use Illuminate\Console\Command;

class SyncVsolOpmReadings extends Command
{
    protected $signature = 'olt:sync-opm-readings {--device= : OLT device ID}';

    protected $description = 'Collect VSOL optical readings over read-only CLI and refresh existing PON-scoped ONU mappings only';

    public function handle(
        OltReadOnlyAdapterManager $manager,
        VsolSshOpmCollector $collector,
    ): int {
        $query = NetworkInventoryDevice::query()
            ->where('type', 'olt')
            ->where('vendor', 'VSOL')
            ->where('is_active', true)
            ->orderBy('id');

        if ($this->option('device')) {
            $query->whereKey((int) $this->option('device'));
        }

        $devices = $query->get();
        if ($devices->isEmpty()) {
            $this->warn('No active VSOL OLT devices matched. No SNMP or SSH requests were sent.');

            return $this->option('device') ? self::FAILURE : self::SUCCESS;
        }

        $failed = 0;
        $updatedTotal = 0;

        foreach ($devices as $device) {
            $inventory = $manager->read($device);
            if (
                ($inventory['ok'] ?? false) !== true
                || data_get($inventory, 'meta.read_only') !== true
                || data_get($inventory, 'meta.writes_performed') !== false
            ) {
                $failed++;
                $this->error("OLT #{$device->id} {$device->name}: read-only SNMP inventory was not verified; no OPM data was written.");

                continue;
            }

            $baseOnus = array_values(array_filter((array) ($inventory['onus'] ?? []), 'is_array'));
            if ($baseOnus === []) {
                $failed++;
                $this->error("OLT #{$device->id} {$device->name}: no normalized ONU rows were returned; no OPM data was written.");

                continue;
            }

            $opm = $collector->collect($device, $baseOnus);
            if (
                ($opm['ok'] ?? false) !== true
                || data_get($opm, 'meta.read_only') !== true
                || data_get($opm, 'meta.writes_performed') !== false
            ) {
                $failed++;
                $this->error("OLT #{$device->id} {$device->name}: read-only SSH OPM collection was not verified. ".($opm['message'] ?? 'No usable OPM response.'));

                continue;
            }

            $mappings = OltOnuCustomerMapping::query()
                ->where('olt_device_id', $device->id)
                ->get()
                ->keyBy(fn ($mapping) => trim((string) $mapping->pon_port).'|'.trim((string) $mapping->onu_id));

            $sampledAt = now();
            $updated = 0;
            $unmapped = 0;
            $invalid = 0;
            $seenKeys = [];

            foreach ((array) ($opm['onus'] ?? []) as $onu) {
                if (! is_array($onu) || ($onu['opm_source'] ?? null) !== 'vsol-cli-ssh') {
                    continue;
                }

                $pon = trim((string) ($onu['pon_port'] ?? $onu['ponPort'] ?? $onu['pon'] ?? ''));
                $onuId = trim((string) ($onu['onu_id'] ?? $onu['onuId'] ?? $onu['id'] ?? ''));
                $rx = $onu['rx_power'] ?? null;
                $tx = $onu['tx_power'] ?? null;

                if (
                    $pon === ''
                    || $onuId === ''
                    || ! is_numeric($rx)
                    || ! is_numeric($tx)
                    || ! is_finite((float) $rx)
                    || ! is_finite((float) $tx)
                ) {
                    $invalid++;

                    continue;
                }

                $identity = $pon.'|'.$onuId;
                if (isset($seenKeys[$identity])) {
                    continue;
                }
                $seenKeys[$identity] = true;

                $mapping = $mappings->get($identity);
                if (! $mapping) {
                    $unmapped++;

                    continue;
                }

                $mapping->forceFill([
                    'rx_power' => (float) $rx,
                    'tx_power' => (float) $tx,
                    'opm_source' => 'vsol-cli-ssh',
                    'opm_last_seen_at' => $sampledAt,
                ])->save();

                $updated++;
            }

            if ($updated === 0) {
                $failed++;
                $this->error("OLT #{$device->id} {$device->name}: SSH returned no fresh OPM rows matching existing PON/ONU mappings. No mapping identities were changed.");

                continue;
            }

            $updatedTotal += $updated;
            $this->line("OLT #{$device->id} {$device->name}: refreshed {$updated} existing ONU OPM mappings; {$unmapped} readings had no exact mapping; {$invalid} rows were invalid.");
        }

        $this->info("VSOL OPM sync complete: {$updatedTotal} mapping rows refreshed, {$failed} OLT poll(s) failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
