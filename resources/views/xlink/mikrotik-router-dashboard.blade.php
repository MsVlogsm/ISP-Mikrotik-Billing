<x-app-layout>
@push('styles')
<style>
.xrd{--xrd-bg:#f4f7fb;--xrd-card:#fff;--xrd-line:#e4eaf1;--xrd-text:#172334;--xrd-muted:#718096;--xrd-blue:#1d9bf0;--xrd-blue-soft:#e8f4ff;--xrd-green:#12a36c;--xrd-green-soft:#e8f8f0;--xrd-orange:#d97706;--xrd-orange-soft:#fff5e7;--xrd-red:#dc4c4c;--xrd-red-soft:#fff0f0;color:var(--xrd-text);font-size:.92rem}
[data-bs-theme=dark] .xrd{--xrd-bg:#101419;--xrd-card:#181e25;--xrd-line:#2d3742;--xrd-text:#e7edf4;--xrd-muted:#9aa8b7;--xrd-blue-soft:#142b3c;--xrd-green-soft:#143127;--xrd-orange-soft:#352818;--xrd-red-soft:#351d20}
.xrd .xrd-hero{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:20px;padding:22px 24px;border:1px solid var(--xrd-line);border-radius:18px;background:var(--xrd-card);box-shadow:0 8px 24px rgba(15,23,42,.045)}
.xrd .xrd-eyebrow{color:var(--xrd-muted);font-size:.75rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase}
.xrd .xrd-title{margin:5px 0 4px;font-size:clamp(1.35rem,2vw,1.9rem);font-weight:800;letter-spacing:-.035em}
.xrd .xrd-subtitle{color:var(--xrd-muted);font-size:.86rem}
.xrd .xrd-breadcrumb{display:flex;gap:7px;align-items:center;color:var(--xrd-muted);font-size:.78rem}
.xrd .xrd-breadcrumb a{color:var(--xrd-blue);text-decoration:none}
.xrd .xrd-status{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;font-size:.78rem;font-weight:800;white-space:nowrap}
.xrd .xrd-status:before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:0 0 0 4px currentColor;opacity:.18}
.xrd .xrd-status.online{color:var(--xrd-green);background:var(--xrd-green-soft)}
.xrd .xrd-status.offline{color:var(--xrd-red);background:var(--xrd-red-soft)}
.xrd .xrd-status.disabled{color:var(--xrd-muted);background:var(--xrd-bg)}
.xrd .xrd-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.xrd .xrd-btn{display:inline-flex;align-items:center;gap:7px;padding:8px 12px;border:1px solid var(--xrd-line);border-radius:10px;background:var(--xrd-card);color:var(--xrd-text);text-decoration:none;font-size:.8rem;font-weight:700;transition:background .18s,border-color .18s,transform .18s}
.xrd .xrd-btn:hover{border-color:var(--xrd-blue);background:var(--xrd-blue-soft);color:var(--xrd-blue);transform:translateY(-1px)}
.xrd .xrd-btn.primary{border-color:var(--xrd-blue);background:var(--xrd-blue);color:#fff}
.xrd .xrd-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:16px}
.xrd .xrd-card,.xrd .xrd-panel{min-width:0;border:1px solid var(--xrd-line);border-radius:16px;background:var(--xrd-card);box-shadow:0 6px 20px rgba(15,23,42,.035)}
.xrd .xrd-card{padding:17px 18px}
.xrd .xrd-card-top{display:flex;align-items:center;justify-content:space-between;gap:12px}
.xrd .xrd-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:12px;background:var(--xrd-blue-soft);color:var(--xrd-blue);font-size:1.05rem}
.xrd .xrd-label{color:var(--xrd-muted);font-size:.76rem;font-weight:700}
.xrd .xrd-value{margin-top:10px;font-size:1.75rem;font-weight:800;letter-spacing:-.04em;line-height:1.05}
.xrd .xrd-meta{margin-top:7px;color:var(--xrd-muted);font-size:.74rem}
.xrd .xrd-progress{height:6px;margin-top:13px;overflow:hidden;border-radius:20px;background:var(--xrd-bg)}
.xrd .xrd-progress span{display:block;height:100%;border-radius:20px;background:var(--xrd-blue)}
.xrd .xrd-main-grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(280px,.85fr);gap:16px;margin-bottom:16px}
.xrd .xrd-panel{overflow:hidden}
.xrd .xrd-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:17px 19px;border-bottom:1px solid var(--xrd-line)}
.xrd .xrd-panel-title{margin:0;font-size:.98rem;font-weight:800}
.xrd .xrd-panel-desc{margin-top:3px;color:var(--xrd-muted);font-size:.75rem}
.xrd .xrd-panel-body{padding:18px}
.xrd .xrd-traffic-stats{display:flex;gap:22px;flex-wrap:wrap;margin:2px 0 12px}
.xrd .xrd-traffic-stat{display:flex;flex-direction:column;gap:3px}
.xrd .xrd-traffic-stat small{color:var(--xrd-muted);font-size:.72rem}
.xrd .xrd-traffic-stat strong{font-size:1.2rem;font-weight:800}
.xrd .xrd-traffic-stat.down strong{color:var(--xrd-green)}
.xrd .xrd-traffic-stat.up strong{color:var(--xrd-blue)}
.xrd .xrd-chart{min-height:245px}
.xrd .xrd-chart-empty{display:grid;place-items:center;min-height:220px;color:var(--xrd-muted);text-align:center;font-size:.82rem}
.xrd .xrd-list{display:flex;flex-direction:column;gap:0}
.xrd .xrd-list-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:11px 0;border-bottom:1px solid var(--xrd-line)}
.xrd .xrd-list-row:last-child{border-bottom:0}
.xrd .xrd-list-label{color:var(--xrd-muted);font-size:.77rem}
.xrd .xrd-list-value{max-width:65%;text-align:right;font-size:.8rem;font-weight:700;overflow-wrap:anywhere}
.xrd .xrd-section-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:16px}
.xrd .xrd-table-wrap{overflow:auto}
.xrd .xrd-table{width:100%;margin:0;border-collapse:separate;border-spacing:0;min-width:560px}
.xrd .xrd-table th{padding:11px 13px;background:var(--xrd-bg);color:var(--xrd-muted);font-size:.7rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
.xrd .xrd-table td{padding:11px 13px;border-top:1px solid var(--xrd-line);font-size:.79rem;vertical-align:middle}
.xrd .xrd-table tbody tr:hover{background:var(--xrd-bg)}
.xrd .xrd-pill{display:inline-flex;align-items:center;padding:4px 8px;border-radius:999px;background:var(--xrd-bg);color:var(--xrd-muted);font-size:.68rem;font-weight:800}
.xrd .xrd-pill.ok{background:var(--xrd-green-soft);color:var(--xrd-green)}
.xrd .xrd-pill.warn{background:var(--xrd-orange-soft);color:var(--xrd-orange)}
.xrd .xrd-pill.bad{background:var(--xrd-red-soft);color:var(--xrd-red)}
.xrd .xrd-empty{padding:24px;color:var(--xrd-muted);text-align:center;font-size:.8rem}
.xrd .xrd-shortcuts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.xrd .xrd-shortcut{display:flex;align-items:center;gap:10px;min-width:0;padding:12px;border:1px solid var(--xrd-line);border-radius:12px;background:var(--xrd-card);color:var(--xrd-text);text-decoration:none;transition:all .18s}
.xrd .xrd-shortcut:hover{border-color:var(--xrd-blue);background:var(--xrd-blue-soft);color:var(--xrd-blue);transform:translateY(-1px)}
.xrd .xrd-shortcut i{font-size:1.05rem;color:var(--xrd-blue)}
.xrd .xrd-shortcut strong{display:block;font-size:.78rem}
.xrd .xrd-shortcut small{display:block;color:var(--xrd-muted);font-size:.68rem}
.xrd .xrd-alert{display:flex;gap:10px;padding:11px 12px;margin-bottom:8px;border-radius:11px;background:var(--xrd-bg)}
.xrd .xrd-alert:last-child{margin-bottom:0}
.xrd .xrd-alert i{padding-top:2px;color:var(--xrd-orange)}
.xrd .xrd-alert.danger i{color:var(--xrd-red)}
.xrd .xrd-alert strong{display:block;font-size:.78rem}
.xrd .xrd-alert small{display:block;margin-top:3px;color:var(--xrd-muted);font-size:.72rem}
.xrd .xrd-footer{display:flex;justify-content:space-between;gap:10px;padding:12px 3px;color:var(--xrd-muted);font-size:.7rem}
@media(max-width:1100px){.xrd .xrd-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.xrd .xrd-shortcuts{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:800px){.xrd .xrd-main-grid{grid-template-columns:1fr}.xrd .xrd-section-grid{grid-template-columns:1fr}.xrd .xrd-shortcuts{grid-template-columns:repeat(2,minmax(0,1fr))}.xrd .xrd-hero{flex-direction:column}}
@media(max-width:480px){.xrd .xrd-grid{gap:8px}.xrd .xrd-card{padding:13px}.xrd .xrd-value{font-size:1.4rem}.xrd .xrd-shortcuts{grid-template-columns:1fr 1fr}.xrd .xrd-panel-head,.xrd .xrd-panel-body{padding:13px}}
</style>
@endpush

<div class="container-fluid px-1 xrd"
     data-router-dashboard
     data-telemetry-url="{{ route('network-inventory.mikrotik.telemetry', $router) }}"
     data-initial-rx="{{ $initialTraffic['rx_bps'] ?? '' }}"
     data-initial-tx="{{ $initialTraffic['tx_bps'] ?? '' }}">
    <div class="xrd-hero">
        <div>
            <div class="xrd-breadcrumb">
                <a href="{{ route('network-inventory') }}">Network</a>
                <span>/</span>
                <a href="{{ route('network-inventory.mikrotik') }}">MikroTik Routers</a>
                <span>/</span>
                <span>Dashboard</span>
            </div>
            <div class="xrd-eyebrow mt-2">Router Command Center</div>
            <h2 class="xrd-title">{{ $router->router_name }}</h2>
            <div class="xrd-subtitle">
                <i class="bi bi-geo-alt me-1"></i>{{ $router->location ?: 'Location not recorded' }}
                <span class="mx-2">·</span>
                <i class="bi bi-hdd-network me-1"></i>{{ $router->ip_address }}
                <span class="mx-2">·</span>
                API {{ $router->api_port ?: '—' }}{{ $router->api_ssl ? ' · SSL' : '' }}
            </div>
            <div class="xrd-actions">
                <a class="xrd-btn" href="{{ route('network-inventory.mikrotik') }}"><i class="bi bi-arrow-left"></i> Router Fleet</a>
                <a class="xrd-btn" href="{{ route('mikrotik-server') }}"><i class="bi bi-sliders"></i> Full MikroTik Console</a>
                <a class="xrd-btn" href="{{ route('mikrotik-log-viewer') }}"><i class="bi bi-journal-text"></i> Router Logs</a>
            </div>
        </div>
        <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
            <span class="xrd-status {{ $status === 'online' ? 'online' : ($status === 'disabled' ? 'disabled' : 'offline') }}">
                {{ $status === 'online' ? 'Connected' : ($status === 'disabled' ? 'Monitoring Disabled' : 'Unavailable') }}
            </span>
            <span class="xrd-subtitle">Last read: {{ $checkedAt->format('d M Y, H:i:s') }}</span>
        </div>
    </div>

    @if($status !== 'online')
        <div class="xrd-panel mb-3">
            <div class="xrd-panel-body d-flex align-items-start gap-3">
                <i class="bi bi-exclamation-triangle text-warning fs-3"></i>
                <div>
                    <strong>{{ $status === 'disabled' ? 'Router monitoring is disabled' : 'Router telemetry unavailable' }}</strong>
                    <div class="xrd-subtitle mt-1">{{ $status === 'disabled' ? 'Enable this router from Router Fleet to permit read-only monitoring.' : 'The read-only API/SSH check did not return a system resource response. Existing inventory is still available below.' }}</div>
                </div>
            </div>
        </div>
    @endif

    <section class="xrd-grid">
        <article class="xrd-card">
            <div class="xrd-card-top"><span class="xrd-label">CPU Utilization</span><span class="xrd-icon"><i class="bi bi-cpu"></i></span></div>
            <div class="xrd-value">{{ $cpuLoad !== null ? number_format($cpuLoad, 1).'%' : '—' }}</div>
            <div class="xrd-meta">{{ $resource['cpu-count'] ?? '—' }} CPU core(s) · {{ $resource['cpu-frequency'] ?? '—' }}</div>
            @if($cpuLoad !== null)<div class="xrd-progress"><span style="width:{{ $cpuLoad }}%"></span></div>@endif
        </article>
        <article class="xrd-card">
            <div class="xrd-card-top"><span class="xrd-label">Memory Usage</span><span class="xrd-icon"><i class="bi bi-memory"></i></span></div>
            <div class="xrd-value">{{ $memoryPercent !== null ? number_format($memoryPercent, 1).'%' : '—' }}</div>
            <div class="xrd-meta">{{ $memoryTotal ? number_format($memoryTotal / 1048576, 1).' MB total' : 'No memory sample' }}</div>
            @if($memoryPercent !== null)<div class="xrd-progress"><span style="width:{{ $memoryPercent }}%"></span></div>@endif
        </article>
        <article class="xrd-card">
            <div class="xrd-card-top"><span class="xrd-label">Storage Usage</span><span class="xrd-icon"><i class="bi bi-device-hdd"></i></span></div>
            <div class="xrd-value">{{ $storagePercent !== null ? number_format($storagePercent, 1).'%' : '—' }}</div>
            <div class="xrd-meta">{{ $storageTotal ? number_format($storageTotal / 1073741824, 2).' GB total' : 'No storage sample' }}</div>
            @if($storagePercent !== null)<div class="xrd-progress"><span style="width:{{ $storagePercent }}%"></span></div>@endif
        </article>
        <article class="xrd-card">
            <div class="xrd-card-top"><span class="xrd-label">Active PPPoE</span><span class="xrd-icon"><i class="bi bi-people"></i></span></div>
            <div class="xrd-value">{{ $status === 'online' ? number_format(count($sessions)) : '—' }}</div>
            <div class="xrd-meta">Live active sessions returned by RouterOS</div>
        </article>
    </section>

    <section class="xrd-main-grid">
        <article class="xrd-panel">
            <div class="xrd-panel-head">
                <div>
                    <h3 class="xrd-panel-title">Real-Time Traffic</h3>
                    <div class="xrd-panel-desc">Read-only interface throughput · refreshes every 15 seconds</div>
                </div>
                <span class="xrd-pill {{ $status === 'online' ? 'ok' : 'warn' }}" id="xrd-live-state">{{ $status === 'online' ? 'Live polling ready' : 'Waiting for connection' }}</span>
            </div>
            <div class="xrd-panel-body">
                <div class="d-flex flex-wrap justify-content-between gap-3 align-items-end mb-3">
                    <div class="xrd-traffic-stats">
                        <div class="xrd-traffic-stat down"><small><i class="bi bi-arrow-down-circle me-1"></i>Download / RX</small><strong id="xrd-rx-label">{{ $initialTraffic && $initialTraffic['rx_bps'] !== null ? number_format($initialTraffic['rx_bps'] / 1000000, 2).' Mbps' : '—' }}</strong></div>
                        <div class="xrd-traffic-stat up"><small><i class="bi bi-arrow-up-circle me-1"></i>Upload / TX</small><strong id="xrd-tx-label">{{ $initialTraffic && $initialTraffic['tx_bps'] !== null ? number_format($initialTraffic['tx_bps'] / 1000000, 2).' Mbps' : '—' }}</strong></div>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <select class="form-select form-select-sm" id="xrd-interface" style="max-width:190px" aria-label="Traffic interface">
                            @forelse($interfaces as $interface)
                                @if(!empty($interface['name']) && preg_match('/^[A-Za-z0-9_.:@<>\/-]{1,80}$/', (string) $interface['name']))
                                    <option value="{{ $interface['name'] }}" @selected($selectedInterface === $interface['name'])>{{ $interface['name'] }}</option>
                                @endif
                            @empty
                                <option value="">No interfaces available</option>
                            @endforelse
                        </select>
                        <button type="button" class="xrd-btn" id="xrd-refresh"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
                    </div>
                </div>
                <div id="xrd-traffic-chart" class="xrd-chart"></div>
                <div class="xrd-subtitle" id="xrd-traffic-time">First live sample is shown when the router responds.</div>
            </div>
        </article>

        <aside class="xrd-panel">
            <div class="xrd-panel-head">
                <div><h3 class="xrd-panel-title">Device Overview</h3><div class="xrd-panel-desc">Router identity and operating system</div></div>
                <i class="bi bi-router fs-4 text-primary"></i>
            </div>
            <div class="xrd-panel-body xrd-list">
                <div class="xrd-list-row"><span class="xrd-list-label">Identity</span><span class="xrd-list-value">{{ $identity['name'] ?? 'Unavailable' }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">Router Model</span><span class="xrd-list-value">{{ $resource['board-name'] ?? 'Not reported' }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">RouterOS Version</span><span class="xrd-list-value">{{ $resource['version'] ?? 'Not reported' }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">Architecture</span><span class="xrd-list-value">{{ $resource['architecture-name'] ?? '—' }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">Uptime</span><span class="xrd-list-value">{{ $resource['uptime'] ?? '—' }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">Interfaces</span><span class="xrd-list-value">{{ number_format(count($interfaces)) }} total · {{ number_format($interfaceUpCount) }} running</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">VLANs / Bridges</span><span class="xrd-list-value">{{ count($vlans) }} / {{ count($bridges) }}</span></div>
                <div class="xrd-list-row"><span class="xrd-list-label">Wireless Clients</span><span class="xrd-list-value">{{ count($wirelessClients) }}</span></div>
            </div>
        </aside>
    </section>

    <section class="xrd-section-grid mt-3">
        <article class="xrd-panel">
            <div class="xrd-panel-head">
                <div><h3 class="xrd-panel-title">Interface Status</h3><div class="xrd-panel-desc">RouterOS interface inventory and byte counters</div></div>
                <span class="xrd-pill">{{ count($interfaces) }} interfaces</span>
            </div>
            <div class="xrd-table-wrap">
                <table class="xrd-table">
                    <thead><tr><th>Interface</th><th>Type</th><th>State</th><th>RX Bytes</th><th>TX Bytes</th></tr></thead>
                    <tbody>
                    @forelse($interfaces as $interface)
                        <tr>
                            <td><strong>{{ $interface['name'] ?? '—' }}</strong><div class="xrd-subtitle">{{ $interface['mac-address'] ?? '' }}</div></td>
                            <td>{{ $interface['type'] ?? '—' }}</td>
                            <td><span class="xrd-pill {{ !empty($interface['running']) && strtolower((string)$interface['running']) === 'true' ? 'ok' : 'warn' }}">{{ !empty($interface['running']) && strtolower((string)$interface['running']) === 'true' ? 'Running' : 'Down' }}</span></td>
                            <td>{{ isset($interface['rx-byte']) && is_numeric($interface['rx-byte']) ? number_format((float)$interface['rx-byte']) : '—' }}</td>
                            <td>{{ isset($interface['tx-byte']) && is_numeric($interface['tx-byte']) ? number_format((float)$interface['tx-byte']) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="xrd-empty">No interface inventory was returned by the router.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        <article class="xrd-panel">
            <div class="xrd-panel-head">
                <div><h3 class="xrd-panel-title">Active PPPoE Sessions</h3><div class="xrd-panel-desc">Current active PPP sessions returned by RouterOS</div></div>
                <span class="xrd-pill ok">{{ count($sessions) }} active</span>
            </div>
            <div class="xrd-table-wrap">
                <table class="xrd-table">
                    <thead><tr><th>Username</th><th>IP Address</th><th>Service</th><th>Uptime</th></tr></thead>
                    <tbody>
                    @forelse($sessions as $session)
                        <tr>
                            <td><strong>{{ $session['name'] ?? '—' }}</strong><div class="xrd-subtitle">{{ $session['caller-id'] ?? '' }}</div></td>
                            <td>{{ $session['address'] ?? '—' }}</td>
                            <td>{{ $session['service'] ?? '—' }}</td>
                            <td>{{ $session['uptime'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="xrd-empty">{{ $status === 'online' ? 'No active PPP sessions were returned.' : 'Session information is unavailable while the router is unreachable.' }}</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </article>
    </section>

    <section class="xrd-section-grid">
        <article class="xrd-panel">
            <div class="xrd-panel-head"><div><h3 class="xrd-panel-title">System Alerts</h3><div class="xrd-panel-desc">Threshold observations from the latest read-only sample</div></div><span class="xrd-pill {{ count($alerts) ? 'warn' : 'ok' }}">{{ count($alerts) }} alerts</span></div>
            <div class="xrd-panel-body">
                @forelse($alerts as $alert)
                    <div class="xrd-alert {{ $alert['level'] === 'danger' ? 'danger' : '' }}"><i class="bi {{ $alert['level'] === 'danger' ? 'bi-exclamation-octagon' : 'bi-exclamation-triangle' }}"></i><div><strong>{{ $alert['title'] }}</strong><small>{{ $alert['detail'] }}</small></div></div>
                @empty
                    <div class="xrd-alert"><i class="bi bi-check-circle text-success"></i><div><strong>No threshold alerts</strong><small>No alert condition was found in the latest router resource and interface sample.</small></div></div>
                @endforelse
            </div>
        </article>
        <article class="xrd-panel">
            <div class="xrd-panel-head"><div><h3 class="xrd-panel-title">Network Services</h3><div class="xrd-panel-desc">Open the existing read/configure modules</div></div></div>
            <div class="xrd-panel-body">
                <div class="xrd-shortcuts">
                    <a class="xrd-shortcut" href="{{ route('mikrotik-interface-setup') }}"><i class="bi bi-ethernet"></i><span><strong>Interfaces</strong><small>Ports and status</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-ip-setup') }}"><i class="bi bi-diagram-3"></i><span><strong>IP & DHCP</strong><small>Addresses and pools</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-firewall-setup') }}"><i class="bi bi-shield-lock"></i><span><strong>Firewall</strong><small>Filter and NAT</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-radius-setup') }}"><i class="bi bi-person-vcard"></i><span><strong>RADIUS</strong><small>Authentication</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-queue-setup') }}"><i class="bi bi-speedometer2"></i><span><strong>Queues</strong><small>Traffic shaping</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-vpn-setup') }}"><i class="bi bi-shield-check"></i><span><strong>VPN</strong><small>Tunnels and peers</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-bridge-hosts') }}"><i class="bi bi-diagram-2"></i><span><strong>Bridge Hosts</strong><small>MAC learning</small></span></a>
                    <a class="xrd-shortcut" href="{{ route('mikrotik-backup-setup') }}"><i class="bi bi-cloud-arrow-down"></i><span><strong>Backups</strong><small>Router configuration</small></span></a>
                </div>
            </div>
        </article>
    </section>

    @if(count($wirelessClients))
        <section class="xrd-panel mb-3">
            <div class="xrd-panel-head"><div><h3 class="xrd-panel-title">Wireless Registration Table</h3><div class="xrd-panel-desc">Only clients returned by the router's supported wireless menu are shown</div></div><span class="xrd-pill">{{ count($wirelessClients) }} clients</span></div>
            <div class="xrd-table-wrap">
                <table class="xrd-table">
                    <thead><tr><th>Client MAC</th><th>Interface</th><th>Signal</th><th>TX / RX Rate</th><th>Uptime</th></tr></thead>
                    <tbody>
                    @foreach($wirelessClients as $client)
                        <tr><td>{{ $client['mac-address'] ?? '—' }}</td><td>{{ $client['interface'] ?? '—' }}</td><td>{{ $client['signal-strength-display'] ?? 'Unavailable' }}</td><td>{{ $client['tx-rate'] ?? '—' }} / {{ $client['rx-rate'] ?? '—' }}</td><td>{{ $client['uptime'] ?? '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <div class="xrd-footer">
        <span><i class="bi bi-shield-check me-1"></i>Dashboard telemetry is read-only. No RouterOS configuration changes are issued here.</span>
        <span>Latest page sample: {{ $checkedAt->format('H:i:s') }}</span>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const root = document.querySelector('[data-router-dashboard]');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';

    const select = root.querySelector('#xrd-interface');
    const state = root.querySelector('#xrd-live-state');
    const rxLabel = root.querySelector('#xrd-rx-label');
    const txLabel = root.querySelector('#xrd-tx-label');
    const timeLabel = root.querySelector('#xrd-traffic-time');
    const refreshButton = root.querySelector('#xrd-refresh');
    const chartTarget = root.querySelector('#xrd-traffic-chart');
    const initialRx = Number(root.dataset.initialRx);
    const initialTx = Number(root.dataset.initialTx);
    const hasInitial = root.dataset.initialRx !== '' && root.dataset.initialTx !== '';
    let chart = null;
    let busy = false;
    let timer = null;
    const rxSeries = hasInitial ? [[Date.now(), initialRx / 1000000]] : [];
    const txSeries = hasInitial ? [[Date.now(), initialTx / 1000000]] : [];

    const formatRate = (bps) => {
        if (bps === null || bps === undefined || !Number.isFinite(Number(bps))) return '—';
        const value = Number(bps);
        if (value >= 1000000) return (value / 1000000).toFixed(2) + ' Mbps';
        if (value >= 1000) return (value / 1000).toFixed(1) + ' Kbps';
        return value.toFixed(0) + ' bps';
    };

    const isDark = () => document.documentElement.getAttribute('data-bs-theme') === 'dark';
    if (window.ApexCharts && chartTarget) {
        chart = new window.ApexCharts(chartTarget, {
            chart: { type: 'area', height: 250, toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: true, dynamicAnimation: { speed: 450 } }, foreColor: isDark() ? '#9aa8b7' : '#718096' },
            series: [{ name: 'Download', data: rxSeries }, { name: 'Upload', data: txSeries }],
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            fill: { type: 'gradient', gradient: { opacityFrom: 0.32, opacityTo: 0.03, stops: [0, 100] } },
            markers: { size: 0, hover: { size: 4 } },
            xaxis: { type: 'datetime', labels: { datetimeUTC: false, format: 'HH:mm:ss' }, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: { min: 0, labels: { formatter: value => value >= 1 ? value.toFixed(1) + ' Mbps' : (value * 1000).toFixed(0) + ' Kbps' } },
            tooltip: { x: { format: 'HH:mm:ss' }, y: { formatter: value => formatRate(value * 1000000) } },
            legend: { position: 'top', horizontalAlign: 'left' },
            theme: { mode: isDark() ? 'dark' : 'light' },
            noData: { text: 'Waiting for the first verified traffic sample' }
        });
        chart.render();
    } else if (chartTarget) {
        chartTarget.innerHTML = '<div class="xrd-chart-empty">Live traffic samples will appear here when available.</div>';
    }

    const poll = async () => {
        if (busy || !select || !select.value) return;
        busy = true;
        state.textContent = 'Checking router…';
        state.className = 'xrd-pill warn';
        try {
            const url = new URL(root.dataset.telemetryUrl, window.location.origin);
            url.searchParams.set('interface', select.value);
            const response = await fetch(url.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            const payload = await response.json();
            if (!response.ok || payload.status !== 'online') {
                throw new Error(payload.message || 'Telemetry unavailable');
            }
            state.textContent = 'Live · 15s refresh';
            state.className = 'xrd-pill ok';
            const traffic = payload.traffic || {};
            rxLabel.textContent = formatRate(traffic.rx_bps);
            txLabel.textContent = formatRate(traffic.tx_bps);
            timeLabel.textContent = 'Last successful read: ' + new Date(payload.checked_at).toLocaleTimeString();
            if (chart && traffic.rx_bps !== null && traffic.tx_bps !== null) {
                const now = Date.now();
                rxSeries.push([now, Number(traffic.rx_bps) / 1000000]);
                txSeries.push([now, Number(traffic.tx_bps) / 1000000]);
                if (rxSeries.length > 60) rxSeries.shift();
                if (txSeries.length > 60) txSeries.shift();
                chart.updateSeries([{ name: 'Download', data: rxSeries }, { name: 'Upload', data: txSeries }], false);
            }
        } catch (error) {
            state.textContent = 'Telemetry unavailable';
            state.className = 'xrd-pill warn';
            timeLabel.textContent = error.message || 'The latest read-only poll did not complete.';
        } finally {
            busy = false;
        }
    };

    if (select && select.value) {
        poll();
        timer = window.setInterval(poll, 15000);
    }
    if (refreshButton) refreshButton.addEventListener('click', poll);
    if (select) select.addEventListener('change', poll);
    const themeObserver = new MutationObserver(() => {
        if (chart) chart.updateOptions({ theme: { mode: isDark() ? 'dark' : 'light' }, chart: { foreColor: isDark() ? '#9aa8b7' : '#718096' } });
    });
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
    window.addEventListener('pagehide', () => {
        if (timer) window.clearInterval(timer);
        themeObserver.disconnect();
        if (chart) chart.destroy();
    }, { once: true });
})();
</script>
@endpush
</x-app-layout>