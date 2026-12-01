<?php

namespace App\Services;

use App\Models\UndoBatch;
use App\Models\UndoChange;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\DomainException;

class UndoManager
{
    public function undo(Authenticatable $user): UndoBatch
    {
        $batch = DB::transaction(function () use ($user) {
            $batch = $this->userBatches($user)
                ->where('status', 'applied')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $batch) {
                throw new \DomainException('There is no change available to undo.');
            }

            if (! $batch->is_undoable) {
                throw new \DomainException($batch->reason ?: 'The latest change requires a dedicated reversal process and cannot be undone automatically.');
            }

            $changes = $batch->changes()->orderByDesc('id')->get();

            if ($changes->isEmpty()) {
                throw new \DomainException('The latest change has no reversible record.');
            }

            foreach ($changes as $change) {
                $this->applyChange($change, true);
            }

            $batch->forceFill([
                'status' => 'undone',
                'undone_at' => now(),
                'redone_at' => null,
            ])->save();

            return $batch->fresh();
        }, 3);

        $this->forgetRequestBatch();

        return $batch;
    }

    public function redo(Authenticatable $user): UndoBatch
    {
        $batch = DB::transaction(function () use ($user) {
            $batch = $this->userBatches($user)
                ->where('status', 'undone')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $batch) {
                throw new \DomainException('There is no change available to redo.');
            }

            if (! $batch->is_undoable) {
                throw new \DomainException('This change cannot be redone automatically.');
            }

            $changes = $batch->changes()->orderBy('id')->get();

            if ($changes->isEmpty()) {
                throw new \DomainException('The selected change has no redo record.');
            }

            foreach ($changes as $change) {
                $this->applyChange($change, false);
            }

            $batch->forceFill([
                'status' => 'applied',
                'redone_at' => now(),
            ])->save();

            return $batch->fresh();
        }, 3);

        $this->forgetRequestBatch();

        return $batch;
    }

    private function userBatches(Authenticatable $user)
    {
        return UndoBatch::query()
            ->where('causer_type', get_class($user))
            ->where('causer_id', (string) $user->getAuthIdentifier());
    }

    private function applyChange(UndoChange $change, bool $undo): void
    {
        $modelType = $change->model_type;

        if (
            ! str_starts_with($modelType, 'App\\Models\\') ||
            ! class_exists($modelType) ||
            ! is_subclass_of($modelType, Model::class)
        ) {
            throw new \DomainException('The original model is no longer available; this change was not applied.');
        }

        $model = new $modelType();
        $connectionName = $model->getConnectionName() ?: config('database.default');

        if (
            $model->getTable() !== $change->table_name ||
            $model->getKeyName() !== $change->primary_key ||
            $connectionName !== $change->connection_name ||
            $connectionName !== DB::getDefaultConnection()
        ) {
            throw new \DomainException('The record structure or database connection changed; undo was stopped to protect the data.');
        }

        $connection = DB::connection($connectionName);
        $schema = Schema::connection($connectionName);
        $table = $change->table_name;
        $primaryKey = $change->primary_key;
        $primaryValue = $change->primary_value;

        if (! $schema->hasTable($table) || ! $schema->hasColumn($table, $primaryKey)) {
            throw new \DomainException('The original database table or primary key no longer exists.');
        }

        $beforeValues = $change->before_values ?? [];
        $afterValues = $change->after_values ?? [];

        foreach (array_unique(array_merge(array_keys($beforeValues), array_keys($afterValues))) as $column) {
            if (! $schema->hasColumn($table, $column)) {
                throw new \DomainException('A field used by this change no longer exists; undo was stopped.');
            }
        }

        $query = $connection->table($table)->where($primaryKey, $primaryValue);
        $current = $query->lockForUpdate()->first();

        if ($change->operation === 'created') {
            if ($undo) {
                if (! $current || ! $this->valuesMatch((array) $current, $afterValues)) {
                    throw new \DomainException('This new record has changed since it was created. Undo was stopped to avoid overwriting newer work.');
                }

                $query->delete();
                return;
            }

            if ($current) {
                throw new \DomainException('A record with this identifier already exists. Redo was stopped.');
            }

            $connection->table($table)->insert($afterValues);
            return;
        }

        if (! $current) {
            throw new \DomainException('The original record no longer exists. Undo or redo was stopped.');
        }

        $expected = $undo ? $afterValues : $beforeValues;
        $replacement = $undo ? $beforeValues : $afterValues;

        if (! $this->valuesMatch((array) $current, $expected)) {
            throw new \DomainException('This record was changed again after the saved action. Undo was stopped to protect the newer change.');
        }

        if ($replacement !== []) {
            $query->update($replacement);
        }
    }

    private function valuesMatch(array $current, array $expected): bool
    {
        foreach ($expected as $column => $expectedValue) {
            if (! array_key_exists($column, $current) || ! $this->sameValue($current[$column], $expectedValue)) {
                return false;
            }
        }

        return true;
    }

    private function sameValue(mixed $actual, mixed $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === $expected;
        }

        if (is_numeric($actual) && is_numeric($expected)) {
            return (float) $actual === (float) $expected;
        }

        if (is_array($actual) || is_array($expected)) {
            return json_encode($actual) === json_encode($expected);
        }

        return (string) $actual === (string) $expected;
    }

    private function forgetRequestBatch(): void
    {
        request()->attributes->remove('xlink.undo.batch_uuid');
    }
}
