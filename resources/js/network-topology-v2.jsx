
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import dagre from '@dagrejs/dagre';
import {
    ReactFlow, Background, Controls, MiniMap, Panel, Handle, Position,
    ReactFlowProvider, addEdge, useEdgesState, useNodesState, useReactFlow,
} from '@xyflow/react';
import './network-topology-v2.css';

const W = 238;
const H = 158;
const kindIcon = (kind) => ({
    internet:'bi-globe2', wan:'bi-cloud-arrow-up', router:'bi-router', olt:'bi-hdd-network',
    olt_pon:'bi-diagram-3', onu:'bi-ethernet', customer:'bi-person-badge', splitter:'bi-share',
    odf:'bi-box', rack:'bi-server', pop:'bi-building', fiber_segment:'bi-bezier2',
    cabinet:'bi-houses', pole:'bi-signpost-2', splice:'bi-node-plus', server:'bi-server',
    switch:'bi-diagram-2', 'access-point':'bi-wifi',
}[kind] || 'bi-hdd-network');

const fmt = (value, suffix='') => value === null || value === undefined || value === '' || !Number.isFinite(Number(value))
    ? '—' : `${Number(value).toLocaleString(undefined, {maximumFractionDigits:2})}${suffix}`;
const rate = (value) => {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) return '—';
    const n = Number(value);
    return n >= 1e9 ? `${(n/1e9).toFixed(2)} Gbps` : n >= 1e6 ? `${(n/1e6).toFixed(2)} Mbps` : n >= 1e3 ? `${(n/1e3).toFixed(1)} Kbps` : `${n.toFixed(0)} bps`;
};

function DeviceCard({ id, data, selected }) {
    const kind = String(data.kind || 'device');
    const status = ['online','offline'].includes(data.status) ? data.status : 'unknown';
    const isOlt = kind === 'olt';
    const isRouter = kind === 'router';
    const isPon = kind === 'olt_pon';
    const isOnu = kind === 'onu';
    const physical = ['splitter','odf','rack','pop','fiber_segment','cabinet','pole','splice'].includes(kind);
    return (
        <div className={`xnt-device-node is-${status} ${isPon ? 'is-pon' : ''} ${data.healthRcaEnabled && ['critical','warning'].includes(data.alarm) ? 'is-critical' : ''} ${selected ? 'is-selected' : ''}`}>
            {data.connectable && <Handle type="target" position={Position.Left} isConnectable={true}/>}
            <div className="xnt-device-head">
                <div className="xnt-device-icon"><i className={`bi ${kindIcon(kind)}`}/></div>
                <div className="flex-grow-1 min-w-0">
                    <div className="xnt-device-kind">{kind.replaceAll('_',' ')}</div>
                    <div className="xnt-device-name">{data.label || id}</div>
                </div>
                <span className={`xnt-status-pill ${status}`}><i className="bi bi-circle-fill"/> {status}</span>
            </div>
            <div className="xnt-device-body">
                {['router','olt','switch','access-point'].includes(kind) && <>
                    <div className="xnt-device-meta">{[data.vendor,data.model].filter(Boolean).join(' · ') || 'Network inventory device'}</div>
                    <div className="xnt-device-meta">{data.ip_address || 'Management IP not configured'}</div>
                    {data.serial && <div className="xnt-device-meta">S/N {data.serial}</div>}
                </>}
                {isPon && <>
                    <div className="d-flex justify-content-between"><strong>ONU {data.onu_online ?? 0} / {data.onu_total ?? 0}</strong><span className="text-muted">{data.telemetry_fresh ? 'SNMP' : 'Mapped'}</span></div>
                    <div className="xnt-pon-progress"><span style={{width:`${data.onu_total ? Math.min(100, Number(data.onu_online||0)/Number(data.onu_total)*100) : 0}%`}}/></div>
                    <div className="xnt-device-meta mt-2">{data.onu_offline ?? 0} offline · {data.onu_unknown ?? 0} unknown</div>
                    <div className="xnt-pon-expand-hint"><i className={`bi ${data.onuExpanded ? 'bi-chevron-up' : 'bi-chevron-down'}`}/> {data.onuExpanded ? 'Click to collapse ONU list' : 'Click to view ONU list'}</div>
                    {data.avg_rx_dbm !== null && <div className="xnt-device-meta">Average optical RX {fmt(data.avg_rx_dbm,' dBm')}</div>}
                </>}
                {isOnu && <>
                    <div className="xnt-device-meta">{data.onu_serial ? `Serial ${data.onu_serial}` : data.onu_mac ? `MAC ${data.onu_mac}` : 'ONU mapped'}</div>
                    <div className="xnt-device-meta">{data.reseller_id ? `Reseller #${data.reseller_id}` : 'Core customer mapping'}</div>
                    {(data.rx_power !== null || data.tx_power !== null) && <div className="xnt-device-meta">Optical RX {fmt(data.rx_power,' dBm')} · TX {fmt(data.tx_power,' dBm')}</div>}
                </>}
                {kind === 'customer' && <div className="xnt-device-meta">{data.reseller_id ? `Reseller #${data.reseller_id}` : 'Core subscriber'}</div>}
                {physical && <div className="xnt-device-meta">{data.description || 'Registered physical infrastructure asset'}</div>}
                {kind === 'internet' && <div className="xnt-device-meta">External network boundary</div>}
                {kind === 'wan' && <div className="xnt-device-meta">ISP upstream hand-off</div>}
                {isOlt && <>
                    <div className="xnt-metric-row"><span>CPU</span><strong>{fmt(data.cpu_percent,'%')}</strong><span>MEM</span><strong>{fmt(data.memory_percent,'%')}</strong></div>
                    <div className="xnt-metric-row"><span>PON / GE / SFP</span><strong>{[data.port_counts?.pon,data.port_counts?.ge,data.port_counts?.sfp].map(v=>v??0).join(' / ')}</strong></div>
                </>}
                {isRouter && data.latency_ms !== undefined && <div className="xnt-metric-row"><span>Latency</span><strong>{fmt(data.latency_ms,' ms')}</strong></div>}
                {(isOlt || isPon) && <div className="xnt-metric-row"><span>Telemetry</span><strong>{data.port_telemetry_fresh || data.telemetry_fresh ? 'FRESH' : 'STALE / N/A'}</strong></div>}
                {data.liveTrafficEnabled && ((data.traffic_rx_bps !== null && data.traffic_rx_bps !== undefined) || (data.traffic_tx_bps !== null && data.traffic_tx_bps !== undefined)) && <div className="xnt-metric-row"><span>Traffic RX {rate(data.traffic_rx_bps)}</span><strong>TX {rate(data.traffic_tx_bps)}</strong></div>}
                {data.liveTrafficEnabled && isOnu && data.traffic_telemetry_fresh && data.traffic_rx_bps == null && data.traffic_tx_bps == null && <div className="xnt-device-meta">Traffic counter baseline captured · rate appears after the next sample</div>}
            </div>
            {data.connectable && <Handle type="source" position={Position.Right} isConnectable={true}/>}
        </div>
    );
}
const nodeTypes = {deviceCard:DeviceCard};

