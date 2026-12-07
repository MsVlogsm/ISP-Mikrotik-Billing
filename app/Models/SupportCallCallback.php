<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportCallCallback extends Model
{
    protected $fillable = [
        'customer_id', 'support_ticket_id', 'support_call_id', 'requester_type',
        'requester_id', 'status', 'assigned_to', 'note', 'requested_at',
        'scheduled_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomersInfo::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(SupportCall::class, 'support_call_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}