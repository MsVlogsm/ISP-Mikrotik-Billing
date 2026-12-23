<x-app-layout>
<div class="container-fluid px-1">
    @if(session('support_message')) <div class="alert alert-success shadow-sm">{{ session('support_message') }}</div> @endif
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2"><span class="rounded-3 p-2" style="background:#e8f4ff;color:#1687d9"><i class="bi bi-headset fs-4"></i></span><div><h3 class="mb-0">X-Link Call Centre</h3><div class="text-muted small">NOC · Support · Customer callbacks</div></div></div>
        </div>
        <a href="{{ route('xlink.communication-center') }}" class="btn btn-outline-primary"><i class="bi bi-arrow-left me-1"></i>Communication Center</a>
    </div>

    <div class="row g-3 mb-4">
        @foreach([['Calls today',$stats['calls_today'],'primary','telephone'],['Answered today',$stats['answered_today'],'success','telephone-inbound'],['Waiting now',$stats['waiting'],'warning','headset'],['Missed today',$stats['missed_today'],'danger','telephone-x'],['Active calls',$stats['active'],'info','soundwave'],['Open callbacks',$stats['callbacks'],'secondary','calendar-check']] as [$label,$value,$color,$icon])
            <div class="col-6 col-md-4 col-xl-2"><div class="card shadow-sm border-0 h-100"><div class="card-body"><div class="d-flex align-items-center justify-content-between"><small class="text-muted">{{ $label }}</small><i class="bi bi-{{ $icon }} text-{{ $color }}"></i></div><div class="fs-3 fw-bold text-{{ $color }}">{{ number_format($value) }}</div></div></div></div>
        @endforeach
    </div>

    <ul class="nav nav-pills gap-2 mb-3">
        @foreach(['overview'=>'Overview','queue'=>'Waiting Queue','agents'=>'Team','callbacks'=>'Callbacks','history'=>'Call History'] as $key=>$label)
            <li class="nav-item"><a class="nav-link {{ $tab===$key?'active':'' }}" href="{{ route('xlink.support-call-centre',['tab'=>$key]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    @if($tab==='overview' || $tab==='queue')
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center"><strong><i class="bi bi-telephone-inbound me-2 text-primary"></i>Waiting now</strong><span class="badge bg-warning text-dark">{{ $waitingCalls->count() }} waiting</span></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0"><thead><tr><th>Customer</th><th>Ticket</th><th>Waiting since</th><th>Queue status</th><th>Action</th></tr></thead><tbody>
                @forelse($waitingCalls as $call)
                    <tr><td><strong>{{ $call->ticket?->customer?->customer_name ?? 'Customer' }}</strong><br><small class="text-muted">{{ $call->ticket?->customer_unique_id ?? '—' }}</small></td><td>{{ $call->ticket?->ticket_no ?? 'Direct call' }}<br><small class="text-muted">{{ $call->ticket?->subject }}</small></td><td>{{ $call->started_at?->diffForHumans() }}</td><td><span class="badge bg-warning text-dark">Ringing</span></td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('support-center.tickets',['q'=>$call->ticket?->ticket_no]) }}">Open ticket</a></td></tr>
                @empty <tr><td colspan="5" class="text-center text-muted py-4">No calls are waiting.</td></tr> @endforelse
                </tbody></table>
            </div>
        </div>
    @endif

    @if($tab==='overview' || $tab==='agents')
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white"><strong><i class="bi bi-people me-2 text-primary"></i>Agent team</strong></div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Agent</th><th>Role</th><th>Status</th><th>Last activity</th><th>Active call</th></tr></thead><tbody>
            @forelse($agents as $agent)
                <tr><td class="fw-semibold">{{ $agent->name }}</td><td>{{ $agent->roles }}</td><td><span class="badge {{ $agent->status==='online'?'bg-success':($agent->status==='away'?'bg-warning text-dark':($agent->status==='busy'?'bg-primary':'bg-secondary')) }}">{{ ucfirst($agent->status) }}</span></td><td>{{ $agent->last_seen_at?->diffForHumans() ?? 'Not signed in' }}</td><td>{{ $agent->current_call_id ? '#'.$agent->current_call_id : '—' }}</td></tr>
            @empty <tr><td colspan="5" class="text-center text-muted py-4">No staff accounts found.</td></tr> @endforelse
            </tbody></table></div>
            <div class="card-footer bg-white small text-muted">Agent availability is based on each mobile app's last presence update; inactive sessions are shown offline after three minutes.</div>
        </div>
    @endif

    @if($tab==='overview' || $tab==='callbacks')
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center"><strong><i class="bi bi-calendar2-check me-2 text-primary"></i>Callback queue</strong><a href="{{ route('xlink.support-call-centre',['tab'=>'callbacks']) }}">View all</a></div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Customer</th><th>Ticket</th><th>Requested</th><th>Assigned</th><th>Status / Schedule</th><th>Update</th></tr></thead><tbody>
            @forelse($callbacks as $callback)
                <tr><td><strong>{{ $callback->customer?->customer_name }}</strong><br><small class="text-muted">{{ $callback->customer?->customer_unique_id }} · {{ $callback->customer?->mobile }}</small></td><td>{{ $callback->ticket?->ticket_no ?? '—' }}</td><td>{{ $callback->requested_at?->format('d M H:i') }}</td><td>{{ $callback->assignee?->name ?? 'Unassigned' }}</td><td><span class="badge bg-{{ $callback->status==='requested'?'warning':'info' }} text-dark">{{ ucfirst($callback->status) }}</span><br><small class="text-muted">{{ $callback->scheduled_at?->format('d M H:i') ?? 'Not scheduled' }}</small></td><td>
                    <form method="POST" action="{{ route('support-call-centre.callbacks.update',$callback) }}" class="d-flex flex-column gap-1" style="min-width:210px">@csrf @method('PATCH')
                        <select name="assigned_to" class="form-select form-select-sm"><option value="">Unassigned</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected($callback->assigned_to===$person->id)>{{ $person->name }}</option>@endforeach</select>
                        <input type="datetime-local" name="scheduled_at" class="form-control form-control-sm" value="{{ $callback->scheduled_at?->format('Y-m-d\TH:i') }}">
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Callback note" value="{{ $callback->note }}">
                        <select name="status" class="form-select form-select-sm"><option value="requested" @selected($callback->status==='requested')>Requested</option><option value="scheduled" @selected($callback->status==='scheduled')>Scheduled</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select>
                        <button class="btn btn-sm btn-primary">Save</button>
                    </form>
                </td></tr>
            @empty <tr><td colspan="6" class="text-center text-muted py-4">No callback requests are open.</td></tr> @endforelse
            </tbody></table></div>
            {{ $callbacks->links() }}
        </div>
    @endif

    @if($tab==='overview' || $tab==='history')
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-white"><strong><i class="bi bi-clock-history me-2 text-primary"></i>Call history</strong></div>
            <div class="card-body border-bottom"><form method="GET" action="{{ route('xlink.support-call-centre') }}" class="row g-2 align-items-end"><input type="hidden" name="tab" value="history"><div class="col-md-3"><label class="form-label small">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach(['ringing','accepted','ended','rejected','missed','expired'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div><div class="col-md-3"><label class="form-label small">From</label><input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control"></div><div class="col-md-3"><label class="form-label small">To</label><input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control"></div><div class="col-md-3"><button class="btn btn-outline-primary w-100">Filter history</button></div></form></div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Call</th><th>Customer</th><th>Ticket</th><th>Start</th><th>Answered</th><th>End</th><th>Status</th></tr></thead><tbody>
            @forelse($history as $call)
                <tr><td>#{{ $call->id }}</td><td>{{ $call->ticket?->customer?->customer_name ?? '—' }}<br><small class="text-muted">{{ $call->ticket?->customer_unique_id }}</small></td><td>{{ $call->ticket?->ticket_no ?? '—' }}</td><td>{{ $call->started_at?->format('d M H:i:s') }}</td><td>{{ $call->answered_at?->format('d M H:i:s') ?? '—' }}</td><td>{{ $call->ended_at?->format('d M H:i:s') ?? '—' }}</td><td><span class="badge bg-secondary">{{ ucfirst($call->status) }}</span></td></tr>
            @empty <tr><td colspan="7" class="text-center text-muted py-4">No call history found.</td></tr> @endforelse
            </tbody></table></div>
            {{ $history->links() }}
        </div>
    @endif
</div>
</x-app-layout>