function arrange(nodes, edges, saved={}) {
    const graph = new dagre.graphlib.Graph();
    graph.setDefaultEdgeLabel(()=>({}));
    graph.setGraph({rankdir:'LR',nodesep:75,ranksep:145,marginx:55,marginy:50});
    nodes.forEach(n=>graph.setNode(n.id,{width:W,height:H}));
    edges.forEach(e=>{if(graph.hasNode(e.source)&&graph.hasNode(e.target))graph.setEdge(e.source,e.target);});
    dagre.layout(graph);
    return nodes.map(n=>{
        const p=saved?.[n.id]||n.position;
        if(p && Number.isFinite(Number(p.x)) && Number.isFinite(Number(p.y)) && (Number(p.x)!==0||Number(p.y)!==0))
            return {...n,position:{x:Number(p.x),y:Number(p.y)}};
        const q=graph.node(n.id)||{x:W/2,y:H/2};
        return {...n,position:{x:q.x-W/2,y:q.y-H/2}};
    });
}

const isPonChildNode = node => Boolean(node.data?.parent_pon_id || node.data?.parent_pon_ids?.length);
const LIVE_PON_COLUMNS = 5;
const LIVE_PON_CELL_WIDTH = W + 44;
const LIVE_PON_CELL_HEIGHT = H + 26;
const LIVE_PON_GROUP_WIDTH = LIVE_PON_COLUMNS * LIVE_PON_CELL_WIDTH + 150;

