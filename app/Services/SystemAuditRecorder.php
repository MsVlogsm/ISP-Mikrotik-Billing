<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Throwable;
use WeakMap;

class SystemAuditRecorder
{
    private const REQUEST_ID_ATTRIBUTE = 'xlink.audit.request_id';

    private const IGNORED_TABLES = [
        'activity_log',
        'undo_batches',
        'undo_changes',
        'user_login_logs',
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
        'mikrotik_logs',
        'network_topology_map_snapshots',
    ];

    private const IGNORED_FIELDS = [
        'created_at',
        'updated_at',
        'last_seen_at',
        'last_polled_at',
        'last_poll_at',
        'last_status_check',
        'last_heartbeat_at',
        'last_logged_out',
        'last_caller_id',
        'last_disconnect_reason',
        'uptime',
        'downtime',
        'login_count',
        'ppp_remote_ip',
        'rx_power',
        'tx_power',
        'rx_dbm',
        'tx_dbm',
        'current_rx',
        'current_tx',
        'bytes_in',
        'bytes_out',
        'traffic_in',
        'traffic_out',
    ];

    private const SENSITIVE_FIELD_PATTERN = '/(?:password|secret|token|api[_-]?key|client[_-]?secret|credential|otp|pin|community|radius|two_factor|remember_token|private_key|access_key|refresh_token|authorization|cookie|session_id|salt)/i';

    private WeakMap $snapshots;

    public function __construct()
    {
        $this->snapshots = new WeakMap();
    }

    public function captureBefore(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $this->shouldAudit($model)) {
            return;
        }

        $actor = $this->currentActor();

        $this->snapshots[$model] = [
            'operation' => $model->exists ? 'updated' : 'created',
            'before' => $model->exists ? $model->getRawOriginal() : [],
            'actor_model' => $actor,
            'actor' => $this->actorSnapshot($actor),
            'request' => $this->requestSnapshot(),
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

        if ($context['operation'] === 'created') {
            $before = [];
            $after = $this->safeValues($model->getAttributes());
        } else {
            [$before, $after] = $this->changedValues($context['before'], $model->getAttributes());
            $before = $this->safeValues($before);
            $after = $this->safeValues($after);
        }

        if ($before === [] && $after === []) {
            return;
        }

        $this->writeActivity($model, $context, $context['operation'], $before, $after);
    }

    public function captureBeforeDelete(string $eventName, array $models): void
    {
        $model = $models[0] ?? null;

        if (! $this->shouldAudit($model)) {
            return;
        }

        $actor = $this->currentActor();

        $this->snapshots[$model] = [
            'operation' => 'deleted',
            'before' => $model->getRawOriginal(),
            'actor_model' => $actor,
            'actor' => $this->actorSnapshot($actor),
            'request' => $this->requestSnapshot(),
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

        if ($model->exists) {
            [$before, $after] = $this->changedValues($context['before'], $model->getAttributes());
            $before = $this->safeValues($before);
            $after = $this->safeValues($after);
        } else {
            $before = $this->safeValues($context['before']);
            $after = [];
        }

        $this->writeActivity($model, $context, 'deleted', $before, $after);
    }

    private function shouldAudit(mixed $model): bool
    {
        if (! $model instanceof Model) {
            return false;
        }

        $isApplicationModel = str_starts_with(get_class($model), 'App\\Models\\');
        $isAccessControlModel = $model instanceof \Spatie\Permission\Models\Role
            || $model instanceof \Spatie\Permission\Models\Permission;

        return ($isApplicationModel || $isAccessControlModel)
            && ! in_array($model->getTable(), self::IGNORED_TABLES, true);
    }

    private function currentActor(): ?Model
    {
        try {
            $actor = Auth::user();

            if (! $actor) {
                $actor = Auth::guard('ppp')->user();
            }

            return $actor instanceof Model ? $actor : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function actorSnapshot(?Model $actor): array
    {
        if (! $actor) {
            return [
                'type' => 'system',
                'id' => null,
                'name' => app()->runningInConsole() ? 'System / CLI' : 'System / Unauthenticated',
                'email' => null,
                'roles' => [],
            ];
        }

        $roles = [];

        try {
            if (method_exists($actor, 'getRoleNames')) {
                $roles = $actor->getRoleNames()->all();
            }
        } catch (Throwable) {
            $roles = [];
        }

        $name = $actor->getAttribute('name')
            ?? $actor->getAttribute('username')
            ?? $actor->getAttribute('email')
            ?? class_basename($actor).' #'.$actor->getKey();

        return [
            'type' => get_class($actor),
            'id' => (string) $actor->getAuthIdentifier(),
            'name' => (string) $name,
            'email' => $actor->getAttribute('email'),
            'roles' => $roles,
        ];
    }

    private function requestSnapshot(): array
    {
        $request = request();
        $isConsole = app()->runningInConsole();
        $route = $request->route();
        $routeName = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;

        return [
            'request_id' => $this->requestId($request, $isConsole),
            'source' => $isConsole ? 'console' : 'http',
            'ip' => $isConsole ? null : $request->ip(),
            'user_agent' => $isConsole ? null : Str::limit((string) $request->userAgent(), 1000, ''),
            'method' => $isConsole ? 'CLI' : $request->method(),
            'path' => $isConsole ? 'console' : $request->path(),
            'route_name' => $routeName,
            'livewire_actions' => $this->livewireActions($request->input('components', [])),
        ];
    }

    private function requestId($request, bool $isConsole): string
    {
        if ($isConsole) {
            return (string) Str::uuid();
        }

        $requestId = $request->attributes->get(self::REQUEST_ID_ATTRIBUTE);

        if (! is_string($requestId) || $requestId === '') {
            $requestId = (string) Str::uuid();
            $request->attributes->set(self::REQUEST_ID_ATTRIBUTE, $requestId);
        }

        return $requestId;
    }

    private function livewireActions(mixed $components): array
    {
        if (! is_array($components)) {
            return [];
        }

        $actions = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $snapshot = $component['snapshot'] ?? null;
            $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : (is_array($snapshot) ? $snapshot : []);
            $componentName = (string) data_get($snapshot, 'memo.name', '');

            foreach (($component['calls'] ?? []) as $call) {
                $method = is_array($call) ? (string) ($call['method'] ?? '') : '';

                if ($method !== '') {
                    $actions[] = $componentName !== '' ? $componentName.'@'.$method : $method;
                }
            }
        }

        return array_values(array_unique($actions));
    }

    private function changedValues(array $before, array $after): array
    {
        $oldValues = [];
        $newValues = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $key) {
            if (in_array((string) $key, self::IGNORED_FIELDS, true)) {
                continue;
            }

            $oldExists = array_key_exists($key, $before);
            $newExists = array_key_exists($key, $after);
            $oldValue = $oldExists ? $before[$key] : null;
            $newValue = $newExists ? $after[$key] : null;

            if ($oldExists !== $newExists || ! $this->sameValue($oldValue, $newValue)) {
                $oldValues[$key] = $oldValue;
                $newValues[$key] = $newValue;
            }
        }

        return [$oldValues, $newValues];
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
        $safe = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;

            if (in_array($key, self::IGNORED_FIELDS, true)) {
                continue;
            }

            $safe[$key] = $this->redactValue($key, $value);
        }

        return $safe;
    }

