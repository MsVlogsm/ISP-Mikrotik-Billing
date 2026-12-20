<x-app-layout>
@push('styles')
<style>
.mtf{--mtf-card:#fff;--mtf-bg:#f4f7fb;--mtf-line:#e4eaf1;--mtf-text:#172334;--mtf-muted:#718096;color:var(--mtf-text)}
[data-bs-theme=dark] .mtf{--mtf-card:#181e25;--mtf-bg:#101419;--mtf-line:#2d3742;--mtf-text:#e7edf4;--mtf-muted:#9aa8b7}
.mtf .mtf-hero,.mtf .mtf-card{border:1px solid var(--mtf-line);border-radius:16px;background:var(--mtf-card);box-shadow:0 6px 20px rgba(15,23,42,.035)}
.mtf .mtf-hero{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:20px 22px;margin-bottom:14px}
.mtf .mtf-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:14px}
.mtf .mtf-kpi{padding:16px}
.mtf .mtf-label{color:var(--mtf-muted);font-size:.74rem;font-weight:700}
.mtf .mtf-value{font-size:1.65rem;font-weight:800;letter-spacing:-.04em;margin-top:7px}
.mtf .mtf-card{padding:16px;display:flex;flex-direction:column;gap:12px;height:100%}
.mtf .mtf-card-head{display:flex;align-items:center;justify-content:space-between;gap:10px}
.mtf .mtf-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:12px;background:rgba(29,155,240,.1);color:#1d9bf0;font-size:1.2rem}
.mtf .mtf-name{font-size:.94rem;font-weight:800;overflow-wrap:anywhere}
.mtf .mtf-meta{font-size:.76rem;color:var(--mtf-muted);margin-top:3px}
.mtf .mtf-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.mtf .mtf-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.mtf .mtf-detail{padding:9px 10px;border-radius:10px;background:var(--mtf-bg);min-width:0}
.mtf .mtf-detail small{display:block;color:var(--mtf-muted);font-size:.67rem}
.mtf .mtf-detail strong{display:block;font-size:.78rem;margin-top:3px;overflow-wrap:anywhere}
.mtf .mtf-badge{display:inline-flex;padding:5px 9px;border-radius:999px;font-size:.68rem;font-weight:800;background:var(--mtf-bg);color:var(--mtf-muted)}
.mtf .mtf-badge.ok{background:rgba(18,163,108,.11);color:#12a36c}
.mtf .mtf-actions{display:flex;gap:7px;flex-wrap:wrap;margin-top:auto}
.mtf .mtf-action{border:1px solid var(--mtf-line);border-radius:9px;padding:7px 10px;text-decoration:none;color:var(--mtf-text);font-size:.75rem;font-weight:700}
.mtf .mtf-action.primary{border-color:#1d9bf0;background:#1d9bf0;color:#fff}
.mtf .mtf-action:hover{border-color:#1d9bf0;color:#1d9bf0}
.mtf .mtf-action.primary:hover{color:#fff;background:#157fca}
@media(max-width:1150px){.mtf .mtf-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.mtf .mtf-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mtf .mtf-hero{align-items:flex-start;flex-direction:column}}
@media(max-width:520px){.mtf .mtf-grid,.mtf .mtf-kpis{grid-template-columns:1fr}.mtf .mtf-details{grid-template-columns:1fr}}
</style>
@endpush
<div class="container-fluid px-1 mtf">
    <section class="mtf-hero">
        <div>
            <div class="text-uppercase small fw-bold text-muted">Network / MikroTik</div>
            <h3 class="mb-1 fw-bold">Router Fleet</h3>
            <div class="small text-muted">Router inventory, read-only connection health and live dashboard access.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-outline-primary btn-sm" href="{{ route('network-inventory') }}"><i class="bi bi-diagram-3 me-1"></i>Network Overview</a>
            <a class="btn btn-primary btn-sm" href="{{ route('mikrotik-server') }}"><i class="bi bi-sliders me-1"></i>Router Management</a>
        </div>
    </section>
    <section class="mtf-kpis">
        <article class="mtf-card mtf-kpi"><div class="mtf-label">Total Routers</div><div class="mtf-value">{{ number_format($routers->count()) }}</div><div class="mtf-meta">Registered RouterOS devices</div></article>
        <article class="mtf-card mtf-kpi"><div class="mtf-label">Monitoring Enabled</div><div class="mtf-value text-success">{{ number_format($online) }}</div><div class="mtf-meta">Allowed to receive read-only telemetry</div></article>
        <article class="mtf-card mtf-kpi"><div class="mtf-label">Monitoring Disabled</div><div class="mtf-value">{{ number_format(max(0, $routers->count() - $online)) }}</div><div class="mtf-meta">Not enabled for polling</div></article>
    </section>

    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
        <div><h5 class="fw-bold mb-1">Configured Routers</h5><div class="small text-muted">Open a per-router dashboard for resource, traffic, PPPoE, VLAN and wireless data.</div></div>
        <span class="mtf-badge">{{ $routers->count() }} devices</span>
    </div>

    <section class="mtf-grid">
        @forelse($routers as $router)
            <article class="mtf-card">
                <div class="mtf-card-head">
                    <span class="mtf-icon"><i class="bi bi-router"></i></span>
                    <span class="mtf-badge {{ $router->action === 'connected' ? 'ok' : '' }}">{{ $router->action === 'connected' ? 'Monitoring enabled' : 'Disabled' }}</span>
                </div>
                <div>
                    <div class="mtf-name">{{ $router->router_name }}</div>
                    <div class="mtf-meta"><i class="bi bi-geo-alt me-1"></i>{{ $router->location ?: 'Location not recorded' }}</div>
                </div>
                <div class="mtf-details">
                    <div class="mtf-detail"><small>Management IP</small><strong>{{ $router->ip_address ?: '—' }}</strong></div>
                    <div class="mtf-detail"><small>API / SSL</small><strong>{{ $router->api_port ?: '—' }} / {{ $router->api_ssl ? 'TLS' : 'Plain' }}</strong></div>
                    <div class="mtf-detail"><small>Last successful check</small><strong>{{ $router->last_checked_at?->diffForHumans() ?: 'Not checked' }}</strong></div>
                    <div class="mtf-detail"><small>Measured latency</small><strong>{{ $router->last_latency_ms !== null ? $router->last_latency_ms.' ms' : 'No sample' }}</strong></div>
                </div>
                <div class="mtf-actions">
                    <a class="mtf-action primary" href="{{ route('network-inventory.mikrotik.dashboard', $router) }}"><i class="bi bi-speedometer2 me-1"></i>Router Dashboard</a>
                    <a class="mtf-action" href="{{ route('mikrotik-server') }}"><i class="bi bi-sliders me-1"></i>Manage</a>
                </div>
            </article>
        @empty
            <div class="mtf-card text-center text-muted" style="grid-column:1/-1;padding:44px 20px">No MikroTik routers have been configured yet.</div>
        @endforelse
    </section>
</div>
</x-app-layout>