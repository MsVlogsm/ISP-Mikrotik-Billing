<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NetworkReminderLog extends Model
{
    protected $fillable = [
        'customer_id', 'customer_code', 'expiry_date', 'reminder_stage', 'channel',
        'status', 'error_message', 'attempted_at', 'metadata',
    ];

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'attempted_at' => 'datetime', 'metadata' => 'array'];
    }
}
