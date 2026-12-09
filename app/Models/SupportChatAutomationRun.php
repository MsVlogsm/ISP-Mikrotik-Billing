<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportChatAutomationRun extends Model
{
    protected $fillable = ['support_chat_automation_id', 'support_ticket_id', 'trigger_key', 'support_ticket_message_id', 'status'];

    public function automation(): BelongsTo
    {
        return $this->belongsTo(SupportChatAutomation::class, 'support_chat_automation_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }
}
