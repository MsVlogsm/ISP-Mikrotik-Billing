<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusCheckResult extends Model
{
    protected $fillable = [
        'status_check_target_id',
        'checked_at',
        'status',
        'latency_ms',
        'http_status',
        'ssl_days_remaining',
        'error_code',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
            'latency_ms' => 'integer',
            'http_status' => 'integer',
            'ssl_days_remaining' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(StatusCheckTarget::class, 'status_check_target_id');
    }
}
