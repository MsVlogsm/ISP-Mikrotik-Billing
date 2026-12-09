<?php

use App\Models\PPPSecrets;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('support-ticket.{ticketId}', function ($user, $ticketId): bool {
    $ticket = SupportTicket::query()->find($ticketId);
    if (! $ticket) {
        return false;
    }

    if ($user instanceof User) {
        return $user->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'])
            || (int) $ticket->assigned_to === (int) $user->id;
    }

    if ($user instanceof PPPSecrets) {
        return $user->customer()->value('customer_unique_id') === $ticket->customer_unique_id;
    }

    return false;
}, ['guards' => ['web', 'sanctum']]);