function arrangeLive(nodes, edges) {
    const coreNodes = nodes.filter(n=>!isPonChildNode(n)).map(n=>({...n,position:null}));
    const coreIds = new Set(coreNodes.map(n=>n.id));
    const coreEdges = edges.filter(e=>coreIds.has(e.source)&&coreIds.has(e.target));
    const placedCore = arrange(coreNodes,coreEdges,{});
    const corePositions = new Map(placedCore.map(n=>[n.id,n.position]));
    const nodeById = new Map(nodes.map(n=>[n.id,n]));
    const customerPon = new Map();

    edges.forEach(e=>{
        const source=nodeById.get(e.source),target=nodeById.get(e.target);
        if(source?.data?.kind==='onu'&&target?.data?.kind==='customer'&&source.data.parent_pon_id&&!customerPon.has(target.id))
            customerPon.set(target.id,source.data.parent_pon_id);
    });

    const ponNodes = placedCore.filter(n=>n.data?.kind==='olt_pon')
        .sort((a,b)=>String(a.data?.label||a.id).localeCompare(String(b.data?.label||b.id),undefined,{numeric:true,sensitivity:'base'}));
    const groups = new Map(ponNodes.map(n=>[n.id,[]]));

    nodes.filter(isPonChildNode).forEach(node=>{
        const parents=node.data?.parent_pon_id?[node.data.parent_pon_id]:(node.data?.parent_pon_ids||[]);
        const parentId=node.data?.parent_pon_id||customerPon.get(node.id)||parents.find(id=>corePositions.has(id));
        if(parentId&&groups.has(parentId))groups.get(parentId).push(node);
    });

    const arrangedChildren=[];
    ponNodes.forEach((pon,ponIndex)=>{
        const children=groups.get(pon.id)||[];
        children.sort((a,b)=>{
            const kindOrder=(a.data?.kind==='onu'?0:1)-(b.data?.kind==='onu'?0:1);
            return kindOrder||String(a.data?.label||a.id).localeCompare(String(b.data?.label||b.id),undefined,{numeric:true,sensitivity:'base'});
        });
        children.forEach((node,index)=>arrangedChildren.push({...node,position:{
            x:pon.position.x+W+125+ponIndex*LIVE_PON_GROUP_WIDTH+(index%LIVE_PON_COLUMNS)*LIVE_PON_CELL_WIDTH,
            y:pon.position.y-H/2+Math.floor(index/LIVE_PON_COLUMNS)*LIVE_PON_CELL_HEIGHT,
        }}));
    });

    const arrangedIds=new Set([...placedCore,...arrangedChildren].map(n=>n.id));
    const unplaced=nodes.filter(n=>!arrangedIds.has(n.id)).map(n=>({...n,position:{x:0,y:0}}));
    return [...placedCore,...arrangedChildren,...unplaced];
}

function decorateEdges(edges, traffic, health) {
    return edges.map(e=>{
        const type=e.data?.connection_type||'ethernet';
        const util=Number(e.data?.utilization||0);
        const base=e.data?.source_core_color||e.data?.target_core_color||e.data?.fiber_core_color||
            (['fiber_core','splitter'].includes(type)?'#16a36a':type==='uplink'?'#1d82d2':'#8392a6');
        const colour=health&&e.data?.alarm==='critical'?'#dc2626':health&&e.data?.alarm==='warning'?'#e39a24':base;
        const extra=traffic && e.data?.utilization!==null && e.data?.utilization!==undefined ? ` · ${fmt(e.data.utilization,'%')}` : '';
        return {...e,label:`${e.data?.baseLabel||e.label||''}${extra}`,
            animated:!!traffic&&(Number(e.data?.traffic_mbps||0)>0||Number(e.data?.utilization||0)>0),
            style:{stroke:colour,strokeWidth:traffic&&util>=90?4:traffic&&util>=70?3:2,strokeDasharray:e.data?.dashes?'6 5':undefined},
            labelStyle:{fill:'#65758b',fontSize:10},labelBgStyle:{fill:'#fff',fillOpacity:.92}};
    });
}

