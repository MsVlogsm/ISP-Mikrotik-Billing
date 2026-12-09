<div class="container-fluid px-1" wire:poll.15s="refreshBoard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <div class="text-uppercase text-muted small fw-semibold">Support Centre</div>
            <h3 class="mb-1">Employee Task Board</h3>
            <div class="text-muted small">Assign field work, track technician progress, capture GPS updates and review task history.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('xlink.support-center') }}" class="btn btn-outline-secondary">Support Centre</a>
            <button type="button" class="btn btn-outline-primary" wire:click="$refresh">Refresh Board</button>
        </div>
    </div>

    @if (session('task_message'))
        <div class="alert alert-success">{{ session('task_message') }}</div>
    @endif

    <div class="row g-3 mb-4">
        @foreach ([['Total Tasks', $stats['total'], 'primary'], ['Assigned', $stats['assigned'], 'secondary'], ['In Progress', $stats['active'], 'info'], ['Escalated', $stats['escalated'], 'warning'], ['Resolved', $stats['resolved'], 'success']] as [$label, $value, $tone])
            <div class="col-6 col-md">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="small text-muted">{{ $label }}</div>
                    <div class="fs-3 fw-bold text-{{ $tone }}">{{ number_format($value) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><button type="button" class="nav-link {{ $activeTab === 'board' ? 'active' : '' }}" wire:click="setTab('board')">Task Board</button></li>
        <li class="nav-item"><button type="button" class="nav-link {{ $activeTab === 'updates' ? 'active' : '' }}" wire:click="setTab('updates')">Task Updates</button></li>
        <li class="nav-item"><button type="button" class="nav-link {{ $activeTab === 'reports' ? 'active' : '' }}" wire:click="setTab('reports')">Reports</button></li>
    </ul>

    @if ($activeTab === 'board')
        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC']))
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Create / Assign Task</div>
                <div class="card-body">
                    <form wire:submit="createTask" class="row g-3">
                        <div class="col-lg-4">
                            <label class="form-label">Task Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" wire:model="title" maxlength="190" required placeholder="e.g. Check customer fibre link">
                            @error('title') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Assign Employee <span class="text-danger">*</span></label>
                            <select class="form-select" wire:model="assignedTo" required>
                                <option value="">Select employee</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                @endforeach
                            </select>
                            @error('assignedTo') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Customer (Optional)</label>
                            <select class="form-select" wire:model="customerId">
                                <option value="">No customer linked</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->id }}">{{ $customer->customer_name }} · {{ $customer->customer_unique_id }}</option>
                                @endforeach
                            </select>
                            @error('customerId') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-lg-2">
                            <label class="form-label">Priority</label>
                            <select class="form-select" wire:model="priority">
                                @foreach (['low', 'normal', 'high', 'urgent'] as $level)
                                    <option value="{{ $level }}">{{ ucfirst($level) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Schedule Date &amp; Time</label>
                            <input type="datetime-local" class="form-control" wire:model="scheduledAt">
                            @error('scheduledAt') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-lg-7">
                            <label class="form-label">Task Note</label>
                            <textarea class="form-control" rows="2" wire:model="description" maxlength="3000" placeholder="Work instructions, address or access notes"></textarea>
                            @error('description') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-lg-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled" wire:target="createTask">Assign Task</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <form class="row g-2" wire:submit.prevent="$refresh">
                    <div class="col-lg-5">
                        <label class="form-label small">Search</label>
                        <input type="search" class="form-control" wire:model.live.debounce.300ms="search" placeholder="Task, customer, CID or employee">
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label small">Status</label>
                        <select class="form-select" wire:model.live="statusFilter">
                            <option value="">All Statuses</option>
                            @foreach (['assigned', 'on_the_way', 'reached', 'working', 'need_escalation', 'resolved', 'cancelled'] as $status)
                                <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label small">Priority</label>
                        <select class="form-select" wire:model.live="priorityFilter">
                            <option value="">All Priorities</option>
                            @foreach (['low', 'normal', 'high', 'urgent'] as $level)
                                <option value="{{ $level }}">{{ ucfirst($level) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary w-100" wire:click="$set('search', '')">Clear Search</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Task</th><th>Customer</th><th>Employee</th><th>Priority</th><th>Schedule</th><th>Status</th><th>Location</th><th>Actions</th></tr></thead>
                    <tbody>
                    @forelse ($tasks as $task)
                        <tr>
                            <td>
                                <button type="button" class="btn btn-link p-0 fw-semibold text-decoration-none" wire:click="selectTask({{ $task->id }})">{{ $task->title }}</button>
                                <div class="small text-muted">#{{ $task->id }} · {{ $task->created_at?->format('d M, h:i A') }}</div>
                            </td>
                            <td>
                                @if ($task->customer)
                                    {{ $task->customer->customer_name }}<div class="small text-muted">{{ $task->customer->customer_unique_id }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>{{ $task->assignee?->name ?: 'Unassigned' }}</td>
                            <td><span class="badge {{ $task->priority === 'urgent' ? 'bg-danger' : ($task->priority === 'high' ? 'bg-warning text-dark' : 'bg-light text-dark') }}">{{ ucfirst($task->priority) }}</span></td>
                            <td>{{ $task->scheduled_at?->format('d M Y, h:i A') ?: 'Not scheduled' }}</td>
                            <td><span class="badge bg-secondary">{{ ucfirst(str_replace('_', ' ', $task->status)) }}</span></td>
                            <td>
                                @if ($task->latitude !== null && $task->longitude !== null)
                                    <a href="https://maps.google.com/?q={{ $task->latitude }},{{ $task->longitude }}" target="_blank" rel="noopener">View GPS</a>
                                    <div class="small text-muted">{{ $task->location_updated_at?->diffForHumans() }}</div>
                                @else
                                    <span class="text-muted">Not shared</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary" wire:click="selectTask({{ $task->id }})">Details</button>
                                    @foreach ($this->availableNextStatuses($task) as $nextStatus)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="updateStatus({{ $task->id }}, '{{ $nextStatus }}')" wire:loading.attr="disabled">
                                            {{ ucfirst(str_replace('_', ' ', $nextStatus)) }}
                                        </button>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No tasks match this filter.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $tasks->links() }}</div>
        </div>

        @if ($selectedTask)
            <div class="card border-0 shadow-sm mt-3">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Task #{{ $selectedTask->id }} · {{ $selectedTask->title }}</strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="$set('selectedTaskId', null)">Close</button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3"><div class="small text-muted">Assigned To</div><strong>{{ $selectedTask->assignee?->name ?: 'Unassigned' }}</strong></div>
                        <div class="col-md-3"><div class="small text-muted">Customer</div><strong>{{ $selectedTask->customer?->customer_name ?: 'Not linked' }}</strong></div>
                        <div class="col-md-3"><div class="small text-muted">Status</div><strong>{{ ucfirst(str_replace('_', ' ', $selectedTask->status)) }}</strong></div>
                        <div class="col-md-3"><div class="small text-muted">Last GPS Update</div><strong>{{ $selectedTask->location_updated_at?->format('d M Y, h:i A') ?: 'Not available' }}</strong></div>
                    </div>
                    @if ($selectedTask->description)
                        <p class="mb-3">{{ $selectedTask->description }}</p>
                    @endif
                    <form wire:submit="addUpdate({{ $selectedTask->id }})" class="row g-2 mb-3">
                        <div class="col-md-9"><label class="form-label">Task Update / Note</label><textarea class="form-control" rows="2" wire:model="updateNote" maxlength="2000" required></textarea>@error('updateNote')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                        <div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100" type="submit">Add Update</button></div>
                    </form>
                    <button type="button" class="btn btn-outline-success btn-sm" x-data x-on:click="
                        if (!navigator.geolocation) { alert('GPS is not available in this browser.'); return; }
                        navigator.geolocation.getCurrentPosition(
                            position => $wire.updateLocation(position.coords.latitude, position.coords.longitude),
                            () => alert('Location permission was not granted or GPS is unavailable.')
                        )
                    ">Capture Current GPS</button>
                    <div class="mt-3">
                        <strong>Task Updates</strong>
                        <div class="list-group list-group-flush mt-2">
                            @forelse ($selectedTask->updates as $update)
                                <div class="list-group-item px-0">
                                    <div class="d-flex justify-content-between gap-2">
                                        <strong>{{ $update->user?->name ?: 'System' }}</strong>
                                        <small class="text-muted">{{ $update->created_at?->format('d M Y, h:i A') }}</small>
                                    </div>
                                    @if ($update->status)<span class="badge bg-light text-dark">{{ ucfirst(str_replace('_', ' ', $update->status)) }}</span>@endif
                                    <div>{{ $update->note }}</div>
                                    @if ($update->latitude !== null && $update->longitude !== null)
                                        <a class="small" href="https://maps.google.com/?q={{ $update->latitude }},{{ $update->longitude }}" target="_blank" rel="noopener">Open recorded GPS location</a>
                                    @endif
                                </div>
                            @empty
                                <div class="text-muted small py-2">No task updates recorded.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @elseif ($activeTab === 'updates')
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold">Recent Task Updates</div>
            <div class="list-group list-group-flush">
                @forelse ($recentUpdates as $update)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <strong>{{ $update->task?->title ?: 'Task' }} · {{ $update->user?->name ?: 'System' }}</strong>
                            <small class="text-muted">{{ $update->created_at?->diffForHumans() }}</small>
                        </div>
                        @if ($update->status)<span class="badge bg-secondary">{{ ucfirst(str_replace('_', ' ', $update->status)) }}</span>@endif
                        <div>{{ $update->note }}</div>
                    </div>
                @empty
                    <div class="list-group-item text-muted">No task updates found.</div>
                @endforelse
            </div>
        </div>
    @else
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold">Task Report</div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ([['Total', $stats['total']], ['Assigned', $stats['assigned']], ['In Progress', $stats['active']], ['Escalated', $stats['escalated']], ['Resolved', $stats['resolved']]] as [$label, $value])
                        <div class="col-6 col-md"><div class="border rounded-3 p-3"><div class="small text-muted">{{ $label }}</div><div class="fs-4 fw-bold">{{ number_format($value) }}</div></div></div>
                    @endforeach
                </div>
                <p class="small text-muted mt-3 mb-0">Report totals respect the current user's task visibility and the active search/status filters.</p>
            </div>
        </div>
    @endif
</div>
