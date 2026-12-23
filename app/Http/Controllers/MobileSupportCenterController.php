<?php

namespace App\Http\Controllers;

use App\Models\CustomersInfo;
use App\Models\PPPSecrets;
use App\Models\SupportAgentPresence;
use App\Models\SupportCall;
use App\Models\SupportCallCallback;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileSupportCenterController extends Controller
{
    private const STAFF_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'];

    private function identity(Request $request): array
    {
        $user = $request->user();
        if ($user instanceof PPPSecrets) {
            $customer = $user->customer()->first();
            abort_unless($customer, 403, 'This PPPoE account is not linked to a customer.');
            return ['type' => 'customer', 'id' => (int) $user->getKey(), 'customer' => $customer, 'user' => $user];
        }

        if ($user instanceof User && $user->hasAnyRole(self::STAFF_ROLES)) {
            return ['type' => 'staff', 'id' => (int) $user->getKey(), 'customer' => null, 'user' => $user];
        }

        abort(403, 'This account is not allowed to use Support Centre.');
    }

    private function staffIdentity(Request $request): array
    {
        $identity = $this->identity($request);
        abort_unless($identity['type'] === 'staff', 403, 'Staff access is required.');
        return $identity;
    }

    private function callbackPayload(SupportCallCallback $callback): array
    {
        return [
            'id' => $callback->id,
            'customer_id' => $callback->customer?->customer_unique_id,
            'customer_name' => $callback->customer?->customer_name,
            'mobile' => $callback->customer?->mobile,
            'ticket_id' => $callback->support_ticket_id,
            'ticket_no' => $callback->ticket?->ticket_no,
            'call_id' => $callback->support_call_id,
            'status' => $callback->status,
            'note' => $callback->note,
            'assigned_to' => $callback->assigned_to,
            'assignee' => $callback->assignee?->name,
            'requested_at' => $callback->requested_at?->toIso8601String(),
            'scheduled_at' => $callback->scheduled_at?->toIso8601String(),
            'completed_at' => $callback->completed_at?->toIso8601String(),
        ];
    }

    public function overview(Request $request): JsonResponse
    {
        $identity = $this->staffIdentity($request);
        $today = now()->startOfDay();
        $waitingQuery = SupportCall::query()
            ->where('recipient_type', 'staff')
            ->where('status', 'ringing')
            ->where('expires_at', '>', now());

        $waiting = (clone $waitingQuery)->with('ticket.customer')->oldest('id')->limit(25)->get();
        $active = SupportCall::where('status', 'accepted')->count();
        $callbacks = SupportCallCallback::with(['customer', 'ticket', 'assignee'])
            ->whereIn('status', ['requested', 'scheduled'])
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 ELSE 1 END")
            ->orderBy('requested_at')
            ->limit(20)
            ->get();

        $roles = self::STAFF_ROLES;
        $agents = User::query()
            ->with('roles')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $roles))
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(function (User $user): array {
                $presence = SupportAgentPresence::query()->where('user_id', $user->id)->first();
                $fresh = $presence?->last_seen_at && $presence->last_seen_at->greaterThan(now()->subMinutes(3));
                $status = $presence?->status ?? 'offline';
                if (! $fresh && $status === 'online') $status = 'offline';

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'roles' => $user->getRoleNames()->values(),
                    'status' => $status,
                    'last_seen_at' => $presence?->last_seen_at?->toIso8601String(),
                    'current_call_id' => $presence?->current_call_id,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => [
                    'calls_today' => SupportCall::where('started_at', '>=', $today)->count(),
                    'answered_today' => SupportCall::where('answered_at', '>=', $today)->count(),
                    'waiting_now' => (clone $waitingQuery)->count(),
                    'missed_today' => SupportCall::whereIn('status', ['rejected', 'missed', 'expired'])->where('started_at', '>=', $today)->count(),
                    'callbacks_open' => SupportCallCallback::whereIn('status', ['requested', 'scheduled'])->count(),
                    'on_call_now' => $active,
                ],
                'waiting' => $waiting->map(fn (SupportCall $call) => [
                    'id' => $call->id,
                    'ticket_id' => $call->support_ticket_id,
                    'ticket_no' => $call->ticket?->ticket_no,
                    'customer_id' => $call->ticket?->customer?->customer_unique_id,
                    'customer_name' => $call->ticket?->customer?->customer_name,
                    'initiator_type' => $call->initiator_type,
                    'started_at' => $call->started_at?->toIso8601String(),
                    'expires_at' => $call->expires_at?->toIso8601String(),
                ]),
                'agents' => $agents,
                'callbacks' => $callbacks->map(fn (SupportCallCallback $callback) => $this->callbackPayload($callback)),
                'current_staff_id' => $identity['id'],
            ],
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $query = SupportCall::query()->with(['ticket.customer'])->latest('id');

        if ($identity['type'] === 'customer') {
            $query->where(function ($builder) use ($identity) {
                $builder->where(function ($q) use ($identity) {
                    $q->where('initiator_type', 'customer')->where('initiator_id', $identity['id']);
                })->orWhere(function ($q) use ($identity) {
                    $q->where('recipient_type', 'customer')->where('recipient_id', $identity['id']);
                });
            });
        } else {
            if ($request->filled('status')) $query->where('status', $request->string('status'));
            if ($request->filled('date_from')) $query->whereDate('started_at', '>=', $request->date_from);
            if ($request->filled('date_to')) $query->whereDate('started_at', '<=', $request->date_to);
        }

        $page = $query->paginate(min(50, max(1, (int) $request->query('per_page', 20))));

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (SupportCall $call) => [
                'id' => $call->id,
                'ticket_no' => $call->ticket?->ticket_no,
                'customer_id' => $call->ticket?->customer?->customer_unique_id,
                'customer_name' => $call->ticket?->customer?->customer_name,
                'initiator_type' => $call->initiator_type,
                'status' => $call->status,
                'started_at' => $call->started_at?->toIso8601String(),
                'answered_at' => $call->answered_at?->toIso8601String(),
                'ended_at' => $call->ended_at?->toIso8601String(),
                'duration_seconds' => $call->answered_at && $call->ended_at
                    ? $call->answered_at->diffInSeconds($call->ended_at) : null,
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function agents(Request $request): JsonResponse
    {
        return $this->overview($request);
    }

    public function setPresence(Request $request): JsonResponse
    {
        $identity = $this->staffIdentity($request);
        $data = $request->validate(['status' => ['required', 'in:online,away,offline']]);
        $presence = SupportAgentPresence::query()->updateOrCreate(
            ['user_id' => $identity['id']],
            ['status' => $data['status'], 'last_seen_at' => now()]
        );

        return response()->json([
            'success' => true,
            'data' => [
                'user_id' => $presence->user_id,
                'status' => $presence->status,
                'last_seen_at' => $presence->last_seen_at?->toIso8601String(),
            ],
        ]);
    }

    public function callbacks(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $query = SupportCallCallback::query()->with(['customer', 'ticket', 'assignee'])->latest('id');

        if ($identity['type'] === 'customer') {
            $query->where('customer_id', $identity['customer']->getKey());
        } else {
            if ($request->filled('status')) $query->where('status', $request->string('status'));
            if ($request->filled('assigned_to')) $query->where('assigned_to', $request->integer('assigned_to'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->limit(100)->get()->map(fn (SupportCallCallback $callback) => $this->callbackPayload($callback)),
        ]);
    }

    public function requestCallback(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        $data = $request->validate([
            'customer_unique_id' => ['nullable', 'string', 'max:100'],
            'ticket_id' => ['nullable', 'integer', 'exists:support_tickets,id'],
            'call_id' => ['nullable', 'integer', 'exists:support_calls,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($identity['type'] === 'customer') {
            $customer = $identity['customer'];
        } else {
            abort_unless(! empty($data['customer_unique_id']), 422, 'Select a customer for the callback.');
            $customer = CustomersInfo::query()->where('customer_unique_id', $data['customer_unique_id'])->firstOrFail();
        }

        $ticket = ! empty($data['ticket_id']) ? SupportTicket::query()->findOrFail($data['ticket_id']) : null;
        if ($ticket) abort_unless($ticket->customer_unique_id === $customer->customer_unique_id, 404);

        $callback = SupportCallCallback::query()->create([
            'customer_id' => $customer->getKey(),
            'support_ticket_id' => $ticket?->id,
            'support_call_id' => $data['call_id'] ?? null,
            'requester_type' => $identity['type'],
            'requester_id' => $identity['id'],
            'status' => 'requested',
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
            'requested_at' => now(),
        ])->load(['customer', 'ticket', 'assignee']);

        return response()->json([
            'success' => true,
            'data' => $this->callbackPayload($callback),
        ], 201);
    }

    public function updateCallback(Request $request, SupportCallCallback $callback): JsonResponse
    {
        $this->staffIdentity($request);
        $data = $request->validate([
            'status' => ['required', 'in:requested,scheduled,completed,cancelled'],
            'scheduled_at' => ['nullable', 'date'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['assigned_to'])) {
            $assignee = User::query()->findOrFail($data['assigned_to']);
            abort_unless($assignee->hasAnyRole(self::STAFF_ROLES), 422, 'Select an X-Link support team member.');
        }

        $callback->forceFill([
            'status' => $data['status'],
            'scheduled_at' => $data['scheduled_at'] ?? ($data['status'] === 'scheduled' ? now()->toDateTimeString() : null),
            'assigned_to' => $data['assigned_to'] ?? null,
            'note' => array_key_exists('note', $data) ? ($data['note'] ?: null) : $callback->note,
            'completed_at' => $data['status'] === 'completed' ? now() : null,
        ])->save();

        return response()->json([
            'success' => true,
            'data' => $this->callbackPayload($callback->refresh()->load(['customer', 'ticket', 'assignee'])),
        ]);
    }
}