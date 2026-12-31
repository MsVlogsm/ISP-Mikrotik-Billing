<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatusCheckTarget extends Model
{
    protected $fillable = [
        'network_inventory_device_id',
        'name',
        'check_type',
        'target',
        'port',
        'interval_seconds',
        'timeout_ms',
        'failure_threshold',
        'ssl_warning_days',
        'is_enabled',
        'is_public',
        'last_status',
        'failure_streak',
        'last_checked_at',
        'last_success_at',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'interval_seconds' => 'integer',
            'timeout_ms' => 'integer',
            'failure_threshold' => 'integer',
            'ssl_warning_days' => 'integer',
            'is_enabled' => 'boolean',
            'is_public' => 'boolean',
            'failure_streak' => 'integer',
            'last_checked_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(NetworkInventoryDevice::class, 'network_inventory_device_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(StatusCheckResult::class);
    }

    public function networkEvents(): HasMany
    {
        return $this->hasMany(NetworkEvent::class);
    }
}
