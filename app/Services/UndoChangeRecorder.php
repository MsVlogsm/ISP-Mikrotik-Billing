<?php

namespace App\Services;

use App\Models\UndoBatch;
use App\Models\UndoChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WeakMap;

class UndoChangeRecorder
{
    private const REQUEST_BATCH_KEY = 'xlink.undo.batch_uuid';

    private const IGNORED_TABLES = [
        'activity_log',
        'undo_batches',
        'undo_changes',
        'user_login_logs',
        'login_logs',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'failed_jobs',
        'job_batches',
        'notifications',
        'password_reset_tokens',
        'personal_access_tokens',
        'migrations',
    ];

    private const NON_REVERSIBLE_TABLES = [
        'billing_infos',
        'collection_summaries',
        'payment_summaries',
        'customer_advance_transactions',
        'customer_advance_ledger_entries',
        'isp_expenses',
        'reseller_wallet_transactions',
        'main_site_data',
        'company_mail_settings',
        'mikrotik_pending_actions',
        'network_alarm_events',
        'network_optical_audits',
        'olt_onu_customer_mappings',
        'olt_provisioning_audits',
        'onu_mac_ledgers',
        'ppp_secrets',
        'router_lists',
    ];

    private const NON_REVERSIBLE_FIELD_PATTERN = '/(^|_)(?:status|state|password|secret|token|api_key|client_secret|credential|otp|pin|snmp|community|radius|username|ppp|router|mikrotik|olt|onu|mac|ip_address|balance|amount|paid|due|advance|discount|invoice|payment|collection|transaction|wallet|ledger|refund|payout|expiry|commission|charge|price|cost|rent|credit|rate|expires|auto_disable|package|profile|service|speed|bandwidth|connection|active|enabled|disabled|role|permission|cid|unique_id|identifier)(_|$)/i';

    private const NON_REVERSIBLE_PREFIXES = [
        'payment',
        'payments',
        'transaction',
        'bandwidth_',
        'collection',
        'collections',
        'billing',
        'customer_advance',
        'reseller_wallet',
        'wallet',
        'ledger',
        'invoice',
        'expense',
        'refund',
        'payout',
        'voucher',
        'mikrotik',
        'router_',
        'olt_',
        'onu_',
        'network_',
        'device_',
        'optical_',
        'bridge_fdb',
        'stock_',
        'inventory_transaction',
    ];

    private const NON_REVERSIBLE_DELETE_TABLES = [
        'customers_infos',
        'users',
    ];

    private WeakMap $snapshots;

    public function __construct()
    {
        $this->snapshots = new WeakMap();
    }

    public function captureBefore(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $model instanceof Model || ! $this->isApplicationModel($model) || $this->isIgnoredTable($model->getTable())) {
            return;
        }

        $actor = $this->currentActor();

        if ($actor === null) {
            return;
        }

