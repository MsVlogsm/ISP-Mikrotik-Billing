<div class="container-fluid px-1" wire:poll.30s="refreshConversation">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="text-uppercase text-muted small fw-semibold">Support Centre</div>
            <h3 class="mb-1">Customer Chat</h3>
            <div class="text-muted small">Live support conversations linked to existing customer tickets.</div>
        </div>
        <a href="{{ route('xlink.communication-center') }}" class="btn btn-outline-secondary">Communication Centre</a>
    </div>

    @if (session('chat_message'))<div class="alert alert-success">{{ session('chat_message') }}</div>@endif

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Conversations <span class="badge bg-secondary ms-1">{{ $tickets->count() }}</span></div>
                <div class="card-body border-bottom">
                    <input type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="search" placeholder="Search ticket, customer or CID">
                    <select class="form-select form-select-sm" wire:model.live="statusFilter">
                        <option value="active">Active Conversations</option>
                        <option value="all">All Conversations</option>
                        @foreach (['new', 'open', 'pending', 'in_progress', 'resolved', 'closed'] as $status)
                            <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="list-group list-group-flush" style="max-height: 680px; overflow-y:auto">
                    @forelse ($tickets as $ticket)
                        <button type="button" class="list-group-item list-group-item-action text-start {{ $activeTicketId === $ticket->id ? 'active' : '' }}" wire:click="selectTicket({{ $ticket->id }})">
                            <div class="d-flex justify-content-between gap-2">
                                <strong>#{{ $ticket->ticket_no }}</strong>
                                <small>{{ $ticket->updated_at?->diffForHumans() }}</small>
                            </div>
                            <div class="fw-semibold">{{ $ticket->customer?->customer_name ?: $ticket->customer_unique_id }}</div>
                            <div class="small">{{ $ticket->subject }}</div>
                            <div class="d-flex gap-2 mt-1">
                                <span class="badge {{ $activeTicketId === $ticket->id ? 'bg-light text-dark' : 'bg-secondary' }}">{{ ucfirst(str_replace('_', ' ', $ticket->status)) }}</span>
                                <span class="badge {{ $ticket->priority === 'urgent' || $ticket->priority === 'high' ? 'bg-danger' : 'bg-light text-dark' }}">{{ ucfirst($ticket->priority) }}</span>
                            </div>
                        </button>
                    @empty
                        <div class="list-group-item text-muted py-4 text-center">No conversations found.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card border-0 shadow-sm">
                @if ($activeTicket)
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <strong>{{ $activeTicket->subject }}</strong>
                            <div class="small text-muted">#{{ $activeTicket->ticket_no }} · {{ $activeTicket->customer?->customer_name ?: $activeTicket->customer_unique_id }} · {{ $activeTicket->customer_unique_id }}</div>
                        </div>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="setTicketStatus('open')">Reopen</button>
                            <button type="button" class="btn btn-sm btn-outline-success" wire:click="setTicketStatus('resolved')">Resolve</button>
                            <button type="button" class="btn btn-sm btn-outline-dark" wire:click="setTicketStatus('closed')">Close</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <form wire:submit="saveTicketDetails" class="border rounded-3 p-3 mb-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-label small">Status</label>
                                    <select class="form-select form-select-sm" wire:model="ticketStatus">
                                        @foreach (['new', 'open', 'pending', 'in_progress', 'resolved', 'closed'] as $status)
                                            <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                                        @endforeach
                                    </select>
                                    @error('ticketStatus')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Priority</label>
                                    <select class="form-select form-select-sm" wire:model="ticketPriority">
                                        @foreach (['low', 'normal', 'high', 'urgent'] as $level)
                                            <option value="{{ $level }}">{{ ucfirst($level) }}</option>
                                        @endforeach
                                    </select>
                                    @error('ticketPriority')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Assigned Employee</label>
                                    <select class="form-select form-select-sm" wire:model="ticketAssigneeId">
                                        <option value="">Unassigned</option>
                                        @foreach ($assignableEmployees as $employee)
                                            <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('ticketAssigneeId')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-sm btn-primary w-100" wire:loading.attr="disabled" wire:target="saveTicketDetails">Save Status</button>
                                </div>
                            </div>
                            @if ($activeTicket->customer)
                                <a class="btn btn-sm btn-outline-secondary mt-2" href="{{ route('customer.details', encrypt($activeTicket->customer_unique_id)) }}">Open Customer Profile</a>
                            @endif
                        </form>
                        @if (filled($activeTicket->description))
                            <div class="border rounded-3 p-3 mb-3 bg-light">
                                <div class="small text-muted fw-semibold mb-1">Original Customer Complaint</div>
                                <div style="white-space:pre-wrap">{{ $activeTicket->description }}</div>
                                <div class="small text-muted mt-2">{{ $activeTicket->created_at?->format('d M Y, h:i A') }}</div>
                            </div>
                        @endif
                        @if (count($typingUsers))
                            <div class="small text-primary mb-2"><i class="bi bi-three-dots me-1"></i>{{ implode(', ', $typingUsers) }} {{ count($typingUsers) === 1 ? 'is' : 'are' }} typing…</div>
                        @endif
                        <div class="border rounded-3 p-3 mb-3" style="height: 430px; overflow-y:auto; background:var(--bs-tertiary-bg,#f8fafc)">
                            @forelse ($messages as $message)
                                <div class="mb-3 d-flex {{ $message->sender_type === 'staff' ? 'justify-content-end' : 'justify-content-start' }}">
                                    <div class="rounded-3 p-3 {{ $message->sender_type === 'staff' ? 'bg-primary text-white' : 'bg-white border' }}" style="max-width:85%; min-width:180px">
                                        <div class="small fw-semibold mb-1">{{ $message->sender_label }}</div>
                                        <div style="white-space:pre-wrap">{{ $message->message }}</div>
                                        @if ($message->attachment_path)
                                            <button type="button" class="btn btn-sm {{ $message->sender_type === 'staff' ? 'btn-light' : 'btn-outline-primary' }} mt-2" wire:click="downloadAttachment({{ $message->id }})">
                                                <i class="bi bi-paperclip me-1"></i>Download attachment
                                            </button>
                                            <div class="small mt-1 opacity-75">{{ number_format(((int) $message->attachment_size) / 1024, 1) }} KB</div>
                                        @endif
                                        <div class="small text-end mt-2 opacity-75">{{ $message->created_at?->format('d M, h:i A') }}</div>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center text-muted py-5">No chat messages yet. The original ticket description is shown above.</div>
                            @endforelse
                        </div>

                        <div class="mb-2">
                            <label class="form-label small">Saved Replies</label>
                            <select class="form-select form-select-sm" wire:model.live="quickReply">
                                <option value="">Choose a saved reply…</option>
                                @foreach ($quickReplies as $quick)
                                    <option value="{{ $quick['message'] }}">{{ $quick['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <form wire:submit="sendReply">
                            <label class="form-label">Reply to Customer</label>
                            <textarea class="form-control" rows="4" wire:model="reply" maxlength="5000"
                                x-data="{typingTimer:null, stopTimer:null}"
                                x-on:input="clearTimeout(typingTimer); clearTimeout(stopTimer); typingTimer=setTimeout(() => $wire.setTyping(true), 450); stopTimer=setTimeout(() => $wire.setTyping(false), 4500)"
                                x-on:blur="$wire.setTyping(false)"
                                placeholder="Type a support reply…"></textarea>
                            @error('reply')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                <div>
                                    <input type="file" class="form-control form-control-sm" wire:model="attachment" accept="image/*,audio/*,application/pdf,video/mp4">
                                    @error('attachment')<div class="text-danger small">{{ $message }}</div>@enderror
                                    <div class="small text-muted mt-1">Images, PDF or TXT · up to 5 MB. Messages are saved to the ticket thread; no SMS is sent automatically.</div>
                                </div>
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="sendReply,attachment">Send Reply</button>
                            </div>
                        </form>

                        <div class="border rounded-3 p-3 mt-4">
                            <div class="fw-semibold mb-1">Assign Field Job</div>
                            <div class="small text-muted mb-3">Create an employee task linked to this support ticket and customer.</div>
                            <form wire:submit="assignFieldJob" class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label small">Assign Technician</label>
                                    <select class="form-select form-select-sm" wire:model="fieldEmployeeId" required>
                                        <option value="">Select employee</option>
                                        @foreach ($assignableEmployees as $employee)
                                            <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('fieldEmployeeId')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small">Priority</label>
                                    <select class="form-select form-select-sm" wire:model="fieldPriority">
                                        @foreach (['low', 'normal', 'high', 'urgent'] as $level)
                                            <option value="{{ $level }}">{{ ucfirst($level) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Visit Date &amp; Time</label>
                                    <input type="datetime-local" class="form-control form-control-sm" wire:model="fieldScheduledAt">
                                    @error('fieldScheduledAt')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Visit Notes</label>
                                    <input type="text" class="form-control form-control-sm" wire:model="fieldNotes" maxlength="2000" placeholder="Location / issue / instructions" required>
                                    @error('fieldNotes')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-12 text-end">
                                    <button type="submit" class="btn btn-sm btn-outline-primary" wire:loading.attr="disabled" wire:target="assignFieldJob">Assign Field Job</button>
                                </div>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="card-body text-center text-muted py-5">Select a conversation to view its messages and respond.</div>
                @endif
            </div>
        </div>
    </div>
</div>
@script
<script>
    let activeSupportTicketChannel = null;
    let activeSupportTicketId = null;

    const subscribeToSupportTicket = (ticketId) => {
        if (!window.Echo || !ticketId) {
            return;
        }

        const normalizedTicketId = String(ticketId);
        if (normalizedTicketId === activeSupportTicketId) {
            return;
        }

        if (activeSupportTicketChannel) {
            window.Echo.leave(activeSupportTicketChannel);
        }

        activeSupportTicketId = normalizedTicketId;
        activeSupportTicketChannel = 'support-ticket.' + normalizedTicketId;

        window.Echo.private(activeSupportTicketChannel)
            .listen('.support-ticket.message', (payload) => {
                if (String(payload.ticket_id) === activeSupportTicketId) {
                    $wire.handleBroadcastMessage(payload);
                }
            })
            .listen('.support-ticket.typing', (payload) => {
                if (String(payload.ticket_id) === activeSupportTicketId) {
                    $wire.handleTypingUpdate(payload);
                }
            });
    };

    subscribeToSupportTicket($wire.activeTicketId);

    $wire.$on('support-ticket-selected', (event) => {
        subscribeToSupportTicket(event.ticketId);
    });
</script>
@endscript
