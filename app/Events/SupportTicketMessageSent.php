<?php

namespace App\Events;

use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SupportTicketMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public SupportTicketMessage $message)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('support-ticket.'.$this->message->support_ticket_id)];
    }

    public function broadcastAs(): string
    {
        return 'support-ticket.message';
    }

    public function broadcastWith(): array
    {
        $author = $this->message->sender_type === 'staff'
            ? User::query()->find($this->message->sender_id)?->name
            : null;

        return [
            'id' => $this->message->id,
            'ticket_id' => $this->message->support_ticket_id,
            'sender_type' => $this->message->sender_type,
            'sender_id' => $this->message->sender_id,
            'sender_name' => $author ?: ($this->message->sender_type === 'system' ? 'Automated Assistant' : 'Customer'),
            'message' => $this->message->message,
            'has_attachment' => filled($this->message->attachment_path),
            'created_at' => $this->message->created_at?->toIso8601String(),
        ];
    }
}