    private function redactValue(string $key, mixed $value): mixed
    {
        if (preg_match(self::SENSITIVE_FIELD_PATTERN, $key) === 1) {
            return '[REDACTED]';
        }

        if (is_array($value)) {
            $safe = [];

            foreach ($value as $nestedKey => $nestedValue) {
                $safe[(string) $nestedKey] = $this->redactValue((string) $nestedKey, $nestedValue);
            }

            return $safe;
        }

        if (is_string($value)) {
            $trimmed = ltrim($value);

            if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = json_decode($value, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $this->redactValue($key, $decoded);
                }
            }
        }

        if (is_resource($value)) {
            return '[BINARY OMITTED]';
        }

        if (is_object($value)) {
            return method_exists($value, '__toString') ? (string) $value : '[COMPLEX VALUE OMITTED]';
        }

        return $value;
    }

    private function writeActivity(Model $model, array $context, string $operation, array $before, array $after): void
    {
        try {
            if (! config('activitylog.enabled', true)) {
                return;
            }

            $connection = config('activitylog.database_connection') ?: config('database.default');
            $table = config('activitylog.table_name', 'activity_log');

            if (! Schema::connection($connection)->hasTable($table)) {
                return;
            }

            $subjectId = $model->getKey();
            $subjectLabel = $this->subjectLabel($model);

            $properties = [
                'attributes' => $after,
                'old' => $before,
                'audit' => [
                    'actor' => $context['actor'],
                    'request' => $context['request'],
                    'subject' => [
                        'model' => get_class($model),
                        'table' => $model->getTable(),
                        'id' => $subjectId === null ? null : (string) $subjectId,
                        'label' => $subjectLabel,
                    ],
                ],
            ];

            $description = trim(Str::headline($operation).' '.class_basename($model).' '.$subjectLabel);
            $logger = activity('audit')
                ->event($operation)
                ->withProperties($properties);

            if ($subjectId !== null) {
                $logger->performedOn($model);
            }

            if ($context['actor_model'] instanceof Model) {
                $logger->causedBy($context['actor_model']);
            }

            $logger->log(Str::limit($description, 255, ''));
        } catch (Throwable $exception) {
            Log::critical('Failed to persist a system audit record.', [
                'model' => get_class($model),
                'record_id' => $model->getKey(),
                'operation' => $operation,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function subjectLabel(Model $model): string
    {
        $identifier = $model->getAttribute('customer_unique_id')
            ?? $model->getAttribute('code')
            ?? $model->getAttribute('username')
            ?? $model->getAttribute('name')
            ?? $model->getKey();

        $name = $model->getAttribute('customer_name')
            ?? $model->getAttribute('title')
            ?? null;

        $label = (string) ($identifier ?? '');

        if ($name !== null && $name !== '' && $name !== $label) {
            $label = trim($label.' — '.$name);
        }

        return $label;
    }
}
