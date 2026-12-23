<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportChatTypingState extends Model
{
    protected $fillable = ['support_ticket_id', 'user_type', 'user_id', 'user_name', 'is_typing', 'expires_at'];

    protected function casts(): array
    {
        return ['is_typing' => 'boolean', 'expires_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }
}
