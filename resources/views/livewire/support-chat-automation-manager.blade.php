<div class="container-fluid px-1">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <div class="text-uppercase text-muted small fw-semibold">Communication Center</div>
            <h3 class="mb-1">Chat Automation Rules</h3>
            <div class="text-muted small">Send one-time automated replies for new tickets, first customer messages and matching keywords.</div>
        </div>
        <a href="{{ route('xlink.communication-center') }}" class="btn btn-outline-secondary">Communication Center</a>
    </div>

    @if (session('automation_message'))<div class="alert alert-success">{{ session('automation_message') }}</div>@endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">Create Automation Rule</div>
        <div class="card-body">
            <form wire:submit="save" class="row g-3">
                <div class="col-lg-3">
                    <label class="form-label">Rule Name</label>
                    <input class="form-control" wire:model="name" maxlength="120" required placeholder="Welcome acknowledgement">
                    @error('name')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-lg-3">
                    <label class="form-label">Trigger</label>
                    <select class="form-select" wire:model.live="trigger_type">
                        <option value="ticket_created">New ticket created</option>
                        <option value="first_customer_message">First customer message</option>
                        <option value="keyword">Customer message contains keyword</option>
                    </select>
                    @error('trigger_type')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @if ($trigger_type === 'keyword')
                    <div class="col-lg-2">
                        <label class="form-label">Keyword</label>
                        <input class="form-control" wire:model="keyword" maxlength="120" required placeholder="payment">
                        @error('keyword')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endif
                <div class="col-lg-2">
                    <label class="form-label">Priority</label>
                    <input type="number" min="1" max="9999" class="form-control" wire:model="priority" required>
                    @error('priority')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label">Automated Reply</label>
                    <textarea class="form-control" rows="3" maxlength="3000" wire:model="response_text" required placeholder="Write the reply that will appear in the customer's ticket thread."></textarea>
                    @error('response_text')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 text-end">
                    <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="save">Save Automation Rule</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Saved Rules</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Rule</th><th>Trigger</th><th>Reply</th><th>Runs</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($rules as $rule)
                        <tr>
                            <td><strong>{{ $rule->name }}</strong><div class="small text-muted">Priority {{ $rule->priority }}</div></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $rule->trigger_type)) }}@if($rule->keyword)<div class="small text-muted">Keyword: {{ $rule->keyword }}</div>@endif</td>
                            <td style="min-width:260px">{{ \Illuminate\Support\Str::limit($rule->response_text, 120) }}</td>
                            <td>{{ number_format($rule->runs_count) }}</td>
                            <td><span class="badge {{ $rule->active ? 'bg-success' : 'bg-secondary' }}">{{ $rule->active ? 'Active' : 'Paused' }}</span></td>
                            <td><div class="d-flex gap-1"><button class="btn btn-sm btn-outline-primary" wire:click="toggle({{ $rule->id }})">{{ $rule->active ? 'Pause' : 'Activate' }}</button><button class="btn btn-sm btn-outline-danger" wire:click="delete({{ $rule->id }})" wire:confirm="Remove this automation rule?">Delete</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No automation rules have been created.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
