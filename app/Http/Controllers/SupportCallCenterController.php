<?php

namespace App\Http\Controllers;

use App\Models\SupportAgentPresence;
use App\Models\SupportCall;
use App\Models\SupportCallCallback;
use App\Models\User;
use Illuminate\Http\Request;

class SupportCallCenterController extends Controller
{
    private const STAFF_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'];

    private function authorizeCallCentre(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(self::STAFF_ROLES), 403, 'You are not allowed to access the X-Link Call Centre.');
    }

    public function index(Request $request)
    {
        $this->authorizeCallCentre();

        $today = now()->startOfDay();
        $stats = [
            'calls_today' => SupportCall::where('started_at', '>=', $today)->count(),
            'answered_today' => SupportCall::where('answered_at', '>=', $today)->count(),
            'waiting' => SupportCall::where('recipient_type', 'staff')->where('status', 'ringing')->where('expires_at', '>', now())->count(),
            'missed_today' => SupportCall::whereIn('status', ['rejected', 'missed', 'expired'])->where('started_at', '>=', $today)->count(),
            'active' => SupportCall::where('status', 'accepted')->count(),
            'callbacks' => SupportCallCallback::whereIn('status', ['requested', 'scheduled'])->count(),
        ];

        $waitingCalls = SupportCall::with(['ticket.customer'])
            ->where('recipient_type', 'staff')
            ->where('status', 'ringing')
            ->where('expires_at', '>', now())
            ->oldest('id')
            ->limit(30)
            ->get();

        $callbackQuery = SupportCallCallback::with(['customer', 'ticket', 'assignee'])
            ->whereIn('status', ['requested', 'scheduled']);
        if ($request->filled('callback_status')) {
            $callbackQuery->where('status', $request->input('callback_status'));
        }
        if ($request->filled('assigned_to')) {
            $callbackQuery->where('assigned_to', $request->integer('assigned_to'));
        }
        $callbacks = $callbackQuery->latest('requested_at')->paginate(15, ['*'], 'callbacks_page')->withQueryString();

        $historyQuery = SupportCall::with(['ticket.customer'])->latest('id');
        if ($request->filled('status')) $historyQuery->where('status', $request->input('status'));
        if ($request->filled('date_from')) $historyQuery->whereDate('started_at', '>=', $request->input('date_from'));
        if ($request->filled('date_to')) $historyQuery->whereDate('started_at', '<=', $request->input('date_to'));
        $history = $historyQuery->paginate(15, ['*'], 'history_page')->withQueryString();

        $staff = User::query()
            ->with('roles')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', self::STAFF_ROLES))
            ->orderBy('name')
            ->get();

        $agents = $staff->map(function (User $user) {
            $presence = SupportAgentPresence::where('user_id', $user->id)->first();
            $fresh = $presence?->last_seen_at && $presence->last_seen_at->greaterThan(now()->subMinutes(3));
            $status = $presence?->status ?? 'offline';
            if (! $fresh && $status === 'online') $status = 'offline';

            return (object) [
                'id' => $user->id,
                'name' => $user->name,
                'roles' => $user->getRoleNames()->implode(', '),
                'status' => $status,
                'last_seen_at' => $presence?->last_seen_at,
                'current_call_id' => $presence?->current_call_id,
            ];
        });

        return view('xlink.support-call-centre', [
            'stats' => $stats,
            'waitingCalls' => $waitingCalls,
            'callbacks' => $callbacks,
            'history' => $history,
            'agents' => $agents,
            'staff' => $staff,
            'tab' => $request->input('tab', 'overview'),
        ]);
    }

    public function updateCallback(Request $request, SupportCallCallback $callback)
    {
        $this->authorizeCallCentre();

        $data = $request->validate([
            'status' => ['required', 'in:requested,scheduled,completed,cancelled'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'scheduled_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['assigned_to'])) {
            $assignee = User::query()->findOrFail($data['assigned_to']);
            abort_unless($assignee->hasAnyRole(self::STAFF_ROLES), 422, 'Select an X-Link support team member.');
        }

        $callback->forceFill([
            'status' => $data['status'],
            'assigned_to' => $data['assigned_to'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? ($data['status'] === 'scheduled' ? now() : null),
            'completed_at' => $data['status'] === 'completed' ? now() : null,
            'note' => $data['note'] ?? $callback->note,
        ])->save();

        return redirect()->route('xlink.support-call-centre', ['tab' => 'callbacks'])
            ->with('support_message', 'Callback queue updated.');
    }
}