function FlowCanvas({root,config}) {
    const live=config.mode==='live';
    const arranged=useMemo(()=>live?arrangeLive(config.nodes||[],config.edges||[]):arrange(config.nodes||[],config.edges||[],config.layout||{}),[config,live]);
    const initialNodes=useMemo(()=>arranged.map(node=>({...node,hidden:live&&(isPonChildNode(node)||node.data?.scope==='reseller')})),[arranged,live]);
    const [nodes,setNodes,onNodesChange]=useNodesState(initialNodes);
    const [edges,setEdges,onEdgesChange]=useEdgesState(decorateEdges(config.edges||[],live,live));
    const [scope,setScope]=useState('core');
    const [statusFilter,setStatusFilter]=useState('all');
    const [expandedPons,setExpandedPons]=useState(()=>new Set());
    const [health,setHealth]=useState(live);
    const [traffic,setTraffic]=useState(live);
    const [interactive,setInteractive]=useState(true);
    const [selected,setSelected]=useState(null);
    const [alerts,setAlerts]=useState([]);
    const [lastSample,setLastSample]=useState(null);
    const [stateText,setStateText]=useState(live?'CONNECTING':'DESIGN');
    const flow=useReactFlow();

    const saveLayout=useCallback(async()=>{
        const positions=Object.fromEntries(flow.getNodes().map(n=>[n.id,{x:Number(n.position.x.toFixed(2)),y:Number(n.position.y.toFixed(2))}]));
        const wire=window.Livewire?.find(root.dataset.wireId);
        if(!wire){setStateText('SAVE FAILED');return;}
        try{await wire.call('saveLayout',positions);setStateText('LAYOUT SAVED');}
        catch(error){console.error('Layout save failed',error);setStateText('SAVE FAILED');}
    },[flow,root]);

    const autoOrganize=useCallback(()=>{
        setNodes(current=>live?arrangeLive(current,flow.getEdges()):arrange(current,flow.getEdges(),{}));
        window.setTimeout(()=>flow.fitView(live?{nodes:flow.getNodes().filter(n=>!isPonChildNode(n)),padding:.16,duration:450}:{padding:.16,duration:450}),70);
    },[flow,setNodes,live]);

    const connect=useCallback(async connection=>{
        if(live||!connection.source||!connection.target||connection.source===connection.target)return;
        setEdges(current=>addEdge({...connection,id:`draft:${connection.source}:${connection.target}`,type:'smoothstep',
            label:'Draft logical connection',style:{stroke:'#e39a24',strokeWidth:2,strokeDasharray:'6 5'},
            data:{connection_type:'logical_service',dashes:true,baseLabel:'Draft logical connection'}},current));
        try{await window.Livewire?.find(root.dataset.wireId)?.call('saveFlowConnection',{source:connection.source,target:connection.target});}
        catch(error){console.error('Draft connection save failed',error);setStateText('CONNECTION SAVE FAILED');}
    },[live,root,setEdges]);

    useEffect(()=>{
        setNodes(current=>current.map(n=>{
            const scoped=scope!=='core'||n.data?.scope!=='reseller';
            const statusOk=statusFilter==='all'||n.data?.status===statusFilter;
            const parentPons=n.data?.parent_pon_id?[n.data.parent_pon_id]:(n.data?.parent_pon_ids||[]);
            const parentOpen=!parentPons.length||parentPons.some(id=>expandedPons.has(id));
            return {...n,hidden:!(scoped&&statusOk&&parentOpen),data:{...n.data,onuExpanded:n.data?.kind==='olt_pon'&&expandedPons.has(n.id)}};
        }));
    },[scope,statusFilter,expandedPons,setNodes]);
    const visibleNodeIds=useMemo(()=>new Set(nodes.filter(n=>!n.hidden).map(n=>n.id)),[nodes]);
    useEffect(()=>{
        setEdges(current=>current.map(e=>({...e,hidden:!(visibleNodeIds.has(e.source)&&visibleNodeIds.has(e.target))})));
    },[visibleNodeIds,setEdges]);

    const applyModes=useCallback((h,t)=>{
        setNodes(current=>current.map(n=>({...n,data:{...n.data,healthRcaEnabled:h,liveTrafficEnabled:t}})));
        setEdges(current=>decorateEdges(current,t,h));
    },[setNodes,setEdges]);
    useEffect(()=>{applyModes(health,traffic);},[health,traffic,applyModes]);

    const refreshTelemetry=useCallback(async()=>{
        if(!live)return;
        try{
            const response=await fetch(root.dataset.telemetryUrl,{credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
            if(!response.ok)throw new Error(`Telemetry request failed (${response.status})`);
            const snapshot=await response.json();
            setAlerts(snapshot.alerts||[]);
            setLastSample(snapshot.sampled_at||null);
            setStateText('LIVE DATA');
            const alertMap=new Map();
            (snapshot.alerts||[]).forEach(a=>{
                if(!a.device_id)return;
                const s=String(a.severity||'').toLowerCase();
                const current=alertMap.get(String(a.device_id));
                if(!current||['critical','high'].includes(s))alertMap.set(String(a.device_id),s);
            });
            const currentNodes=flow.getNodes();
            const nodeAlarm=new Map();
            const deviceStatus=new Map();
            const nextNodes=currentNodes.map(n=>{
                const d={...n.data};let t=null;
                if(n.id.startsWith('router:'))t=snapshot.routers?.[n.id.split(':')[1]];
                else if(n.id.startsWith('device:'))t=snapshot.devices?.[n.id.split(':')[1]];
                else if(n.id.startsWith('pon:'))t=snapshot.pons?.[n.id];
                else if(n.id.startsWith('onu:'))t=snapshot.onus?.[n.id];
                if(!t){nodeAlarm.set(n.id,n.data?.alarm||'unknown');deviceStatus.set(n.id,n.data?.status||'unknown');return n;}
                if(t.status)d.status=t.status;
                if(t.scope)d.scope=t.scope;
                if(t.reseller_id!==undefined)d.reseller_id=t.reseller_id;
                if(t.latency_ms!==undefined)d.latency_ms=t.latency_ms;
                if(t.telemetry_fresh!==undefined)d.port_telemetry_fresh=t.telemetry_fresh;
                if(t.sampled_at!==undefined)d.port_sampled_at=t.sampled_at;
                ['cpu_percent','memory_percent','onu_total','onu_online','onu_offline','onu_unknown','rx_power','tx_power','traffic_rx_bps','traffic_tx_bps','traffic_telemetry_fresh','traffic_sampled_at','last_seen_at'].forEach(k=>{if(t[k]!==undefined)d[k]=t[k];});
                if(t.ports){
                    d.ports=t.ports;
                    const trafficPorts=t.ports.filter(p=>p.role!=='onu');
                    d.traffic_rx_bps=trafficPorts.reduce((s,p)=>s+Number(p.rx_bps||0),0);
                    d.traffic_tx_bps=trafficPorts.reduce((s,p)=>s+Number(p.tx_bps||0),0);
                }
                if(n.id.startsWith('pon:')){
                    d.onu_total=t.total??d.onu_total;d.onu_online=t.online??d.onu_online;
                    d.onu_offline=t.offline??d.onu_offline;d.onu_unknown=t.unknown??d.onu_unknown;
                    d.telemetry_fresh=!!t.telemetry_fresh;
                    d.traffic_rx_bps=t.traffic_rx_bps??null;
                    d.traffic_tx_bps=t.traffic_tx_bps??null;
                    d.port_status=t.port_status||'unknown';
                    d.avg_rx_dbm=t.avg_rx_dbm??null;
                    d.sampled_at=t.sampled_at??null;
                }
                const deviceId=n.id.startsWith('device:')?n.id.split(':')[1]:null;
                const severity=deviceId?alertMap.get(deviceId):null;
                d.alarm=severity?(['critical','high'].includes(severity)?'critical':'warning'):(d.status==='offline'?'critical':'online');
                d.healthRcaEnabled=health;d.liveTrafficEnabled=traffic;
                nodeAlarm.set(n.id,d.alarm);
                deviceStatus.set(n.id,d.status);
                return {...n,data:d};
            });
            setNodes(nextNodes);
            setEdges(current=>decorateEdges(current.map(edge=>{
                const sourceAlarm=nodeAlarm.get(edge.source);
                const targetAlarm=nodeAlarm.get(edge.target);
                const sourceStatus=deviceStatus.get(edge.source);
                const targetStatus=deviceStatus.get(edge.target);
                const sourceDevice=edge.source.startsWith('device:')?edge.source.split(':')[1]:null;
                const targetDevice=edge.target.startsWith('device:')?edge.target.split(':')[1]:null;
                const eventSeverity=alertMap.get(sourceDevice)||alertMap.get(targetDevice);
                const alarm=eventSeverity?(['critical','high'].includes(eventSeverity)?'critical':'warning')
                    : (sourceStatus==='offline'||targetStatus==='offline'||sourceAlarm==='critical'||targetAlarm==='critical'?'critical'
                    : (sourceAlarm==='warning'||targetAlarm==='warning'?'warning':'online'));
                const ponNode=nextNodes.find(node=>node.id===edge.target&&node.id.startsWith('pon:'))
                    ||nextNodes.find(node=>node.id===edge.source&&node.id.startsWith('pon:'));
                const rx=Number(ponNode?.data?.traffic_rx_bps||0),tx=Number(ponNode?.data?.traffic_tx_bps||0);
                return {...edge,data:{...edge.data,alarm,traffic_mbps:rx+tx>0?(rx+tx)/1000000:edge.data?.traffic_mbps}};
            }),traffic,health));
        }catch(error){console.warn('Saved topology telemetry unavailable',error);setStateText('TELEMETRY STALE');}
    },[live,root,setNodes,setEdges,health,traffic,flow]);
    useEffect(()=>{
        if(!live)return undefined;
        refreshTelemetry();
        const timer=window.setInterval(refreshTelemetry,15000);
        return()=>window.clearInterval(timer);
    },[live,refreshTelemetry]);

    useEffect(()=>{
        const onAuto=()=>autoOrganize(),onSave=()=>saveLayout();
        const onFullscreen=()=>{const area=root.closest('.xnt-canvas-panel')||root;document.fullscreenElement?document.exitFullscreen?.():area.requestFullscreen?.();};
        const onRefresh=()=>refreshTelemetry();
        const showEverything=()=>{
            setScope('all');setStatusFilter('all');setSelected(null);
            const scopeSelect=document.getElementById('xnt-scope');
            if(scopeSelect)scopeSelect.value='all';
            const search=document.getElementById('xnt-search');
            if(search)search.value='';
            setExpandedPons(new Set(flow.getNodes().filter(n=>n.data?.kind==='olt_pon').map(n=>n.id)));
            setNodes(current=>current.map(n=>({...n,hidden:false})));
            setEdges(current=>current.map(e=>({...e,hidden:false})));
            flow.fitView({padding:.16,duration:400});
        };
        const onOverview=()=>{
            setExpandedPons(new Set());
            window.setTimeout(()=>flow.fitView({nodes:flow.getNodes().filter(n=>!isPonChildNode(n)),padding:.16,duration:400}),60);
        };
        const openNextHop=()=>{
            if(!selected||selected.data?.kind==='Connection')return;
            const visible=new Set([selected.id]);
            flow.getEdges().forEach(edge=>{
                if(edge.source===selected.id)visible.add(edge.target);
                if(edge.target===selected.id)visible.add(edge.source);
            });
            setScope('all');setStatusFilter('all');
            const scopeSelect=document.getElementById('xnt-scope');
            if(scopeSelect)scopeSelect.value='all';
            setNodes(current=>current.map(n=>({...n,hidden:!visible.has(n.id)})));
            setEdges(current=>current.map(edge=>({...edge,hidden:!(visible.has(edge.source)&&visible.has(edge.target))})));
            flow.fitView({nodes:[...visible],padding:.28,duration:400});
        };
        const openAllUnder=()=>{
            if(!selected||selected.data?.kind==='Connection')return;
            const edges=flow.getEdges(),visible=new Set([selected.id]),frontier=[selected.id];
            while(frontier.length){
                const current=frontier.shift();
                edges.forEach(edge=>{
                    if(edge.source===current&&!visible.has(edge.target)){
                        visible.add(edge.target);frontier.push(edge.target);
                    }
                });
            }
            setScope('all');setStatusFilter('all');
            const scopeSelect=document.getElementById('xnt-scope');
            if(scopeSelect)scopeSelect.value='all';
            setNodes(current=>current.map(n=>({...n,hidden:!visible.has(n.id)})));
            setEdges(current=>current.map(edge=>({...edge,hidden:!(visible.has(edge.source)&&visible.has(edge.target))})));
            flow.fitView({nodes:[...visible],padding:.24,duration:450});
        };
        const onHealth=e=>{const enabled=!!e.target.checked;setHealth(enabled);document.getElementById('xnt-health-state')?.replaceChildren(document.createTextNode(enabled?'ON':'OFF'));document.getElementById('xnt-health-rca-panel')?.classList.toggle('d-none',!enabled);};
        const onTraffic=e=>{const enabled=!!e.target.checked;setTraffic(enabled);document.getElementById('xnt-traffic-state')?.replaceChildren(document.createTextNode(enabled?'ON':'OFF'));};
        const onScope=e=>setScope(e.target.value==='all'?'all':'core');
        const onTrace=e=>{
            const path=e.detail?.path||[],keys=new Set(path.map(p=>p.key)),ids=new Set((e.detail?.edges||[]).map(x=>x.id));
            setNodes(current=>current.map(n=>({...n,data:{...n.data,traceHighlight:keys.has(n.id)}})));
            setEdges(current=>current.map(edge=>({...edge,style:{...(edge.style||{}),strokeWidth:ids.has(edge.id)?4:1,opacity:ids.size?(ids.has(edge.id)?1:.18):1}})));
            const summary=document.getElementById('xnt-trace-summary'),box=document.getElementById('xnt-trace-path');
            if(summary)summary.textContent=path.length?`${path.length} nodes · ${(e.detail?.edges||[]).length} links`:'No path found';
            if(box)box.textContent=path.map(p=>p.label||p.key).join(' → ')||'No path traced.';
        };
        const onSearch=e=>{
            const q=String(e.target.value||'').trim().toLowerCase();
            if(!q)return;
            const found=flow.getNodes().find(n=>[n.data?.label,n.data?.description,n.data?.ip_address,n.data?.onu_serial,n.data?.onu_mac].some(v=>String(v||'').toLowerCase().includes(q)));
            if(found){
                setSelected(found);
                const parentPons=found.data?.parent_pon_id?[found.data.parent_pon_id]:(found.data?.parent_pon_ids||[]);
                if(parentPons.length)setExpandedPons(current=>new Set([...current,...parentPons]));
                window.setTimeout(()=>flow.fitView({nodes:[found.id,...parentPons],padding:.35,duration:400}),60);
            }
        };
        const onClear=()=>{const el=document.getElementById('xnt-search');if(el)el.value='';setSelected(null);setExpandedPons(new Set());window.setTimeout(()=>flow.fitView({nodes:flow.getNodes().filter(n=>!isPonChildNode(n)),padding:.16,duration:350}),60);};
        document.getElementById('xnt-auto-organize')?.addEventListener('click',onAuto);
        document.getElementById('xnt-save-layout')?.addEventListener('click',onSave);
        document.getElementById('xnt-fullscreen')?.addEventListener('click',onFullscreen);
        document.getElementById('xnt-refresh-telemetry')?.addEventListener('click',onRefresh);
        document.getElementById('xnt-show-everything')?.addEventListener('click',showEverything);
        document.getElementById('xnt-overview')?.addEventListener('click',onOverview);
        document.getElementById('xnt-open-next-hop')?.addEventListener('click',openNextHop);
        document.getElementById('xnt-open-all-under')?.addEventListener('click',openAllUnder);
        document.getElementById('xnt-health-toggle')?.addEventListener('change',onHealth);
        document.getElementById('xnt-traffic-toggle')?.addEventListener('change',onTraffic);
        document.getElementById('xnt-scope')?.addEventListener('change',onScope);
        document.getElementById('xnt-search')?.addEventListener('input',onSearch);
        document.getElementById('xnt-search-clear')?.addEventListener('click',onClear);
        window.addEventListener('xlink-topology-trace',onTrace);
        return()=>{
            document.getElementById('xnt-auto-organize')?.removeEventListener('click',onAuto);
            document.getElementById('xnt-save-layout')?.removeEventListener('click',onSave);
            document.getElementById('xnt-fullscreen')?.removeEventListener('click',onFullscreen);
            document.getElementById('xnt-refresh-telemetry')?.removeEventListener('click',onRefresh);
            document.getElementById('xnt-show-everything')?.removeEventListener('click',showEverything);
            document.getElementById('xnt-overview')?.removeEventListener('click',onOverview);
            document.getElementById('xnt-open-next-hop')?.removeEventListener('click',openNextHop);
            document.getElementById('xnt-open-all-under')?.removeEventListener('click',openAllUnder);
            document.getElementById('xnt-health-toggle')?.removeEventListener('change',onHealth);
            document.getElementById('xnt-traffic-toggle')?.removeEventListener('change',onTraffic);
            document.getElementById('xnt-scope')?.removeEventListener('change',onScope);
            document.getElementById('xnt-search')?.removeEventListener('input',onSearch);
            document.getElementById('xnt-search-clear')?.removeEventListener('click',onClear);
            window.removeEventListener('xlink-topology-trace',onTrace);
        };
    },[autoOrganize,saveLayout,refreshTelemetry,health,traffic,flow,setNodes,setEdges,selected]);

    useEffect(()=>{
        const enabled=!!selected&&selected.data?.kind!=='Connection';
        const nextButton=document.getElementById('xnt-open-next-hop');
        const allButton=document.getElementById('xnt-open-all-under');
        if(nextButton)nextButton.disabled=!enabled;
        if(allButton)allButton.disabled=!enabled;
    },[selected]);

    useEffect(()=>{
        const status=document.getElementById('xnt-telemetry-status');
        if(status){status.textContent=live?(lastSample?`LIVE · ${new Date(lastSample).toLocaleTimeString()}`:stateText):'DESIGN';status.className=`badge align-self-center ${stateText==='TELEMETRY STALE'?'text-bg-warning':'text-bg-success'}`;}
        const count=document.getElementById('xnt-node-count');
        if(count)count.textContent=nodes.filter(n=>!n.hidden).length;
    },[lastSample,live,nodes,stateText]);

    const onNodeClick=useCallback((event,node)=>{
        if(live&&node.data?.kind==='olt_pon'){
            const opening=!expandedPons.has(node.id);
            setExpandedPons(current=>{
                const next=new Set(current);
                if(next.has(node.id))next.delete(node.id);else next.add(node.id);
                return next;
            });
            setSelected(null);
            if(opening){
                const ponNodes=flow.getNodes().filter(n=>n.data?.kind==='olt_pon')
                    .sort((a,b)=>String(a.data?.label||a.id).localeCompare(String(b.data?.label||b.id),undefined,{numeric:true,sensitivity:'base'}));
                const ponIndex=Math.max(0,ponNodes.findIndex(n=>n.id===node.id));
                const childStartX=node.position.x+W+125+ponIndex*LIVE_PON_GROUP_WIDTH;
                window.setTimeout(()=>flow.setCenter(childStartX+LIVE_PON_CELL_WIDTH+80,node.position.y+H/2+LIVE_PON_CELL_HEIGHT*1.5,{zoom:Math.max(flow.getZoom(),.85),duration:350}),60);
            }else if(expandedPons.size<=1){
                window.setTimeout(()=>flow.fitView({nodes:flow.getNodes().filter(n=>!isPonChildNode(n)),padding:.16,duration:350}),60);
            }
            return;
        }
        setSelected(node);
    },[live,flow,expandedPons]);
    const onEdgeClick=useCallback((event,edge)=>setSelected({id:edge.id,data:{label:edge.label,kind:'Connection',description:`${edge.source} → ${edge.target}`,status:'unknown'}}),[]);

    return (
        <>
            <ReactFlow nodes={nodes} edges={edges} nodeTypes={nodeTypes}
                onNodesChange={onNodesChange} onEdgesChange={onEdgesChange}
                onConnect={connect} onNodeClick={onNodeClick} onEdgeClick={onEdgeClick}
                nodesDraggable={interactive} nodesConnectable={!live&&interactive} elementsSelectable={interactive}
                fitView fitViewOptions={{padding:.16,maxZoom:1.2}} minZoom={.12} maxZoom={2}
                deleteKeyCode={null} proOptions={{hideAttribution:true}}>
                <Background color="#c9d5e3" gap={19} size={1}/>
                <Controls showInteractive={false}/>
                <MiniMap pannable zoomable nodeColor={n=>n.data?.status==='online'?'#18a66a':n.data?.status==='offline'?'#e5484d':'#94a3a8'}/>
                <Panel position="top-left" className="xnt-rca-overlay">
                    {live&&health&&alerts.length>0&&<div className="small shadow-sm rounded-3 p-2 bg-white border" style={{maxWidth:245}}>
                        <div className="fw-bold mb-1"><i className="bi bi-exclamation-triangle text-warning me-1"/>Health &amp; RCA · {alerts.length}</div>
                        {alerts.slice(0,3).map(alert=><div className="text-truncate" key={alert.id}>{alert.severity.toUpperCase()} · {alert.title}</div>)}
                    </div>}
                </Panel>
                <Panel position="top-right" className="d-flex gap-1">
                    <button type="button" className="btn btn-light btn-sm shadow-sm" onClick={()=>flow.fitView({nodes:flow.getNodes().filter(n=>!n.hidden&&(!live||!isPonChildNode(n))),padding:.16,duration:350})} title="Fit view"><i className="bi bi-arrows-angle-expand"/></button>
                    <button type="button" className="btn btn-light btn-sm shadow-sm" onClick={()=>setInteractive(v=>!v)} title="Toggle interactivity"><i className={`bi ${interactive?'bi-hand-index-thumb':'bi-lock'}`}/></button>
                    <select className="form-select form-select-sm shadow-sm" style={{width:118}} value={statusFilter} onChange={e=>setStatusFilter(e.target.value)}>
                        <option value="all">All status</option><option value="online">Online</option><option value="offline">Offline</option><option value="unknown">Unknown</option>
                    </select>
                </Panel>
            </ReactFlow>
            {selected && (
                <div className="xnt-node-inspector mt-3">
                    <div className="d-flex justify-content-between gap-2 mb-2">
                        <strong>{selected.data?.label || selected.id}</strong>
                        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={()=>setSelected(null)}>Close</button>
                    </div>
                    <div className="inspector-grid">
                        {[
                            ['Type',selected.data?.kind||'Connection'],['Status',selected.data?.status||'—'],
                            ['Address',selected.data?.ip_address||'—'],
                            ['Vendor / Model',[selected.data?.vendor,selected.data?.model].filter(Boolean).join(' · ')||'—'],
                            ['Serial',selected.data?.serial||selected.data?.onu_serial||'—'],
                            ['ONU count',selected.data?.onu_total??'—'],
                            ['RX power',fmt(selected.data?.rx_power,' dBm')],
                            ['TX power',fmt(selected.data?.tx_power,' dBm')],
                            ['Description',selected.data?.description||'—'],
                        ].map(([label,value])=><div className="inspector-cell" key={label}><div className="small text-muted">{label}</div><div className="fw-semibold">{String(value)}</div></div>)}
                    </div>
                    {selected.data?.url && <a className="btn btn-sm btn-outline-primary mt-3" href={selected.data.url}>Open device / customer</a>}
                    {!live && selected.id?.startsWith('topology:') && <button type="button" className="btn btn-sm btn-outline-info mt-3 ms-2" onClick={()=>window.Livewire?.find(root.dataset.wireId)?.call('tracePath',`custom:${selected.id.slice(9)}`)}>Trace path</button>}
                </div>
            )}
        </>
    );
}

function TopologyApp({root,config}) {
    return <ReactFlowProvider><FlowCanvas root={root} config={config}/></ReactFlowProvider>;
}
let activeNode=null;
let activeRoot=null;
function mountTopology(){
    const next=document.getElementById('xlink-network-topology-v2');
    if(activeNode&&activeNode!==next){activeRoot?.unmount();activeRoot=null;activeNode=null;}
    if(!next||activeNode===next)return;
    const payload=document.getElementById('xlink-network-topology-v2-data');
    if(!payload)return;
    try{
        const config=JSON.parse(payload.textContent||'{}');
        activeNode=next;activeRoot=createRoot(next);
        activeRoot.render(<TopologyApp root={next} config={{...config,mode:next.dataset.mode}}/>);
    }catch(error){console.error('Network Topology v2 failed to initialise',error);}
}
function observeTopology(){
    mountTopology();
    if(!document.body||window.__xlinkTopologyObserver)return;
    window.__xlinkTopologyObserver=new MutationObserver(()=>mountTopology());
    window.__xlinkTopologyObserver.observe(document.body,{childList:true,subtree:true});
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',observeTopology,{once:true});
else observeTopology();
document.addEventListener('livewire:navigated',mountTopology);
