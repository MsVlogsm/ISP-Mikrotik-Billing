<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class SupportTicketTypingUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $ticketId,
        public string $userType,
        public int $userId,
        public string $userName,
        public bool $isTyping,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('support-ticket.'.$this->ticketId)];
    }

    public function broadcastAs(): string
    {
        return 'support-ticket.typing';
    }

    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'user_type' => $this->userType,
            'user_id' => $this->userId,
            'user_name' => $this->userName,
            'is_typing' => $this->isTyping,
        ];
    }
}
