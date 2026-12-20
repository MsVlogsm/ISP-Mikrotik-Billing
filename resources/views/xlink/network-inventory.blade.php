<x-app-layout>
@push('styles')
<style>
.nci{--nci-card:#fff;--nci-bg:#f4f7fb;--nci-line:#e4eaf1;--nci-text:#172334;--nci-muted:#718096;--nci-blue:#1d9bf0;--nci-green:#12a36c;--nci-orange:#d97706;--nci-red:#dc4c4c;color:var(--nci-text)}
[data-bs-theme=dark] .nci{--nci-card:#181e25;--nci-bg:#101419;--nci-line:#2d3742;--nci-text:#e7edf4;--nci-muted:#9aa8b7}
.nci .nci-hero{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:22px 24px;border:1px solid var(--nci-line);border-radius:18px;background:var(--nci-card);box-shadow:0 8px 24px rgba(15,23,42,.04);margin-bottom:16px}
.nci .nci-eyebrow{color:var(--nci-muted);font-size:.72rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
.nci h2{font-size:1.65rem;font-weight:800;letter-spacing:-.035em;margin:5px 0}
.nci .nci-subtitle{color:var(--nci-muted);font-size:.8rem}
.nci .nci-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}
.nci .nci-card{min-width:0;border:1px solid var(--nci-line);border-radius:15px;background:var(--nci-card);box-shadow:0 6px 20px rgba(15,23,42,.03);padding:16px}
.nci .nci-kpi-top{display:flex;justify-content:space-between;align-items:center}
.nci .nci-icon{width:38px;height:38px;border-radius:11px;display:grid;place-items:center;color:var(--nci-blue);background:rgba(29,155,240,.1);font-size:1.05rem}
.nci .nci-label{font-size:.74rem;font-weight:700;color:var(--nci-muted)}
.nci .nci-value{font-size:1.7rem;line-height:1.15;font-weight:800;letter-spacing:-.04em;margin-top:10px}
.nci .nci-meta{font-size:.72rem;color:var(--nci-muted);margin-top:5px}
.nci .nci-device-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:16px}
.nci .nci-device{position:relative;overflow:hidden;display:flex;flex-direction:column;gap:12px;min-height:142px;padding:16px;border:1px solid var(--nci-line);border-radius:15px;background:var(--nci-card);color:var(--nci-text);text-decoration:none;transition:transform .18s,border-color .18s,box-shadow .18s}
.nci .nci-device:hover{transform:translateY(-2px);border-color:var(--nci-blue);box-shadow:0 12px 28px rgba(29,155,240,.11);color:var(--nci-text)}
.nci .nci-device-head{display:flex;align-items:center;justify-content:space-between;gap:10px}
.nci .nci-device-icon{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--nci-bg);color:var(--nci-blue);font-size:1.2rem}
.nci .nci-device-count{font-size:1.45rem;font-weight:800;letter-spacing:-.04em}
.nci .nci-device-name{font-weight:800;font-size:.85rem}
.nci .nci-device-foot{display:flex;justify-content:space-between;align-items:center;gap:8px;color:var(--nci-muted);font-size:.7rem}
.nci .nci-lower-grid{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:14px;margin-bottom:16px}
.nci .nci-panel{border:1px solid var(--nci-line);border-radius:15px;background:var(--nci-card);overflow:hidden;min-width:0}
.nci .nci-panel-head{padding:15px 17px;border-bottom:1px solid var(--nci-line);display:flex;justify-content:space-between;align-items:center;gap:10px}
.nci .nci-panel-title{font-weight:800;font-size:.92rem;margin:0}
.nci .nci-panel-body{padding:8px 17px}
.nci .nci-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--nci-line)}
.nci .nci-row:last-child{border-bottom:0}
.nci .nci-row strong{font-size:.8rem}
.nci .nci-row small{display:block;color:var(--nci-muted);font-size:.7rem;margin-top:3px}
.nci .nci-badge{display:inline-flex;padding:4px 8px;border-radius:99px;font-size:.67rem;font-weight:800;background:var(--nci-bg);color:var(--nci-muted);white-space:nowrap}
.nci .nci-badge.good{background:rgba(18,163,108,.11);color:var(--nci-green)}
.nci .nci-badge.warn{background:rgba(217,119,6,.12);color:var(--nci-orange)}
.nci .nci-badge.bad{background:rgba(220,76,76,.1);color:var(--nci-red)}
.nci .nci-shortcuts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:15px}
.nci .nci-shortcut{display:flex;gap:10px;align-items:center;padding:12px;border:1px solid var(--nci-line);border-radius:12px;text-decoration:none;color:var(--nci-text);background:var(--nci-card);transition:all .18s;min-width:0}
.nci .nci-shortcut:hover{border-color:var(--nci-blue);background:var(--nci-bg);color:var(--nci-blue);transform:translateY(-1px)}
.nci .nci-shortcut i{font-size:1.05rem;color:var(--nci-blue)}
.nci .nci-shortcut strong{display:block;font-size:.76rem}
.nci .nci-shortcut small{display:block;color:var(--nci-muted);font-size:.66rem}
.nci .nci-empty{padding:20px;text-align:center;color:var(--nci-muted);font-size:.78rem}
@media(max-width:1100px){.nci .nci-device-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.nci .nci-shortcuts{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.nci .nci-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.nci .nci-lower-grid{grid-template-columns:1fr}}
@media(max-width:520px){.nci .nci-device-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.nci .nci-device{min-height:130px;padding:12px}.nci .nci-shortcuts{grid-template-columns:repeat(2,minmax(0,1fr))}.nci .nci-hero{align-items:flex-start;flex-direction:column;padding:16px}}
</style>
@endpush

<div class="container-fluid px-1 nci">
    <section class="nci-hero">
        <div>
            <div class="nci-eyebrow">X-Link Network Operations</div>
            <h2><i class="bi bi-diagram-3 text-primary me-2"></i>Network Command Center</h2>
            <div class="nci-subtitle">Unified inventory, device health, subscriber access and network operations.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('network-map') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-map me-1"></i>Live Network Map</a>
            <a href="{{ route('network-events') }}" class="btn btn-primary btn-sm"><i class="bi bi-bell me-1"></i>Events & Alerts</a>
        </div>
    </section>

    <section class="nci-kpis">
        <article class="nci-card">
            <div class="nci-kpi-top"><span class="nci-label">24h Uptime</span><span class="nci-icon"><i class="bi bi-activity"></i></span></div>
            <div class="nci-value">{{ $uptime24 !== null ? number_format($uptime24, 2).'%' : '—' }}</div>
            <div class="nci-meta">From stored device health checks</div>
        </article>
        <article class="nci-card">
            <div class="nci-kpi-top"><span class="nci-label">7d Uptime</span><span class="nci-icon"><i class="bi bi-calendar-week"></i></span></div>
            <div class="nci-value">{{ $uptime7 !== null ? number_format($uptime7, 2).'%' : '—' }}</div>
            <div class="nci-meta">Rolling seven-day window</div>
        </article>
        <article class="nci-card">
            <div class="nci-kpi-top"><span class="nci-label">7d Incidents</span><span class="nci-icon"><i class="bi bi-exclamation-triangle"></i></span></div>
            <div class="nci-value {{ $incidentCount ? 'text-warning' : '' }}">{{ number_format($incidentCount) }}</div>
            <div class="nci-meta">Down or degraded health checks</div>
        </article>
        <article class="nci-card">
            <div class="nci-kpi-top"><span class="nci-label">24h Avg Latency</span><span class="nci-icon"><i class="bi bi-stopwatch"></i></span></div>
            <div class="nci-value">{{ $avgLatency !== null ? number_format($avgLatency, 1).' ms' : '—' }}</div>
            <div class="nci-meta">Available timestamped health samples</div>
        </article>
    </section>

    <section class="nci-device-grid">
        <a href="{{ route('network-inventory.mikrotik') }}" class="nci-device">
            <div class="nci-device-head"><span class="nci-device-icon"><i class="bi bi-router"></i></span><span class="nci-badge good">{{ $routerOnline }} enabled</span></div>
            <div><div class="nci-device-count">{{ $routerTotal }}</div><div class="nci-device-name">MikroTik Routers</div></div>
            <div class="nci-device-foot"><span>{{ $offlineCount }} not enabled</span><i class="bi bi-arrow-up-right"></i></div>
        </a>
        <a href="{{ route('network-inventory.olt') }}" class="nci-device">
            <div class="nci-device-head"><span class="nci-device-icon"><i class="bi bi-hdd-network"></i></span><span class="nci-badge">{{ $oltOnline }} online</span></div>
            <div><div class="nci-device-count">{{ $oltTotal }}</div><div class="nci-device-name">OLT Devices</div></div>
            <div class="nci-device-foot"><span>Optical access layer</span><i class="bi bi-arrow-up-right"></i></div>
        </a>
        <a href="{{ route('network-inventory.onu-management') }}" class="nci-device">
            <div class="nci-device-head"><span class="nci-device-icon"><i class="bi bi-diagram-3"></i></span><span class="nci-badge">{{ number_format($onuOnline ?? 0) }} online</span></div>
            <div><div class="nci-device-count">{{ number_format($onuTotal ?? 0) }}</div><div class="nci-device-name">ONU Inventory</div></div>
            <div class="nci-device-foot"><span>{{ number_format($onuMapped ?? 0) }} mapped</span><i class="bi bi-arrow-up-right"></i></div>
        </a>
        <a href="{{ route('network-inventory.devices', ['type' => 'switch']) }}" class="nci-device">
            <div class="nci-device-head"><span class="nci-device-icon"><i class="bi bi-ethernet"></i></span><span class="nci-badge">{{ $switchOnline }} online</span></div>
            <div><div class="nci-device-count">{{ $switchTotal }}</div><div class="nci-device-name">Switches</div></div>
            <div class="nci-device-foot"><span>Bridge FDB inventory</span><i class="bi bi-arrow-up-right"></i></div>
        </a>
        <a href="{{ route('network-inventory.devices', ['type' => 'access-point']) }}" class="nci-device">
            <div class="nci-device-head"><span class="nci-device-icon"><i class="bi bi-wifi"></i></span><span class="nci-badge">{{ $apOnline }} online</span></div>
            <div><div class="nci-device-count">{{ $apTotal }}</div><div class="nci-device-name">Access Points</div></div>
            <div class="nci-device-foot"><span>Wireless inventory</span><i class="bi bi-arrow-up-right"></i></div>
        </a>
    </section>

    <section class="nci-lower-grid">
        <article class="nci-panel">
            <div class="nci-panel-head"><h3 class="nci-panel-title"><i class="bi bi-exclamation-diamond text-warning me-2"></i>Needs Attention</h3><span class="nci-badge {{ $attention->isNotEmpty() ? 'warn' : 'good' }}">{{ $attention->count() }} devices</span></div>
            <div class="nci-panel-body">
                @forelse($attention as $device)
                    <div class="nci-row">
                        <div>
                            <strong>{{ $device->display_name ?? $device->router_name }}</strong>
                            <small>{{ $device->device_type ?? 'MikroTik' }} · {{ $device->ip_address ?? 'No IP address' }} · {{ ucfirst($device->health_status ?? 'down') }}</small>
                        </div>
                        <span class="nci-badge bad">{{ $device->last_latency_ms !== null ? number_format($device->last_latency_ms).' ms' : 'Check status' }}</span>
                    </div>
                @empty
                    <div class="nci-empty"><i class="bi bi-check-circle text-success me-1"></i>No devices currently require attention from stored checks.</div>
                @endforelse
            </div>
        </article>

        <article class="nci-panel">
            <div class="nci-panel-head"><h3 class="nci-panel-title"><i class="bi bi-activity text-primary me-2"></i>OLT / Optical Telemetry</h3><span class="nci-badge {{ $latestOltSnapshot ? 'good' : '' }}">{{ $latestOltSnapshot ? 'Stored sample' : 'No sample' }}</span></div>
            <div class="nci-panel-body">
                <div class="nci-row"><div><strong>Latest OLT sample</strong><small>{{ $latestOltSnapshot?->sampled_at?->format('d M Y, H:i:s') ?: 'No stored live-metric snapshot' }}</small></div><span class="nci-badge">{{ $latestOltSnapshot?->poll_status ? ucfirst($latestOltSnapshot->poll_status) : '—' }}</span></div>
                <div class="nci-row"><div><strong>ONU online</strong><small>From latest stored network inventory totals</small></div><strong>{{ number_format($onuOnline ?? 0) }} / {{ number_format($onuTotal ?? 0) }}</strong></div>
                <div class="nci-row"><div><strong>Fresh optical readings</strong><small>RX sample timestamp within 30 minutes</small></div><span class="nci-badge {{ ($freshOpm ?? 0) > 0 ? 'good' : 'warn' }}">{{ number_format($freshOpm ?? 0) }}</span></div>
                <div class="nci-row"><div><strong>Mapped ONUs</strong><small>Saved customer/ONU relationships</small></div><strong>{{ number_format($onuMapped ?? 0) }}</strong></div>
            </div>
        </article>
    </section>

    <article class="nci-panel mb-3">
        <div class="nci-panel-head"><h3 class="nci-panel-title"><i class="bi bi-lightning-charge text-primary me-2"></i>Network Operations</h3><span class="nci-subtitle">Quick access to existing X-Link tools</span></div>
        <div class="nci-shortcuts">
            <a class="nci-shortcut" href="{{ route('network-inventory.mikrotik') }}"><i class="bi bi-speedometer2"></i><span><strong>Router Dashboards</strong><small>CPU, memory, PPPoE and traffic</small></span></a>
            <a class="nci-shortcut" href="{{ route('traffic-monitor') }}"><i class="bi bi-activity"></i><span><strong>Traffic Monitor</strong><small>Live interface throughput</small></span></a>
            <a class="nci-shortcut" href="{{ route('mikrotik-bridge-hosts') }}"><i class="bi bi-diagram-2"></i><span><strong>Bridge Hosts</strong><small>MAC and port visibility</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-inventory.devices', ['type' => 'switch']) }}"><i class="bi bi-ethernet"></i><span><strong>Switch Inventory</strong><small>Switches and FDB tools</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-inventory.devices', ['type' => 'access-point']) }}"><i class="bi bi-wifi"></i><span><strong>Wireless Fleet</strong><small>Access-point inventory</small></span></a>
            <a class="nci-shortcut" href="{{ route('fiber-mapping') }}"><i class="bi bi-bezier2"></i><span><strong>Fiber Mapping</strong><small>Fiber core assignments</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-topology.live') }}"><i class="bi bi-diagram-3"></i><span><strong>Network Topology</strong><small>Live topology workspace</small></span></a>
            <a class="nci-shortcut" href="{{ route('optical-audit') }}"><i class="bi bi-bullseye"></i><span><strong>Optical Audit</strong><small>ONU signal health</small></span></a>
            <a class="nci-shortcut" href="{{ route('device-watcher') }}"><i class="bi bi-eye"></i><span><strong>Device Watcher</strong><small>Reachability monitoring</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-inventory.health-history') }}"><i class="bi bi-clock-history"></i><span><strong>Health History</strong><small>Uptime and incidents</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-events') }}"><i class="bi bi-bell"></i><span><strong>Events & Alerts</strong><small>Review and acknowledge events</small></span></a>
            <a class="nci-shortcut" href="{{ route('network-map') }}"><i class="bi bi-map"></i><span><strong>Network Map</strong><small>Device locations and links</small></span></a>
        </div>
    </article>
    <div class="d-flex justify-content-between flex-wrap gap-2 nci-subtitle px-1">
        <span><i class="bi bi-shield-check me-1"></i>Counts and health values are based on stored X-Link inventory and timestamped checks.</span>
        <span>Health window: 24 hours / 7 days</span>
    </div>
</div>
</x-app-layout>