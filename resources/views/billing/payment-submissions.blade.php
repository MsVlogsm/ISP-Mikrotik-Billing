<x-app-layout>
    <x-slot name="header">Manual Payment Submission</x-slot>
    <div class="container-fluid px-2 px-lg-3 py-3">
        @if(session('payment_submission_message'))<div class="alert alert-success">{{ session('payment_submission_message') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <div class="row g-3 mb-3">
            @foreach(['pending'=>'Pending Review','approved'=>'Approved','rejected'=>'Rejected','total'=>'All Submissions'] as $key=>$label)
                <div class="col-6 col-xl-3"><div class="rounded-3 border bg-white p-3 shadow-sm"><div class="small text-muted">{{ $label }}</div><div class="fs-3 fw-bold">{{ number_format($stats[$key]) }}</div></div></div>
            @endforeach
        </div>
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-6"><label class="form-label">Search Customer</label><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Customer ID, name or mobile"></div>
            <div class="col-12 col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['pending','approved','rejected'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <div class="col-12 col-md-3"><button class="btn btn-primary w-100">Filter</button></div>
        </form>
        <div class="table-responsive rounded-3 border bg-white shadow-sm">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Customer</th><th>Submitted Payment</th><th>Proof / Reference</th><th>Status</th><th style="min-width:260px">Review</th></tr></thead>
                <tbody>
                @forelse($submissions as $submission)
                    <tr>
                        <td><strong>{{ $submission->customer?->customer_name ?: 'Unknown customer' }}</strong><div class="small text-muted">{{ $submission->customer?->customer_unique_id }}</div><div class="small text-muted">{{ $submission->customer?->mobile }}</div></td>
                        <td><strong>{{ siteUrlSettings('site_currency') ?: '৳' }}{{ number_format((float) $submission->amount, 2) }}</strong><div class="small text-muted">{{ ucfirst($submission->payment_method) }} · {{ $submission->paid_at?->format('d M Y, h:i A') }}</div></td>
                        <td>@if($submission->transaction_reference)<div class="small">Ref: <code>{{ $submission->transaction_reference }}</code></div>@endif @if($submission->proof_path)<a href="{{ route('payment-submissions.proof', $submission) }}" class="btn btn-sm btn-outline-primary mt-1">View Proof</a>@endif @if($submission->customer_note)<div class="small text-muted mt-1">{{ $submission->customer_note }}</div>@endif</td>
                        <td><span class="badge {{ $submission->status==='approved'?'text-bg-success':($submission->status==='rejected'?'text-bg-secondary':'text-bg-warning') }}">{{ ucfirst($submission->status) }}</span>@if($submission->reviewer)<div class="small text-muted mt-1">{{ $submission->reviewer->name }} · {{ $submission->reviewed_at?->format('d M Y') }}</div>@endif @if($submission->review_note)<div class="small text-muted mt-1">{{ $submission->review_note }}</div>@endif</td>
                        <td>
                            @if($submission->status==='pending')
                                <form method="POST" action="{{ route('payment-submissions.approve', $submission) }}" class="mb-2">@csrf<input name="review_note" class="form-control form-control-sm mb-2" maxlength="2000" placeholder="Optional approval note"><button class="btn btn-sm btn-success w-100" onclick="return confirm('Approve and post this receipt to the paid accounting ledger?')">Approve &amp; Post Receipt</button></form>
                                <form method="POST" action="{{ route('payment-submissions.reject', $submission) }}">@csrf<input name="review_note" class="form-control form-control-sm mb-2" required maxlength="2000" placeholder="Reason for rejection"><button class="btn btn-sm btn-outline-danger w-100">Reject Submission</button></form>
                            @elseif($submission->collectionSummary)<div class="small text-success">Posted receipt #{{ $submission->collectionSummary->invoice_no }}</div>
                            @else<span class="small text-muted">No accounting entry created.</span>@endif
                        </td>
                    </tr>
                @empty<tr><td colspan="5" class="py-5 text-center text-muted">No payment submissions found.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $submissions->links() }}</div>
        <p class="small text-muted mt-3">Only approved submissions enter the paid collection ledger. Pending or rejected records do not affect billing balances or revenue reports.</p>
    </div>
</x-app-layout>
