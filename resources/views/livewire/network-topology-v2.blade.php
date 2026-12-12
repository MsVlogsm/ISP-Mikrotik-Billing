<div class="container-fluid xlink-topology-v2-page pb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="text-uppercase small text-muted fw-semibold">X-Link Network Centre</div>
            <h2 class="mb-1 fw-bold">{{ $mode === 'live' ? 'Network Topology v2' : 'Diagrams' }}</h2>
            <div class="text-muted">{{ $mode === 'live' ? 'Auto-discovered physical topology mapping' : 'Design, save and manage network diagrams' }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('device-manager') }}"><i class="bi bi-hdd-network me-1"></i>Backend Devices</a>
            <a class="btn btn-outline-secondary" href="{{ route('network-map') }}"><i class="bi bi-geo-alt me-1"></i>Network Map</a>
            <a class="btn btn-outline-secondary" href="{{ route('fiber-mapping') }}"><i class="bi bi-diagram-3 me-1"></i>Physical Mapping</a>
            <a class="btn btn-outline-secondary" href="{{ route('optical-audit') }}"><i class="bi bi-activity me-1"></i>Optical Audit</a>
            @if($mode === 'live')
                <a class="btn btn-primary" href="{{ route('network-topology.designer') }}"><i class="bi bi-pencil-square me-1"></i>Diagrams</a>
            @else
                <a class="btn btn-primary" href="{{ route('network-topology.live') }}"><i class="bi bi-broadcast me-1"></i>Live Network Topology v2</a>
            @endif
        </div>
    </div>

    @if($message)
        <div class="alert alert-info py-2 mb-3">{{ $message }}</div>
    @endif

    @if($mode === 'designer')
        <section class="xnt-panel mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-1">Saved Diagrams</h5>
                    <div class="small text-muted">Select a design card to open its canvas. Each diagram has its own saved nodes, connections and layout.</div>
                </div>
                <span class="badge text-bg-primary">Selected ID: {{ $currentMap->id }}</span>
            </div>

            <div class="row g-3 mb-3">
                @foreach($maps as $map)
                    <div class="col-sm-6 col-xl-3">
                        <button type="button" wire:click="$set('mapId', {{ $map->id }})"
                            class="xnt-diagram-card w-100 text-start {{ (int) $map->id === (int) $mapId ? 'is-selected' : '' }}">
                            <div class="xnt-diagram-thumb">
                                <span class="xnt-thumb-node node-a"></span>
                                <span class="xnt-thumb-node node-b"></span>
                                <span class="xnt-thumb-node node-c"></span>
                                <span class="xnt-thumb-node node-d"></span>
                                <span class="xnt-thumb-link link-a"></span>
                                <span class="xnt-thumb-link link-b"></span>
                                <span class="xnt-thumb-link link-c"></span>
                                <span class="xnt-thumb-grid"></span>
                                <span class="xnt-thumb-badge">Diagram #{{ $map->id }}</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center gap-2 mt-3">
                                <strong class="text-truncate">{{ $map->name }}</strong>
                                @if($map->is_default)<span class="badge text-bg-primary">Default</span>@elseif((int) $map->id === (int) $mapId)<span class="badge text-bg-success">Selected</span>@endif
                            </div>
                            <div class="d-flex gap-3 small text-muted mt-2">
                                <span><i class="bi bi-square me-1"></i>{{ $map->nodes_count }} nodes</span>
                                <span><i class="bi bi-bezier2 me-1"></i>{{ $map->links_count }} links</span>
                            </div>
                            <div class="small text-muted mt-2">{{ $map->description ?: 'Network diagram workspace' }}</div>
                        </button>
                    </div>
                @endforeach
            </div>

            <div class="xnt-divider"></div>
            <div class="row g-3 align-items-end">
                <div class="col-lg-4">
                    <label class="form-label fw-semibold">New diagram name</label>
                    <input wire:model="newMapName" class="form-control" maxlength="120" placeholder="e.g. Bottola Core Network">
                    @error('newMapName')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="col-lg-5">
                    <label class="form-label fw-semibold">Description</label>
                    <input wire:model="newMapDescription" class="form-control" maxlength="1000" placeholder="Optional diagram description">
                </div>
                <div class="col-lg-3 d-grid">
                    <button wire:click="createMap" wire:loading.attr="disabled" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New Diagram</button>
                </div>
            </div>
        </section>

        <section class="xnt-panel mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-uppercase text-muted fw-semibold">Selected diagram</div>
                    <h5 class="mb-1">{{ $currentMap->name }}</h5>
                    <div class="small text-muted">Diagram ID: {{ $currentMap->id }} · {{ $currentMap->nodes_count ?? $currentMap->nodes()->count() }} nodes · {{ $currentMap->links_count ?? $currentMap->links()->count() }} connections</div>
                </div>
                <div class="d-flex flex-wrap align-items-end gap-2">
                    <div>
                        <label class="form-label small fw-semibold mb-1">Rename diagram</label>
                        <input wire:model="renameMapName" class="form-control form-control-sm" maxlength="120" style="min-width:220px">
                    </div>
                    <button wire:click="renameMap" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil me-1"></i>Rename</button>
                    <button wire:click="cloneMap" class="btn btn-outline-secondary btn-sm"><i class="bi bi-copy me-1"></i>Clone</button>
                    <button wire:click="loadSample" class="btn btn-outline-success btn-sm"><i class="bi bi-diagram-3 me-1"></i>Load Sample</button>
                    <button wire:click="deleteMap" wire:confirm="Delete this diagram and all its saved nodes and links?" class="btn btn-outline-danger btn-sm" @disabled($currentMap->is_default)><i class="bi bi-trash me-1"></i>Delete</button>
                </div>
            </div>
            @error('renameMapName')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button wire:click="exportMap" class="btn btn-light btn-sm"><i class="bi bi-download me-1"></i>Export / Backup</button>
                <label class="btn btn-light btn-sm mb-0"><i class="bi bi-upload me-1"></i>Import Backup<input type="file" wire:model="topologyImportFile" accept=".json,application/json" hidden></label>
                <button wire:click="importMap" wire:loading.attr="disabled" class="btn btn-outline-primary btn-sm">Restore Selected Diagram</button>
                @if($topologyImportFile)<span class="small text-success align-self-center">{{ $topologyImportFile->getClientOriginalName() }}</span>@endif
                @error('topologyImportFile')<span class="small text-danger">{{ $message }}</span>@enderror
            </div>
        </section>
    @else
        <div class="row g-3 mb-4">
            @foreach([
                ['title'=>'Routers','value'=>$telemetrySummary['routers'],'icon'=>'router','sub'=>'MikroTik inventory'],
                ['title'=>'OLT Devices','value'=>$telemetrySummary['olts'],'icon'=>'hdd-network','sub'=>$telemetrySummary['fresh_olts'].' fresh telemetry'],
                ['title'=>'PON Ports','value'=>$telemetrySummary['pons'],'icon'=>'diagram-3','sub'=>'Discovered from OLT mapping'],
                ['title'=>'ONU Mappings','value'=>$telemetrySummary['onus'],'icon'=>'ethernet','sub'=>$telemetrySummary['customers'].' linked customers'],
                ['title'=>'Open Network Alerts','value'=>$telemetrySummary['open_alerts'],'icon'=>'bell','sub'=>'Open / acknowledged events'],
            ] as $stat)
                <div class="col-6 col-xl">
                    <div class="xnt-stat-card h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="small text-muted">{{ $stat['title'] }}</div><div class="display-6 fw-semibold mt-1">{{ $stat['value'] }}</div><div class="small text-muted">{{ $stat['sub'] }}</div></div>
                            <span class="xnt-stat-icon"><i class="bi bi-{{ $stat['icon'] }}"></i></span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="small text-muted">Selected diagram: <strong>{{ $currentMap->name }}</strong> · ID {{ $currentMap->id }}</div>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge text-bg-success">Online {{ $telemetrySummary['online'] }}</span>
                <span class="badge text-bg-danger">Offline {{ $telemetrySummary['offline'] }}</span>
                <span class="badge text-bg-secondary">Unknown {{ $telemetrySummary['unknown'] }}</span>
            </div>
        </div>
    @endif

    @if($mode === 'live')
        <section class="xnt-panel mb-3" id="xnt-health-rca-panel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-1">Health &amp; RCA</h5>
                    <div class="small text-muted">Active device alarms and downstream impact from the verified physical topology.</div>
                </div>
                <span class="badge {{ $networkAlerts->isEmpty() ? 'text-bg-success' : 'text-bg-warning' }}">{{ $networkAlerts->count() }} active events</span>
            </div>
            <div class="row g-2 mt-2">
                @forelse($networkAlerts->take(8) as $event)
                    <div class="col-md-6 col-xxl-3">
                        <div class="xnt-alert-card">
                            <div class="d-flex justify-content-between gap-2">
                                <strong class="text-truncate">{{ $event->title }}</strong>
                                <span class="badge {{ in_array(strtolower($event->severity), ['critical','high'], true) ? 'text-bg-danger' : 'text-bg-warning' }}">{{ strtoupper($event->severity) }}</span>
                            </div>
                            <div class="small text-muted mt-1">{{ $event->device?->name ?: 'Network event' }} · {{ ucfirst($event->status) }}</div>
                            <div class="small mt-2">{{ \Illuminate\Support\Str::limit($event->message, 100) }}</div>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><div class="small text-success py-2"><i class="bi bi-check-circle me-1"></i>No open network events.</div></div>
                @endforelse
            </div>
        </section>
        <section class="xnt-panel mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div><h5 class="mb-1">Live Telemetry</h5><div class="small text-muted">Most recent successful OLT SNMP IF-MIB samples. Stale samples are marked unavailable.</div></div>
                <a href="{{ route('device-manager') }}" class="btn btn-sm btn-outline-primary">Open Device Manager</a>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                @foreach(collect($nodes)->where('group','olt')->take(8) as $olt)
                    <div class="xnt-telemetry-chip">
                        <div class="fw-semibold">{{ $olt['label'] }}</div>
                        <div class="small text-muted">{{ $olt['device_model'] ?: 'OLT' }} · {{ $olt['ip_address'] ?: 'No IP' }}</div>
                        <div class="small mt-1">{{ $olt['port_telemetry_fresh'] ? 'Fresh · '.($olt['port_sampled_at'] ?: 'sample time available') : 'Stale / unavailable' }}</div>
                        <div class="small mt-1">RX {{ $olt['traffic_rx_bps'] !== null ? number_format((float)$olt['traffic_rx_bps'], 0).' bps' : '—' }} · TX {{ $olt['traffic_tx_bps'] !== null ? number_format((float)$olt['traffic_tx_bps'], 0).' bps' : '—' }}</div>
                    </div>
                @endforeach
            </div>
        </section>
        @if($fiberSummary)
            <section class="xnt-panel mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="mb-1">Verified Physical Fiber Plant</h5>
                        <div class="small text-muted">Only verified cables, PON assignments, splice records and splitter paths are drawn as physical routes.</div>
                    </div>
                    <a href="{{ route('fiber-mapping') }}" class="btn btn-sm btn-outline-primary">Open Physical Mapping</a>
                </div>
                <div class="row g-2">
                    @foreach([
                        ['Verified cables', 'verified_cables'], ['Pending cables', 'pending_cables'],
                        ['Verified OLT / PON', 'verified_olt_pons'], ['Verified splices', 'verified_splices'],
                        ['Verified splitters', 'verified_splitters'], ['Verified splitter ports', 'verified_splitter_ports'],
                        ['Verified customer mappings', 'verified_customer_mappings'], ['Verified customer locations', 'verified_customer_locations'],
                    ] as [$label, $key])
                        <div class="col-6 col-md-3 col-xl">
                            <div class="xnt-telemetry-chip">
                                <div class="small text-muted">{{ $label }}</div>
                                <div class="fs-4 fw-semibold">{{ $fiberSummary[$key] ?? 0 }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    @endif

    <section class="xnt-panel xnt-canvas-panel mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-1">{{ $mode === 'live' ? 'Auto-discovered physical topology mapping' : 'Diagram Design Canvas' }}</h5>
                <div class="small text-muted">{{ $mode === 'live' ? 'Internet → Global WAN → Router → OLT → PON → ONU / verified physical fiber paths' : 'Drag device cards, connect endpoints and save the diagram layout.' }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" id="xnt-auto-organize" class="btn btn-outline-primary btn-sm"><i class="bi bi-diagram-3 me-1"></i>Auto Organize</button>
                <button type="button" id="xnt-save-layout" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Layout</button>
                <button type="button" id="xnt-fullscreen" class="btn btn-outline-secondary btn-sm"><i class="bi bi-fullscreen me-1"></i>Fullscreen</button>
                @if($mode === 'live')
                    <button type="button" id="xnt-show-everything" class="btn btn-outline-primary btn-sm">Show everything</button>
                    <button type="button" id="xnt-overview" class="btn btn-outline-secondary btn-sm">Overview</button>
                    <button type="button" id="xnt-refresh-telemetry" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-clockwise me-1"></i>Refresh Telemetry</button>
                    <span id="xnt-telemetry-status" class="badge text-bg-success align-self-center">LIVE DATA</span>
                @endif
            </div>
        </div>

        @if($mode === 'live')
            <div class="xnt-toolbar mb-3">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <label class="small fw-semibold mb-0" for="xnt-scope">Infrastructure</label>
                    <select id="xnt-scope" class="form-select form-select-sm" style="max-width:310px">
                        <option value="all">All Infrastructure (Core + Resellers)</option>
                        <option value="core" selected>ISP Core Infrastructure Only</option>
                    </select>
                    <label class="form-check form-switch mb-0">
                        <input id="xnt-health-toggle" class="form-check-input" type="checkbox" checked>
                        <span class="form-check-label">Health &amp; RCA <strong id="xnt-health-state">ON</strong></span>
                    </label>
                    <label class="form-check form-switch mb-0">
                        <input id="xnt-traffic-toggle" class="form-check-input" type="checkbox" checked>
                        <span class="form-check-label">Live Traffic <strong id="xnt-traffic-state">ON</strong></span>
                    </label>
                </div>
            </div>
        @endif

        <div class="xnt-flow-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="input-group input-group-sm" style="max-width:360px">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input id="xnt-search" class="form-control" placeholder="Search router, OLT, PON, ONU or customer...">
                <button id="xnt-search-clear" class="btn btn-outline-secondary" type="button">Clear</button>
            </div>
            <div class="small text-muted"><span id="xnt-node-count">{{ count($flowNodes) }}</span> nodes · {{ count($flowEdges) }} connections · Drag to arrange · Connect nodes to add a draft link</div>
        </div>

        <div id="xlink-network-topology-v2" wire:ignore
            wire:key="xlink-topology-flow-{{ $mapId }}-{{ count($flowNodes) }}-{{ count($flowEdges) }}"
            data-wire-id="{{ $this->getId() }}" data-mode="{{ $mode }}"
            data-telemetry-url="{{ route('network-topology.telemetry') }}"
            class="xnt-flow-root">
        </div>
        <div id="xnt-selected-node" class="xnt-node-inspector mt-3" hidden></div>
        @if($mode === 'live')
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" id="xnt-open-next-hop" class="btn btn-sm btn-outline-primary" disabled>Open Next Hop</button>
                <button type="button" id="xnt-open-all-under" class="btn btn-sm btn-outline-secondary" disabled>Open All Under This Node</button>
            </div>
        @endif
    </section>

    @if($mode === 'designer')
        <div class="row g-3 mb-4">
            <div class="col-xl-5">
                <section class="xnt-panel h-100">
                    <h5 class="mb-1">Add Network Node</h5>
                    <p class="small text-muted">Register a real splitter, ODF, rack, POP, cabinet, splice or fiber segment. New records stay unpublished until verified.</p>
                    <form wire:submit.prevent="saveNode" class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">Node type</label>
                            <select wire:model.live="newNodeType" class="form-select form-select-sm">
                                @foreach(['splitter'=>'Fiber Splitter','olt_pon'=>'OLT PON Port','odf'=>'ODF','rack'=>'Rack','pop'=>'POP','fiber_segment'=>'Fiber segment','cabinet'=>'Street cabinet','pole'=>'Utility pole','splice'=>'Splice closure','server'=>'Server / headend'] as $value=>$label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label small">Name / Reference *</label><input wire:model="newNodeName" class="form-control form-control-sm" required></div>
                        <div class="col-12"><label class="form-label small">POP / Location</label><input wire:model="newNodeLocation" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small">Latitude</label><input wire:model="newNodeLatitude" type="number" step="0.000001" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small">Longitude</label><input wire:model="newNodeLongitude" type="number" step="0.000001" class="form-control form-control-sm"></div>
                        @if($newNodeType === 'splitter')
                            <div class="col-4"><label class="form-label small">Splitter ratio</label><input wire:model="splitter_ratio" type="number" min="2" max="64" class="form-control form-control-sm" placeholder="1:16"></div>
                            <div class="col-4"><label class="form-label small">Input ports</label><input wire:model="input_ports" type="number" min="1" max="64" class="form-control form-control-sm"></div>
                            <div class="col-4"><label class="form-label small">Output ports</label><input wire:model="output_ports" type="number" min="1" max="64" class="form-control form-control-sm"></div>
                        @endif
                        @if($newNodeType === 'fiber_segment')
                            <div class="col-md-6"><label class="form-label small">Actual Cable Core Count</label><select wire:model="newNodeFiberCoreCount" class="form-select form-select-sm"><option value="">Select core count</option>@foreach([2,4,6,12,24,48,96,144] as $count)<option value="{{ $count }}">{{ $count }} Core</option>@endforeach</select></div>
                            <div class="col-md-6"><label class="form-label small">Core colour standard</label><select wire:model="newNodeFiberColorStandard" class="form-select form-select-sm"><option value="tia_598">TIA/EIA-598</option><option value="manufacturer_custom">Manufacturer / custom</option></select></div>
                        @endif
                        <div class="col-12"><label class="form-label small">Port reference</label><input wire:model="port_reference" class="form-control form-control-sm" placeholder="PON1 / OUT-1 / CORE-01"></div>
                        <div class="col-12"><label class="form-label small">Notes</label><textarea wire:model="newNodeNotes" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="col-12 d-grid"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-plus-lg me-1"></i>Save node as draft</button></div>
                    </form>
                </section>
            </div>
            <div class="col-xl-7">
                <section class="xnt-panel h-100">
                    <h5 class="mb-1">Create Physical Connection</h5>
                    <p class="small text-muted">Canvas connections create logical drafts; use this form to specify physical cable cores, splitter ports and telemetry capacity.</p>
                    <form wire:submit.prevent="saveLink" class="row g-2">
                        <div class="col-md-6"><label class="form-label small">Source device</label><select wire:model="source_key" class="form-select form-select-sm" required><option value="">Choose source</option>@foreach($nodeOptions as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label small">Target device</label><select wire:model="target_key" class="form-select form-select-sm" required><option value="">Choose target</option>@foreach($nodeOptions as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label small">Connection type</label><select wire:model="connection_type" class="form-select form-select-sm"><option value="uplink">Uplink</option><option value="ethernet">Ethernet</option><option value="fiber_core">Fiber core</option><option value="splitter">Splitter</option><option value="splice">Splice / fusion joint</option><option value="logical_service">Logical service</option></select></div>
                        <div class="col-md-8"><label class="form-label small">Connection label</label><input wire:model="label" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small">Source port</label><input wire:model="source_port" class="form-control form-control-sm" placeholder="OUT-1 / CORE-01"></div>
                        <div class="col-6"><label class="form-label small">Target port</label><input wire:model="target_port" class="form-control form-control-sm" placeholder="IN-1 / CORE-02"></div>
                        <div class="col-md-3"><label class="form-label small">Capacity Mbps</label><input wire:model="capacity_mbps" type="number" min="1" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small">Traffic Mbps</label><input wire:model="traffic_mbps" type="number" min="0" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small">Latency ms</label><input wire:model="latency_ms" type="number" min="0" step="0.01" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small">Packet loss %</label><input wire:model="packet_loss" type="number" min="0" max="100" step="0.01" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small">Fiber core #</label><input wire:model="fiber_core" type="number" min="1" max="144" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small">Source core #</label><input wire:model="source_core" type="number" min="1" max="144" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small">Target core #</label><input wire:model="target_core" type="number" min="1" max="144" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small">Fiber type</label><select wire:model="fiber_type" class="form-select form-select-sm"><option value="singlemode">Single-mode</option><option value="multimode">Multi-mode</option><option value="drop">Drop fiber</option><option value="unknown">Unknown</option></select></div>
                        <div class="col-md-4"><label class="form-label small">Manual core colour</label><input wire:model="fiberCoreColorOverride" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small">Core HEX</label><input wire:model="fiberCoreHexOverride" class="form-control form-control-sm" placeholder="#0070C0"></div>
                        <div class="col-12 d-grid"><button type="submit" class="btn btn-outline-primary btn-sm"><i class="bi bi-bezier2 me-1"></i>Save draft connection</button></div>
                    </form>
                </section>
            </div>
        </div>

        <section class="xnt-panel mb-4">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Custom Node Registry</h5><span class="small text-muted">{{ $customNodes->count() }} nodes</span></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Type</th><th>Name</th><th>Location / Coordinates</th><th>Ports</th><th>Verification</th><th>Visibility</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @forelse($customNodes as $node)
                            <tr>
                                <td>{{ strtoupper(str_replace('_',' ',$node->type)) }}</td>
                                <td class="fw-semibold">{{ $node->name }}</td>
                                <td>{{ $node->location ?: '—' }}@if($node->latitude !== null && $node->longitude !== null)<div class="small text-muted">{{ number_format((float)$node->latitude,6) }}, {{ number_format((float)$node->longitude,6) }}</div>@endif</td>
                                <td>{{ $node->type === 'splitter' ? 'IN '.($node->input_ports ?: 1).' / OUT '.($node->output_ports ?: $node->splitter_ratio ?: 0) : ($node->fiber_core_count ? $node->fiber_core_count.' cores' : ($node->port_reference ?: '—')) }}</td>
                                <td><span class="badge {{ $node->verification_status === 'verified' ? 'text-bg-success' : 'text-bg-warning' }}">{{ $node->verification_status }}</span></td>
                                <td><span class="badge {{ $node->is_published ? 'text-bg-primary' : 'text-bg-secondary' }}">{{ $node->is_published ? 'Published' : 'Draft' }}</span></td>
                                <td class="text-end">
                                    @if($node->verification_status === 'pending')<button wire:click="verifyNode({{ $node->id }})" class="btn btn-outline-success btn-sm">Verify</button>@else<button wire:click="markNodePending({{ $node->id }})" class="btn btn-outline-warning btn-sm">Pending</button>@endif
                                    @if($node->is_published)<button wire:click="unpublishNode({{ $node->id }})" class="btn btn-outline-secondary btn-sm">Unpublish</button>@else<button wire:click="publishNode({{ $node->id }})" class="btn btn-outline-success btn-sm" @disabled($node->verification_status !== 'verified')>Publish</button>@endif
                                    <button wire:click="tracePath('custom:{{ $node->id }}')" class="btn btn-outline-primary btn-sm">Trace</button>
                                    <button wire:click="deleteNode({{ $node->id }})" wire:confirm="Delete this node and its connections?" class="btn btn-outline-danger btn-sm">Delete</button>
                                </td>
                            </tr>
                        @empty<tr><td colspan="7" class="text-center py-4 text-muted">No custom topology nodes yet.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="xnt-panel mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0">Splitter Port Capacity</h5><span class="small text-muted">Live occupancy from saved connections</span></div>
            <div class="row g-3">
                @forelse($customNodes->where('type','splitter') as $splitter)
                    @php($ps = $portStats[$splitter->id] ?? null)
                    @if($ps)
                        <div class="col-md-4 col-xl-3">
                            <div class="xnt-telemetry-chip">
                                <strong>{{ $splitter->name }}</strong>
                                <div class="small text-muted">IN {{ $ps['in_used'] }}/{{ $ps['in_capacity'] }} · OUT {{ $ps['out_used'] }}/{{ $ps['out_capacity'] }}</div>
                                <div class="progress mt-2" style="height:7px"><div class="progress-bar {{ $ps['out_free'] === 0 ? 'bg-danger' : 'bg-success' }}" style="width:{{ $ps['out_capacity'] ? min(100, round($ps['out_used'] / $ps['out_capacity'] * 100)) : 0 }}%"></div></div>
                                <div class="small mt-2">{{ $ps['out_free'] }} output ports free</div>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="col-12 small text-muted">No splitter nodes registered.</div>
                @endforelse
            </div>
        </section>

        <section class="xnt-panel mb-4" id="xnt-trace-panel">
            <div class="d-flex justify-content-between align-items-center"><h5 class="mb-0">Fiber Path Trace</h5><span id="xnt-trace-summary" class="small text-muted">Select Trace on a node</span></div>
            <div id="xnt-trace-path" class="small text-muted mt-3">No path traced yet.</div>
        </section>

        <section class="xnt-panel mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0">Connection Registry</h5><span class="small text-muted">{{ $links->count() }} saved connections</span></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Source</th><th>Connection</th><th>Source port</th><th>Target port</th><th>Target</th><th>Verification</th><th>Visibility</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @forelse($links as $link)
                            <tr>
                                <td>{{ $nodeOptions[$link->source_key] ?? $link->source_key }}</td>
                                <td>{{ $link->label ?: str_replace('_',' ',$link->connection_type) }}</td>
                                <td>{{ $link->source_port ?: '—' }}</td><td>{{ $link->target_port ?: '—' }}</td>
                                <td>{{ $nodeOptions[$link->target_key] ?? $link->target_key }}</td>
                                <td><span class="badge {{ $link->verification_status === 'verified' ? 'text-bg-success' : 'text-bg-warning' }}">{{ $link->verification_status }}</span></td>
                                <td><span class="badge {{ $link->is_published ? 'text-bg-primary' : 'text-bg-secondary' }}">{{ $link->is_published ? 'Published' : 'Draft' }}</span></td>
                                <td class="text-end">
                                    @if($link->verification_status === 'pending')<button wire:click="verifyLink({{ $link->id }})" class="btn btn-outline-success btn-sm">Verify</button>@endif
                                    @if($link->is_published)<button wire:click="unpublish({{ $link->id }})" class="btn btn-outline-secondary btn-sm">Unpublish</button>@else<button wire:click="publish({{ $link->id }})" class="btn btn-outline-success btn-sm" @disabled($link->verification_status !== 'verified')>Publish</button>@endif
                                    <button wire:click="deleteLink({{ $link->id }})" wire:confirm="Delete this topology connection?" class="btn btn-outline-danger btn-sm">Delete</button>
                                </td>
                            </tr>
                        @empty<tr><td colspan="8" class="text-center py-4 text-muted">No saved connections yet. Create or connect nodes in the diagram canvas.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <script type="application/json" id="xlink-network-topology-v2-data">{!! json_encode(['nodes' => $flowNodes, 'edges' => $flowEdges, 'layout' => $layoutPositions, 'mapId' => $mapId], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
    @vite('resources/js/network-topology-v2.jsx')
</div>
