<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PushNotificationToken extends Model
{
    protected $fillable = ['tokenable_type', 'tokenable_id', 'token', 'token_hash', 'platform', 'active', 'last_seen_at'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_seen_at' => 'datetime'];
    }

    public function tokenable(): MorphTo
    {
        return $this->morphTo();
    }
}
