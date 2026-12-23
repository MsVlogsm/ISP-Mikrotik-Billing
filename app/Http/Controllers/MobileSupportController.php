<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportCall;
use App\Models\SupportAgentPresence;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\SupportChatTypingState;
use App\Events\SupportTicketMessageSent;
use App\Events\SupportTicketTypingUpdated;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MobileSupportController extends Controller
{
    private const STAFF_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'];

    private function identity(Request $request): array
    {
        $user = $request->user('sanctum');
        if ($user instanceof PPPSecrets) {
            $customer = $user->customer()->first();
            abort_unless($customer, 403, 'This PPPoE account is not linked to a customer.');
            return ['type' => 'customer', 'id' => (int) $user->getKey(), 'customer' => $customer, 'user' => $user];
        }

        if ($user instanceof User && $user->hasAnyRole(self::STAFF_ROLES)) {
            return ['type' => 'staff', 'id' => (int) $user->getKey(), 'customer' => null, 'user' => $user];
        }

        abort(403, 'This account is not allowed to use mobile support.');
    }

    private function canAccessTicket(array $identity, SupportTicket $ticket): bool
    {
        return $identity['type'] === 'staff'
            || $ticket->customer_unique_id === $identity['customer']->customer_unique_id;
    }

    private function ticketPayload(SupportTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'subject' => $ticket->subject,
            'description' => $ticket->description,
            'category' => $ticket->category,
            'priority' => $ticket->priority,
            'status' => $ticket->status,
            'customer_id' => $ticket->customer_unique_id,
            'customer_name' => $ticket->customer?->customer_name,
            'assigned_to' => $ticket->assigned_to,
            'assignee' => $ticket->assignee?->name,
            'created_at' => $ticket->created_at?->toIso8601String(),
            'updated_at' => $ticket->updated_at?->toIso8601String(),
        ];
    }

    public function tickets(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $query = SupportTicket::query()->with(['customer', 'assignee'])->latest('id');

        if ($identity['type'] === 'customer') {
            $query->where('customer_unique_id', $identity['customer']->customer_unique_id);
        } elseif ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(100)->get()->map(fn (SupportTicket $ticket) => $this->ticketPayload($ticket)),
        ]);
    }

    public function createTicket(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($identity['type'] === 'customer', 403, 'Only customers can open a complaint.');

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'message' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $ticket = DB::transaction(function () use ($identity, $data): SupportTicket {
            $customer = $identity['customer'];
            $ticket = SupportTicket::query()->create([
                'ticket_no' => SupportTicket::generateTicketNo(),
                'customer_unique_id' => $customer->customer_unique_id,
                'ppp_username' => $identity['user']->username,
                'ticket_type' => 'complain',
                'subject' => trim($data['subject']),
                'description' => trim($data['message']),
                'category' => $data['category'] ?? 'other',
                'priority' => 'medium',
                'status' => 'new',
            ]);

            SupportTicketMessage::query()->create([
                'support_ticket_id' => $ticket->id,
                'sender_type' => 'customer',
                'sender_id' => $identity['id'],
                'message' => trim($data['message']),
            ]);

            return $ticket;
        });

        $openingMessage = SupportTicketMessage::query()
            ->where('support_ticket_id', $ticket->id)
            ->where('sender_type', 'customer')
            ->latest('id')
            ->first();
        if ($openingMessage) {
            event(new SupportTicketMessageSent($openingMessage));
        }

        $automation = app(\App\Services\SupportChatAutomationService::class);
        $automation->ticketCreated($ticket);
        if ($openingMessage) {
            $automation->customerMessage($ticket, $openingMessage);
        }
        $ticket->load(['customer', 'assignee']);

        return response()->json([
            'success' => true,
            'data' => $this->ticketPayload($ticket),
        ], 201);
    }

    public function messages(Request $request, SupportTicket $ticket): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessTicket($identity, $ticket), 404);

        $messages = SupportTicketMessage::query()
            ->where('support_ticket_id', $ticket->id)
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->map(fn (SupportTicketMessage $message) => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_id' => $message->sender_id,
                'message' => $message->message,
                'created_at' => $message->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'ticket' => $this->ticketPayload($ticket->load(['customer', 'assignee'])),
            'data' => $messages,
        ]);
    }

    public function sendMessage(Request $request, SupportTicket $ticket): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessTicket($identity, $ticket), 404);
        abort_unless(! in_array($ticket->status, ['closed', 'resolved'], true) || $identity['type'] === 'staff', 409, 'This ticket is closed.');

        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $message = DB::transaction(function () use ($identity, $ticket, $data): SupportTicketMessage {
            $message = SupportTicketMessage::query()->create([
                'support_ticket_id' => $ticket->id,
                'sender_type' => $identity['type'],
                'sender_id' => $identity['id'],
                'message' => trim($data['message']),
            ]);

            if ($identity['type'] === 'staff') {
                $ticket->forceFill([
                    'admin_reply' => trim($data['message']),
                    'replied_at' => now(),
                    'replied_by' => $identity['user']->name,
                    'status' => 'in_progress',
                ])->save();
            } elseif ($ticket->status === 'new') {
                $ticket->forceFill(['status' => 'open'])->save();
            }

            return $message;
        });

        event(new SupportTicketMessageSent($message));
        if ($identity['type'] === 'customer') {
            app(\App\Services\SupportChatAutomationService::class)->customerMessage($ticket, $message);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_id' => $message->sender_id,
                'message' => $message->message,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function setTyping(Request $request, SupportTicket $ticket): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessTicket($identity, $ticket), 404);
        $data = $request->validate(['is_typing' => ['required', 'boolean']]);

        $name = $identity['type'] === 'staff'
            ? (string) $identity['user']->name
            : (string) $identity['customer']->customer_name;

        SupportChatTypingState::query()->updateOrCreate([
            'support_ticket_id' => $ticket->id,
            'user_type' => $identity['type'],
            'user_id' => $identity['id'],
        ], [
            'user_name' => $name,
            'is_typing' => (bool) $data['is_typing'],
            'expires_at' => $data['is_typing'] ? now()->addSeconds(8) : now(),
        ]);

        event(new SupportTicketTypingUpdated(
            (int) $ticket->id,
            $identity['type'],
            $identity['id'],
            $name,
            (bool) $data['is_typing']
        ));

        return response()->json(['success' => true, 'data' => ['is_typing' => (bool) $data['is_typing']]]);
    }

    public function startCall(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $data = $request->validate([
            'ticket_id' => ['nullable', 'integer', 'exists:support_tickets,id'],
            'customer_unique_id' => ['nullable', 'string', 'max:100'],
        ]);

        $ticket = null;
        if (! empty($data['ticket_id'])) {
            $ticket = SupportTicket::query()->findOrFail($data['ticket_id']);
            abort_unless($this->canAccessTicket($identity, $ticket), 404);
        }

        if ($identity['type'] === 'customer') {
            if (! $ticket) {
                throw ValidationException::withMessages(['ticket_id' => 'Open a support complaint before calling Support.']);
            }
            $recipientType = 'staff';
            $recipientId = null;
        } else {
            if (empty($data['customer_unique_id'])) {
                throw ValidationException::withMessages(['customer_unique_id' => 'Select the customer to call.']);
            }
            $customer = CustomersInfo::query()
                ->where('customer_unique_id', $data['customer_unique_id'])
                ->firstOrFail();
            if ($ticket && $ticket->customer_unique_id !== $customer->customer_unique_id) {
                abort(422, 'The selected ticket does not belong to this customer.');
            }
            $recipient = $customer->pppUser;
            abort_unless($recipient instanceof PPPSecrets, 422, 'This customer has no linked PPPoE app account.');
            $recipientType = 'customer';
            $recipientId = (int) $recipient->getKey();
        }

        $active = SupportCall::query()
            ->where(function ($query) {
                $query->where('status', 'accepted')
                    ->orWhere(function ($ringing) {
                        $ringing->where('status', 'ringing')
                            ->where('expires_at', '>', now());
                    });
            })
            ->where(function ($query) use ($identity) {
                $query->where(function ($q) use ($identity) {
                    $q->where('initiator_type', $identity['type'])->where('initiator_id', $identity['id']);
                })->orWhere(function ($q) use ($identity) {
                    $q->where('recipient_type', $identity['type'])
                        ->where(function ($target) use ($identity) {
                            if ($identity['type'] === 'staff') $target->whereNull('recipient_id')->orWhere('recipient_id', $identity['id']);
                            else $target->where('recipient_id', $identity['id']);
                        });
                });
            })->exists();
        abort_unless(! $active, 409, 'You already have an active support call.');

        $call = SupportCall::query()->create([
            'support_ticket_id' => $ticket?->id,
            'room_name' => 'xlink-support-'.bin2hex(random_bytes(12)),
            'initiator_type' => $identity['type'],
            'initiator_id' => $identity['id'],
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'status' => 'ringing',
            'started_at' => now(),
            'expires_at' => now()->addMinutes(2),
        ]);

        if ($identity['type'] === 'staff') {
            SupportAgentPresence::query()->updateOrCreate(
                ['user_id' => $identity['id']],
                ['status' => 'busy', 'current_call_id' => $call->id, 'last_seen_at' => now()]
            );
        }

        return response()->json(['success' => true, 'data' => $this->callPayload($call)], 201);
    }

    private function canAccessCall(array $identity, SupportCall $call): bool
    {
        if ($call->initiator_type === $identity['type'] && (int) $call->initiator_id === $identity['id']) {
            return true;
        }

        if ($call->recipient_type !== $identity['type']) return false;
        if ($identity['type'] === 'staff' && $call->recipient_id === null) return true;

        return (int) $call->recipient_id === $identity['id'];
    }

    private function callPayload(SupportCall $call): array
    {
        $call->loadMissing('ticket.customer');

        return [
            'id' => $call->id,
            'ticket_id' => $call->support_ticket_id,
            'ticket_no' => $call->ticket?->ticket_no,
            'customer_id' => $call->ticket?->customer?->customer_unique_id,
            'customer_name' => $call->ticket?->customer?->customer_name,
            'initiator_type' => $call->initiator_type,
            'initiator_id' => $call->initiator_id,
            'recipient_type' => $call->recipient_type,
            'recipient_id' => $call->recipient_id,
            'status' => $call->status,
            'started_at' => $call->started_at?->toIso8601String(),
            'expires_at' => $call->expires_at?->toIso8601String(),
        ];
    }

    public function incomingCalls(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $query = SupportCall::query()->where('status', 'ringing')
            ->where('expires_at', '>', now())
            ->where('recipient_type', $identity['type']);

        if ($identity['type'] === 'customer') {
            $query->where('recipient_id', $identity['id']);
        } else {
            $query->where(function ($q) use ($identity) {
                $q->whereNull('recipient_id')->orWhere('recipient_id', $identity['id']);
            });
        }

        return response()->json([
            'success' => true,
            'data' => $query->latest('id')->limit(10)->get()->map(fn (SupportCall $call) => $this->callPayload($call)),
        ]);
    }

    public function callStatus(Request $request, SupportCall $call): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessCall($identity, $call), 404);

        return response()->json([
            'success' => true,
            'data' => $this->callPayload($call),
        ]);
    }

    public function updateCall(Request $request, SupportCall $call): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessCall($identity, $call), 404);

        $data = $request->validate(['action' => ['required', 'in:accept,decline,end']]);
        $action = $data['action'];

        if ($action === 'accept') {
            abort_unless($call->recipient_type === $identity['type'], 403, 'Only the called participant can accept the call.');
            abort_unless($call->status === 'ringing' && $call->expires_at?->isFuture(), 409, 'This call is no longer available.');
            $call->forceFill([
                'status' => 'accepted',
                'accepted_by_type' => $identity['type'],
                'accepted_by_id' => $identity['id'],
                'answered_at' => now(),
                'recipient_id' => $identity['id'],
            ])->save();
            if ($identity['type'] === 'staff') {
                SupportAgentPresence::query()->updateOrCreate(
                    ['user_id' => $identity['id']],
                    ['status' => 'busy', 'current_call_id' => $call->id, 'last_seen_at' => now()]
                );
            }
        } elseif ($action === 'decline') {
            abort_unless($call->recipient_type === $identity['type'] && $call->status === 'ringing', 403);
            $call->forceFill(['status' => 'rejected', 'ended_at' => now(), 'recipient_id' => $identity['id']])->save();
        } else {
            abort_unless(in_array($call->status, ['ringing', 'accepted'], true), 409);
            $call->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
        }

        if ($identity['type'] === 'staff' && $action !== 'accept') {
            SupportAgentPresence::query()->updateOrCreate(
                ['user_id' => $identity['id']],
                ['status' => 'online', 'current_call_id' => null, 'last_seen_at' => now()]
            );
        } elseif ($action === 'end' && $call->accepted_by_type === 'staff' && $call->accepted_by_id) {
            SupportAgentPresence::query()->where('user_id', $call->accepted_by_id)->update([
                'status' => 'online',
                'current_call_id' => null,
                'last_seen_at' => now(),
            ]);
        }

        return response()->json(['success' => true, 'data' => $this->callPayload($call->refresh())]);
    }

    public function callToken(Request $request, SupportCall $call): JsonResponse
    {
        $identity = $this->identity($request);
        abort_unless($this->canAccessCall($identity, $call), 404);
        abort_unless($call->status === 'accepted', 409, 'The call must be accepted before joining.');
        abort_unless(
            filled(config('services.livekit.url'))
            && filled(config('services.livekit.api_key'))
            && filled(config('services.livekit.api_secret')),
            503,
            'Voice calling is not configured on the service yet.'
        );

        $apiKey = (string) config('services.livekit.api_key');
        $secret = (string) config('services.livekit.api_secret');
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $apiKey,
            'sub' => $identity['type'].':'.$identity['id'],
            'nbf' => now()->subSeconds(5)->timestamp,
            'exp' => now()->addMinutes(30)->timestamp,
            'name' => $identity['type'] === 'customer'
                ? (string) $identity['customer']->customer_name
                : (string) $identity['user']->name,
            'video' => [
                'roomJoin' => true,
                'room' => $call->room_name,
                'canPublish' => true,
                'canSubscribe' => true,
                'canPublishData' => true,
            ],
        ];

        $encode = static fn (array $value): string => rtrim(strtr(base64_encode(json_encode($value, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $unsigned = $encode($header).'.'.$encode($claims);
        $token = $unsigned.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $unsigned, $secret, true)), '+/', '-_'), '=');

        return response()->json([
            'success' => true,
            'url' => config('services.livekit.url'),
            'token' => $token,
            'room' => $call->room_name,
            'expires_in' => 1800,
        ]);
    }
}