        $this->snapshots[$model] = [
            'actor' => $actor,
            'operation' => $model->exists ? 'updated' : 'created',
            'before' => $model->exists ? $model->getRawOriginal() : [],
            'connection' => $model->getConnectionName() ?: config('database.default'),
        ];
    }

    public function recordSaved(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $model instanceof Model || ! isset($this->snapshots[$model])) {
            return;
        }

        $context = $this->snapshots[$model];
        unset($this->snapshots[$model]);

        $after = $model->getAttributes();
        $table = $model->getTable();

        if ($context['operation'] === 'created') {
            if ($this->isNonReversibleTable($table) || $this->hasNonReversibleFields(array_keys($after))) {
                $this->markNonUndoable($model, $context, 'This change affects financial, security, or external service state and requires its dedicated reversal process.');
                return;
            }

            $safeAfter = $this->safeValues($after);

            if ($safeAfter === []) {
                return;
            }

            $this->recordChange($model, $context, 'created', [], $safeAfter);
            return;
        }

        [$beforeValues, $afterValues] = $this->changedValues($context['before'], $after);

        if ($afterValues === []) {
            return;
        }

        if (
            $this->isNonReversibleTable($table) ||
            $this->hasNonReversibleFields(array_keys($afterValues), $model->getKeyName()) ||
            $context['connection'] !== DB::getDefaultConnection()
        ) {
            $this->markNonUndoable($model, $context, 'This change affects financial, security, network, or external service state and requires its dedicated reversal process.');
            return;
        }

        $this->recordChange(
            $model,
            $context,
            'updated',
            $this->safeValues($beforeValues),
            $this->safeValues($afterValues),
        );
    }

    public function captureBeforeDelete(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $model instanceof Model || ! $this->isApplicationModel($model) || $this->isIgnoredTable($model->getTable())) {
            return;
        }

        $actor = $this->currentActor();

        if ($actor === null) {
            return;
        }

        $this->snapshots[$model] = [
            'actor' => $actor,
            'operation' => 'deleting',
            'before' => $model->getRawOriginal(),
            'connection' => $model->getConnectionName() ?: config('database.default'),
        ];
    }

    public function recordDeleted(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $model instanceof Model || ! isset($this->snapshots[$model])) {
            return;
        }

        $context = $this->snapshots[$model];
        unset($this->snapshots[$model]);

        if (
            ! $model->exists ||
            ! method_exists($model, 'trashed') ||
            ! $model->trashed() ||
            in_array($model->getTable(), self::NON_REVERSIBLE_DELETE_TABLES, true) ||
            $this->isNonReversibleTable($model->getTable()) ||
            $context['connection'] !== DB::getDefaultConnection()
        ) {
            $this->markNonUndoable($model, $context, 'Hard deletes and linked customer, financial, or external-service deletions cannot be restored safely by Global Undo.');
            return;
        }

        [$beforeValues, $afterValues] = $this->changedValues($context['before'], $model->getAttributes());

        if ($afterValues === [] || $this->hasNonReversibleFields(array_keys($afterValues), $model->getKeyName())) {
            $this->markNonUndoable($model, $context, 'This deletion includes fields that require a dedicated restore process.');
            return;
        }

        $this->recordChange(
            $model,
            $context,
            'updated',
            $this->safeValues($beforeValues),
            $this->safeValues($afterValues),
        );
    }

    private function currentActor(): ?array
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'getAuthIdentifier') || $user instanceof \App\Models\PPPSecrets) {
            return null;
        }

        return [
            'type' => get_class($user),
            'id' => (string) $user->getAuthIdentifier(),
        ];
    }

    private function isApplicationModel(Model $model): bool
    {
        return str_starts_with(get_class($model), 'App\\Models\\');
    }

    private function isIgnoredTable(string $table): bool
    {
        return in_array($table, self::IGNORED_TABLES, true)
            || str_starts_with($table, 'pulse_')
            || str_starts_with($table, 'telescope_');
    }

    private function isNonReversibleTable(string $table): bool
    {
        if (in_array($table, self::NON_REVERSIBLE_TABLES, true)) {
            return true;
        }

        foreach (self::NON_REVERSIBLE_PREFIXES as $prefix) {
            if (str_starts_with($table, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function hasNonReversibleFields(array $fields, ?string $primaryKey = null): bool
    {
        foreach ($fields as $field) {
            if (($primaryKey !== null && $field === $primaryKey) || preg_match(self::NON_REVERSIBLE_FIELD_PATTERN, (string) $field) === 1) {
                return true;
            }
        }

        return false;
    }

    private function changedValues(array $before, array $after): array
    {
        $beforeValues = [];
        $afterValues = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $key) {
            $oldExists = array_key_exists($key, $before);
            $newExists = array_key_exists($key, $after);
            $oldValue = $oldExists ? $before[$key] : null;
            $newValue = $newExists ? $after[$key] : null;

            if ($oldExists !== $newExists || ! $this->sameValue($oldValue, $newValue)) {
                $beforeValues[$key] = $oldValue;
                $afterValues[$key] = $newValue;
            }
        }

        return [$beforeValues, $afterValues];
    }

    private function sameValue(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === $right;
        }

        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left === (float) $right;
        }

        if (is_array($left) || is_array($right)) {
            return json_encode($left) === json_encode($right);
        }

        return (string) $left === (string) $right;
    }

    private function safeValues(array $values): array
    {
        return array_filter(
            $values,
            fn ($value, $key) => preg_match(self::NON_REVERSIBLE_FIELD_PATTERN, (string) $key) !== 1,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function batchFor(Model $model, array $context): UndoBatch
    {
        $request = request();
        $uuid = $request->attributes->get(self::REQUEST_BATCH_KEY);

        if (! is_string($uuid) || $uuid === '') {
            $uuid = (string) Str::uuid();
            $request->attributes->set(self::REQUEST_BATCH_KEY, $uuid);
        }

        $batch = UndoBatch::query()->firstOrCreate(
            ['uuid' => $uuid],
            [
                'causer_type' => $context['actor']['type'],
                'causer_id' => $context['actor']['id'],
                'label' => Str::limit(class_basename($model).' change', 160, ''),
                'status' => 'applied',
                'is_undoable' => true,
            ],
        );

        if ($batch->wasRecentlyCreated) {
            UndoBatch::query()
                ->where('causer_type', $context['actor']['type'])
                ->where('causer_id', $context['actor']['id'])
                ->where('status', 'undone')
                ->update(['status' => 'discarded']);
        }

        return $batch;
    }

    private function markNonUndoable(Model $model, array $context, string $reason): void
    {
        $batch = $this->batchFor($model, $context);

        if ($batch->is_undoable) {
            $batch->forceFill([
                'is_undoable' => false,
                'reason' => $reason,
            ])->save();
        }
    }

    private function recordChange(
        Model $model,
        array $context,
        string $operation,
        array $beforeValues,
        array $afterValues,
    ): void {
        if ($context['connection'] !== DB::getDefaultConnection()) {
            $this->markNonUndoable($model, $context, 'Changes made on a separate database connection are not supported by Global Undo.');
            return;
        }

        if ($beforeValues === [] && $afterValues === []) {
            return;
        }

        $key = $model->getKey();

        if ($key === null) {
            $this->markNonUndoable($model, $context, 'This record does not have a stable primary key and cannot be restored safely.');
            return;
        }

        $batch = $this->batchFor($model, $context);

        if (! $batch->is_undoable) {
            return;
        }

        $batch->changes()->create([
            'model_type' => get_class($model),
            'connection_name' => $context['connection'],
            'table_name' => $model->getTable(),
            'primary_key' => $model->getKeyName(),
            'primary_value' => (string) $key,
            'operation' => $operation,
            'before_values' => $beforeValues,
            'after_values' => $afterValues,
        ]);
    }
}
