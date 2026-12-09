<?php

namespace App\Livewire;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicketTemplate;
use App\Models\SupportChatTypingState;
use App\Events\SupportTicketMessageSent;
use App\Events\SupportTicketTypingUpdated;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class SupportChatWorkspace extends Component
{
    use WithFileUploads;

    private const STAFF_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support'];

    private const ASSIGNABLE_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support', 'Employee', 'Field Technician', 'Technician', 'Staff', 'Network Engineer', 'Support Agent', 'Billing Officer'];

    public string $search = '';
    public string $statusFilter = 'active';
    public ?int $activeTicketId = null;
    public string $reply = '';
    public string $quickReply = '';
    public ?string $ticketStatus = null;
    public ?string $ticketPriority = null;
    public ?string $ticketAssigneeId = null;
    public ?string $fieldEmployeeId = null;
    public string $fieldPriority = 'normal';
    public string $fieldNotes = '';
    public ?string $fieldScheduledAt = null;
    public $attachment = null;
    public array $typingUsers = [];

    public function mount(): void
    {
        $this->authorizeChat();
        $this->activeTicketId = $this->ticketQuery()->value('id');
        $this->syncTicketControls();
    }

    private function authorizeChat(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(self::STAFF_ROLES), 403);
    }

    public function handleBroadcastMessage(array $payload = []): void
    {
        $this->refreshConversation();
    }

    public function handleTypingUpdate(array $payload = []): void
    {
        $this->refreshTypingUsers();
    }

    private function refreshTypingUsers(): void
    {
        if (! $this->activeTicketId) {
            $this->typingUsers = [];
            return;
        }

        $this->typingUsers = SupportChatTypingState::query()
            ->where('support_ticket_id', $this->activeTicketId)
            ->where('is_typing', true)
            ->where('expires_at', '>', now())
            ->where(function ($query) {
                $query->where('user_type', '!=', 'staff')
                    ->orWhere('user_id', '!=', auth()->id());
            })
            ->orderBy('user_name')
            ->pluck('user_name')
            ->all();
    }

    public function setTyping(bool $isTyping): void
    {
        $this->authorizeChat();
        if (! $this->activeTicketId) {
            return;
        }

        $ticket = $this->activeTicket();
        $name = (string) auth()->user()->name;
        $existing = SupportChatTypingState::query()
            ->where('support_ticket_id', $ticket->id)
            ->where('user_type', 'staff')
            ->where('user_id', auth()->id())
            ->first();

        if ($existing && $existing->is_typing === $isTyping
            && $existing->expires_at?->greaterThan(now()->addSeconds(3))) {
            return;
        }

        SupportChatTypingState::query()->updateOrCreate([
            'support_ticket_id' => $ticket->id,
            'user_type' => 'staff',
            'user_id' => auth()->id(),
        ], [
            'user_name' => $name,
            'is_typing' => $isTyping,
            'expires_at' => $isTyping ? now()->addSeconds(8) : now(),
        ]);

        event(new SupportTicketTypingUpdated((int) $ticket->id, 'staff', (int) auth()->id(), $name, $isTyping));
    }

    private function syncTicketControls(): void
    {
        if (! $this->activeTicketId) {
            $this->ticketStatus = null;
            $this->ticketPriority = null;
            $this->ticketAssigneeId = null;
            return;
        }

        $ticket = SupportTicket::query()->findOrFail($this->activeTicketId);
        $this->ticketStatus = (string) $ticket->status;
        $this->ticketPriority = (string) $ticket->priority;
        $this->ticketAssigneeId = $ticket->assigned_to ? (string) $ticket->assigned_to : null;
    }

    private function ticketQuery()
    {
        $query = SupportTicket::query()->with(['customer', 'assignee'])->latest('updated_at');

        if ($this->statusFilter === 'active') {
            $query->whereIn('status', ['new', 'open', 'pending', 'in_progress']);
        } elseif ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if (trim($this->search) !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('ticket_no', 'like', '%'.$term.'%')
                    ->orWhere('subject', 'like', '%'.$term.'%')
                    ->orWhere('customer_unique_id', 'like', '%'.$term.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('customer_name', 'like', '%'.$term.'%'));
            });
        }

        return $query;
    }

    private function activeTicket(): SupportTicket
    {
        $this->authorizeChat();

        return SupportTicket::query()->with(['customer', 'assignee'])->findOrFail($this->activeTicketId);
    }

    public function selectTicket(int $ticketId): void
    {
        $this->authorizeChat();
        SupportTicket::query()->findOrFail($ticketId);
        if ($this->activeTicketId && $this->activeTicketId !== $ticketId) {
            $this->setTyping(false);
        }
        $this->activeTicketId = $ticketId;
        $this->reset(['reply', 'attachment', 'quickReply', 'fieldEmployeeId', 'fieldNotes', 'fieldScheduledAt']);
        $this->fieldPriority = 'normal';
        $this->syncTicketControls();
        $this->refreshTypingUsers();
        $this->dispatch('support-ticket-selected', ticketId: $ticketId);
    }

    public function updatedQuickReply(): void
    {
        if ($this->quickReply !== '') {
            $this->reply = $this->quickReply;
        }
    }

    public function refreshConversation(): void
    {
        $this->authorizeChat();
        if ($this->activeTicketId) {
            SupportTicket::query()->findOrFail($this->activeTicketId);
        }
    }

    public function sendReply(): void
    {
        $this->authorizeChat();
        $ticket = $this->activeTicket();
        $messageText = trim($this->reply);

        if ($messageText === '' && ! $this->attachment) {
            $this->addError('reply', 'Write a reply or attach a file.');
            return;
        }

        $this->validate([
            'reply' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,mp3,wav,m4a,ogg,mp4', 'max:5120'],
        ]);

        $attachmentPath = null;
        if ($this->attachment) {
            $attachmentPath = $this->attachment->store('support-chat/'.$ticket->id, 'local');
        }

        try {
            $message = DB::transaction(function () use ($ticket, $messageText, $attachmentPath): SupportTicketMessage {
                $message = SupportTicketMessage::query()->create([
                    'support_ticket_id' => $ticket->id,
                    'sender_type' => 'staff',
                    'sender_id' => auth()->id(),
                    'message' => $messageText ?: 'Shared an attachment.',
                    'attachment_path' => $attachmentPath,
                    'attachment_mime' => $this->attachment?->getMimeType(),
                    'attachment_size' => $this->attachment?->getSize(),
                ]);

                $ticket->forceFill([
                    'admin_reply' => $messageText ?: 'Shared an attachment.',
                    'replied_at' => now(),
                    'replied_by' => auth()->user()->name,
                    'status' => 'in_progress',
                ])->save();

                return $message;
            });
        } catch (\Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }

        event(new SupportTicketMessageSent($message));
        $this->setTyping(false);
        $this->reset(['reply', 'attachment', 'quickReply']);
        $this->syncTicketControls();
        session()->flash('chat_message', 'Reply sent.');
    }

    public function setTicketStatus(string $status): void
    {
        $this->authorizeChat();
        abort_unless(in_array($status, ['new', 'open', 'pending', 'in_progress', 'resolved', 'closed'], true), 422);

        $ticket = $this->activeTicket();
        $ticket->update(['status' => $status]);
        $this->syncTicketControls();
        session()->flash('chat_message', 'Conversation status updated.');
    }

    public function saveTicketDetails(): void
    {
        $this->authorizeChat();
        $ticket = $this->activeTicket();
        $this->ticketAssigneeId = filled($this->ticketAssigneeId) ? $this->ticketAssigneeId : null;

        $data = $this->validate([
            'ticketStatus' => ['required', 'in:new,open,pending,in_progress,resolved,closed'],
            'ticketPriority' => ['required', 'in:low,normal,high,urgent'],
            'ticketAssigneeId' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($data['ticketAssigneeId'] !== null) {
            abort_unless(
                User::query()->whereKey($data['ticketAssigneeId'])
                    ->whereHas('roles', fn ($query) => $query->whereIn('name', self::ASSIGNABLE_ROLES))
                    ->exists(),
                422,
                'Select a support or field employee.'
            );
        }

        $ticket->update([
            'status' => $data['ticketStatus'],
            'priority' => $data['ticketPriority'],
            'assigned_to' => $data['ticketAssigneeId'],
        ]);
        $this->syncTicketControls();

        session()->flash('chat_message', 'Ticket status, priority and employee assignment saved.');
    }

    public function assignFieldJob(): void
    {
        $this->authorizeChat();
        $ticket = $this->activeTicket();
        $this->fieldScheduledAt = filled($this->fieldScheduledAt) ? $this->fieldScheduledAt : null;

        $data = $this->validate([
            'fieldEmployeeId' => ['required', 'integer', 'exists:users,id'],
            'fieldPriority' => ['required', 'in:low,normal,high,urgent'],
            'fieldNotes' => ['required', 'string', 'min:2', 'max:2000'],
            'fieldScheduledAt' => ['nullable', 'date'],
        ]);

        abort_unless(
            User::query()->whereKey($data['fieldEmployeeId'])
                ->whereHas('roles', fn ($query) => $query->whereIn('name', self::ASSIGNABLE_ROLES))
                ->exists(),
            422,
            'Select a support or field employee.'
        );

        DB::transaction(function () use ($ticket, $data): void {
            $task = \App\Models\EmployeeTask::query()->create([
                'title' => 'Support: '.mb_substr($ticket->subject, 0, 178),
                'description' => "Support Ticket #{$ticket->ticket_no}\n{$ticket->subject}\n\nVisit Notes: ".trim($data['fieldNotes']),
                'assigned_to' => (int) $data['fieldEmployeeId'],
                'customer_id' => $ticket->customer?->id,
                'support_ticket_id' => $ticket->id,
                'created_by' => auth()->id(),
                'priority' => $data['fieldPriority'],
                'status' => 'assigned',
                'scheduled_at' => $data['fieldScheduledAt'],
            ]);

            \App\Models\EmployeeTaskUpdate::query()->create([
                'employee_task_id' => $task->id,
                'user_id' => auth()->id(),
                'status' => 'assigned',
                'note' => "Field job created from support ticket #{$ticket->ticket_no}.",
            ]);

            $ticket->update(['assigned_to' => (int) $data['fieldEmployeeId']]);
        });

        $this->reset(['fieldEmployeeId', 'fieldNotes', 'fieldScheduledAt']);
        $this->fieldPriority = 'normal';
        $this->syncTicketControls();
        session()->flash('chat_message', 'Field job assigned and linked to the support ticket.');
    }

    public function downloadAttachment(int $messageId)
    {
        $this->authorizeChat();
        $message = SupportTicketMessage::query()
            ->where('support_ticket_id', $this->activeTicketId)
            ->findOrFail($messageId);

        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->download($message->attachment_path, basename($message->attachment_path));
    }

    public function render()
    {
        $this->authorizeChat();

        $tickets = $this->ticketQuery()->limit(80)->get();
        if ($this->activeTicketId && ! $tickets->contains('id', $this->activeTicketId)) {
            $ticketExists = SupportTicket::query()->whereKey($this->activeTicketId)->exists();
            if (! $ticketExists) {
                $this->activeTicketId = $tickets->first()?->id;
            }
        }

        $activeTicket = $this->activeTicketId
            ? SupportTicket::with(['customer', 'assignee'])->find($this->activeTicketId)
            : null;

        $messages = collect();
        if ($activeTicket) {
            $messages = SupportTicketMessage::query()
                ->where('support_ticket_id', $activeTicket->id)
                ->latest('id')
                ->limit(150)
                ->get()
                ->reverse()
                ->values();

            $staffIds = $messages->where('sender_type', 'staff')->pluck('sender_id')->unique();
            $staffNames = User::query()->whereIn('id', $staffIds)->pluck('name', 'id');

            $messages->each(function (SupportTicketMessage $message) use ($staffNames): void {
                $message->sender_label = match ($message->sender_type) {
                    'staff' => $staffNames[$message->sender_id] ?? 'Support staff',
                    'system' => 'Automated Assistant',
                    default => 'Customer',
                };
            });
        }

        $assignableEmployees = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', self::ASSIGNABLE_ROLES))
            ->orderBy('name')
            ->get(['id', 'name']);

        $quickReplies = SupportTicketTemplate::query()
            ->where('active', true)
            ->where('type', 'complain')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (SupportTicketTemplate $template) => [
                'name' => $template->name,
                'message' => $template->staff_message_template ?: ($template->staff_message ?: $template->description_template),
            ])
            ->filter(fn ($template) => filled($template['message']))
            ->values();

        return view('livewire.support-chat-workspace', [
            'tickets' => $tickets,
            'activeTicket' => $activeTicket,
            'messages' => $messages,
            'quickReplies' => $quickReplies,
            'assignableEmployees' => $assignableEmployees,
            'typingUsers' => SupportChatTypingState::query()
                ->where('support_ticket_id', $activeTicket?->id ?? 0)
                ->where('is_typing', true)
                ->where('expires_at', '>', now())
                ->where(function ($q) { $q->where('user_type', '!=', 'staff')->orWhere('user_id', '!=', auth()->id()); })
                ->orderBy('user_name')
                ->pluck('user_name'),
        ])->layout('layouts.app');
    }
}
