<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportCall extends Model
{
    protected $fillable = [
        'support_ticket_id', 'room_name', 'initiator_type', 'initiator_id',
        'recipient_type', 'recipient_id', 'status', 'accepted_by_type',
        'accepted_by_id', 'started_at', 'answered_at', 'ended_at', 'expires_at',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(SupportCallCallback::class, 'support_call_id');
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}