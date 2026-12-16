<x-app-layout>
<div class="container-fluid px-1 mobile-app-activation">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="mb-1"><i class="bi bi-phone me-2"></i>Mobile App Activation</h3>
            <div class="text-muted">Connect the X-Link Billing Android app to this billing server by scanning a secure QR code.</div>
        </div>
        <span class="badge bg-success-subtle text-success px-3 py-2">Server ready</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted">API Server</div><div class="fw-bold mt-2">bill.xlinkbd.net</div><div class="small text-muted">HTTPS · /api</div></div></div></div>
        <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted">Activated Devices</div><div class="fs-3 fw-bold mt-1">{{ $devices->count() }}</div><div class="small text-muted">Registered mobile installations</div></div></div></div>
        <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted">Pairing Security</div><div class="fw-bold mt-2">One-time QR</div><div class="small text-muted">Single device · 5-minute expiry</div></div></div></div>
        <div class="col-md-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted">App Access</div><div class="fw-bold mt-2">Role-based login</div><div class="small text-muted">Admin / NOC / Client</div></div></div></div>
    </div>

    <div class="row g-3 align-items-stretch mb-4">
        <div class="col-xl-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 pt-3 px-3">
                    <h5 class="mb-1">Scan to Connect</h5>
                    <div class="small text-muted">Open X-Link Billing on your phone and choose “Scan QR Code”.</div>
                </div>
                <div class="card-body text-center">
                    @if($qrImage)
                        <div class="activation-qr mx-auto mb-3">{!! $qrImage !!}</div>
                        <div class="fw-semibold">Waiting for mobile scan…</div>
                        <div class="small text-muted mt-1">This QR code expires at {{ $expiresAt->format('d M Y, h:i:s A') }}.</div>
                        <div id="pairing-status" class="alert alert-info mt-3 mb-0" role="status">Keep this page open while the phone scans the code.</div>
                        <div id="pairing-status-url" data-url="{{ route('mobile-app-activation.sessions.status', $pairingSession) }}" hidden></div>
                    @else
                        <div class="activation-placeholder mx-auto mb-3"><i class="bi bi-qr-code-scan"></i></div>
                        <div class="fw-semibold">No active pairing QR code</div>
                        <p class="small text-muted mt-2 mb-3">Generate a temporary QR code. It can connect one device only and does not sign in an account.</p>
                    @endif
                    <form method="POST" action="{{ route('mobile-app-activation.sessions.store') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-qr-code me-2"></i>{{ $qrImage ? 'Generate New QR Code' : 'Generate QR Code' }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 pt-3 px-3"><h5 class="mb-1">How to activate</h5><div class="small text-muted">One-time setup for each mobile installation.</div></div>
                <div class="card-body">
                    <div class="activation-step"><span>1</span><div><div class="fw-semibold">Open the X-Link Billing APK</div><div class="small text-muted">Launch the official app on your Android phone.</div></div></div>
                    <div class="activation-step"><span>2</span><div><div class="fw-semibold">Tap “Scan QR Code”</div><div class="small text-muted">Use the scanner on the app’s server setup / sign-in screen.</div></div></div>
                    <div class="activation-step"><span>3</span><div><div class="fw-semibold">Scan the QR code on this page</div><div class="small text-muted">The app securely registers this device and saves the API server address.</div></div></div>
                    <div class="activation-step"><span>4</span><div><div class="fw-semibold">Sign in with your own account</div><div class="small text-muted">Admin/NOC staff use their approved email; customers use their PPPoE username. QR activation does not grant account access.</div></div></div>
                    <div class="alert alert-warning mt-3 mb-0 small"><i class="bi bi-shield-lock me-1"></i>For security, each QR code works once, expires after five minutes, and contains no username, password or login token.</div>
                    <div class="mt-3 small text-muted">API base URL: <code>https://bill.xlinkbd.net/api</code></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-0 pt-3 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h5 class="mb-1">Activated Devices History</h5><div class="small text-muted">Mobile installations that have paired with this server.</div></div>
            <span class="badge bg-light text-dark">{{ $devices->count() }} devices</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Device Details</th><th>Platform / OS</th><th>IP Address</th><th>Activated At</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($devices as $device)
                    <tr>
                        <td><div class="fw-semibold">{{ $device->device_name }}</div><div class="small text-muted">{{ trim(($device->manufacturer ?? '').' '.($device->model ?? '')) ?: 'Android device' }} · {{ $device->app_version ?: 'App version unavailable' }}</div></td>
                        <td>{{ strtoupper($device->platform) }}<div class="small text-muted">{{ $device->os_version ?: 'OS version unavailable' }}</div></td>
                        <td>{{ $device->ip_address ?: '—' }}</td>
                        <td>{{ $device->activated_at?->format('d M Y, h:i A') }}</td>
                        <td><span class="badge bg-success-subtle text-success">Activated</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No mobile devices have been activated yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.mobile-app-activation .activation-qr{width:min(100%,300px);padding:14px;background:#fff;border:1px solid #e5e7eb;border-radius:16px}.mobile-app-activation .activation-qr svg{display:block;width:100%;height:auto}.mobile-app-activation .activation-placeholder{width:220px;height:220px;border:2px dashed #cbd5e1;border-radius:16px;display:grid;place-items:center;color:#94a3b8;font-size:84px}.mobile-app-activation .activation-step{display:flex;align-items:flex-start;gap:14px;padding:15px 0;border-bottom:1px solid #edf0f4}.mobile-app-activation .activation-step:last-of-type{border-bottom:0}.mobile-app-activation .activation-step>span{width:34px;height:34px;flex:0 0 34px;border-radius:50%;background:#e8f2ff;color:#1769aa;display:grid;place-items:center;font-weight:700}
</style>
@if($pairingSession)
<script>
(() => {
    const statusNode = document.getElementById('pairing-status');
    const statusUrl = document.getElementById('pairing-status-url')?.dataset.url;
    if (!statusNode || !statusUrl) return;
    let finished = false;
    const poll = async () => {
        if (finished) return;
        try {
            const response = await fetch(statusUrl, {headers: {'Accept': 'application/json'}});
            if (!response.ok) return;
            const data = await response.json();
            if (data.status === 'activated') {
                finished = true;
                const device = data.device?.device_name || 'Android device';
                statusNode.className = 'alert alert-success mt-3 mb-0';
                statusNode.textContent = device + ' connected successfully. Refreshing device history…';
                window.setTimeout(() => window.location.reload(), 1400);
            } else if (data.status === 'expired') {
                finished = true;
                statusNode.className = 'alert alert-warning mt-3 mb-0';
                statusNode.textContent = 'This QR code expired. Generate a new QR code to continue.';
            }
        } catch (_) {
            // Keep polling while the admin page is open.
        }
    };
    window.setInterval(poll, 2500);
})();
</script>
@endif
</x-app-layout>

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]