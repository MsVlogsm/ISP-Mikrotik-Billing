<x-app-layout>
<div class="container-fluid px-1">
    @if(session('support_message'))
        <div class="alert alert-success shadow-sm">{{ session('support_message') }}</div>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="badge rounded-pill text-bg-info mb-2">Integrated Contact CRM</span>
            <h3 class="mb-1">Public Contact Inquiries</h3>
            <p class="text-muted mb-0">Manage all inquiries from the public website contact portal.</p>
        </div>
        <a href="{{ route('xlink.support-center') }}" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="bi bi-arrow-left me-1"></i>Back to Support Center
        </a>
    </div>

    <div class="row g-3 mb-4">
        @foreach([['All Inquiries', $stats['total'], 'primary'], ['New', $stats['new'], 'info'], ['In Progress', $stats['in_progress'], 'warning'], ['Resolved', $stats['resolved'], 'success']] as [$label, $value, $color])
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100 rounded-4">
                    <div class="card-body p-3 p-md-4">
                        <div class="text-muted small mb-2">{{ $label }}</div>
                        <div class="fs-2 fw-bold text-{{ $color }}">{{ number_format($value) }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label for="contact-status-filter" class="form-label small fw-semibold">Status</label>
                    <select id="contact-status-filter" name="status" class="form-select rounded-3">
                        <option value="">All statuses</option>
                        @foreach(['new', 'in_progress', 'resolved'] as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-7">
                    <label for="contact-inquiry-search" class="form-label small fw-semibold">Search inquiries</label>
                    <input id="contact-inquiry-search" type="search" name="q" value="{{ request('q') }}" class="form-control rounded-3" placeholder="Name, mobile, email or message">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-primary rounded-pill w-100">Search</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        @forelse($inquiries as $inquiry)
            @php
                $statusColor = ['new' => 'primary', 'in_progress' => 'warning', 'resolved' => 'success'][$inquiry->status] ?? 'secondary';
            @endphp
            <div class="col-12 col-xxl-6">
                <article class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div class="min-w-0">
                                <h5 class="fw-bold text-truncate mb-1">{{ $inquiry->name }}</h5>
                                <div class="small text-muted">{{ $inquiry->created_at?->format('d M Y · h:i A') }}</div>
                            </div>
                            <span class="badge rounded-pill text-bg-{{ $statusColor }}">{{ ucfirst(str_replace('_', ' ', $inquiry->status)) }}</span>
                        </div>

                        <div class="d-flex flex-wrap gap-3 small mb-3">
                            @if($inquiry->phone)
                                <a class="text-decoration-none" href="tel:{{ $inquiry->phone }}"><i class="bi bi-telephone me-1"></i>{{ $inquiry->phone }}</a>
                            @endif
                            @if($inquiry->email)
                                <a class="text-decoration-none" href="mailto:{{ $inquiry->email }}"><i class="bi bi-envelope me-1"></i>{{ $inquiry->email }}</a>
                            @endif
                        </div>

                        <div class="rounded-3 p-3 mb-3" style="background: var(--bs-tertiary-bg);">
                            <div class="small text-muted fw-semibold mb-1">Customer Message</div>
                            <p class="mb-0 text-break" style="white-space: pre-line;">{{ $inquiry->comment }}</p>
                        </div>

                        <form method="post" action="{{ route('support-center.contact-inquiries.update', $inquiry) }}" class="border-top pt-3">
                            @csrf
                            @method('PUT')
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label for="inquiry-status-{{ $inquiry->id }}" class="form-label small fw-semibold">Status</label>
                                    <select id="inquiry-status-{{ $inquiry->id }}" name="status" class="form-select form-select-sm rounded-3">
                                        @foreach(['new', 'in_progress', 'resolved'] as $status)
                                            <option value="{{ $status }}" @selected($inquiry->status === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label for="inquiry-notes-{{ $inquiry->id }}" class="form-label small fw-semibold">Internal Notes</label>
                                    <textarea id="inquiry-notes-{{ $inquiry->id }}" name="admin_notes" rows="2" maxlength="2000" class="form-control form-control-sm rounded-3" placeholder="Private follow-up notes">{{ $inquiry->admin_notes }}</textarea>
                                </div>
                                <div class="col-12 d-flex justify-content-end">
                                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4">Save Update</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body text-center py-5">
                        <i class="bi bi-inbox fs-1 text-muted"></i>
                        <h5 class="fw-bold mt-3">No contact inquiries found</h5>
                        <p class="text-muted mb-0">New website inquiries will appear here.</p>
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $inquiries->links() }}</div>
</div>
</x-app-layout>
