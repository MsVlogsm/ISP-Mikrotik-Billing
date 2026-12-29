<?php

namespace Tests\Feature;

use App\Livewire\NetworkTopology;
use App\Livewire\NetworkMap;
use App\Models\NetworkInventoryDevice;
use App\Models\NetworkEvent;
use App\Models\OltLiveMetricSnapshot;
use App\Models\OltLiveMetricPort;
use App\Models\MainSiteData;
use App\Models\NetworkTopologyLink;
use App\Models\NetworkTopologyNode;
use App\Models\NetworkTopologyMap;
use App\Models\RouterList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NetworkTopologyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::findOrCreate('Super Admin', 'web');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    public function test_designer_saves_and_publishes_a_connection_between_inventory_nodes(): void
    {
        $router = RouterList::create([
            'router_name' => 'Core Router', 'ip_address' => '192.0.2.1',
            'username' => 'test', 'password' => 'test', 'action' => 'connected',
        ]);
        $switch = NetworkInventoryDevice::create([
            'type' => 'switch', 'name' => 'POP Switch', 'ip_address' => '192.0.2.2',
            'status' => 'unknown', 'health_status' => 'unknown',
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->set('source_key', 'router:'.$router->id)
            ->set('target_key', 'device:'.$switch->id)
            ->set('connection_type', 'uplink')
            ->set('label', 'Core uplink')
            ->call('saveLink')
            ->assertSee('Core uplink');

        $link = NetworkTopologyLink::firstOrFail();
        $this->assertFalse($link->is_published);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])->call('verifyLink', $link->id)->call('publish', $link->id);
        $this->assertDatabaseHas('network_topology_links', ['id' => $link->id, 'is_published' => 1, 'status' => 'active']);
    }

    public function test_published_live_topology_nodes_can_be_used_in_connections(): void
    {
        $router = RouterList::create([
            'router_name' => 'Access Router', 'ip_address' => '192.0.2.3',
            'username' => 'test', 'password' => 'test', 'action' => 'connected',
        ]);
        $mapId = (int) NetworkTopologyMap::where('is_default', true)->value('id');
        $node = NetworkTopologyNode::create([
            'map_id' => $mapId, 'type' => 'splitter', 'name' => 'SPL-POP-01', 'is_published' => false,
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('verifyNode', $node->id)->call('publishNode', $node->id);
        $node->refresh();
        $this->assertTrue($node->is_published);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->set('source_key', 'router:'.$router->id)
            ->set('target_key', 'topology:'.$node->id)
            ->set('target_port', 'IN-1')
            ->set('connection_type', 'fiber_core')
            ->set('source_core', '1')
            ->set('target_core', '1')
            ->call('saveLink')
            ->assertHasNoErrors();

        $link = NetworkTopologyLink::firstOrFail();
        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])->call('verifyLink', $link->id)->call('publish', $link->id);
        $this->assertTrue($link->fresh()->is_published);
    }


    public function test_outside_plant_assets_accept_validated_coordinates_and_appear_on_network_map(): void
    {
        $mapId = (int) NetworkTopologyMap::where('is_default', true)->value('id');

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->set('newNodeType', 'cabinet')
            ->set('newNodeName', 'CAB-MIRPUR-TEST')
            ->set('newNodeLocation', 'Mirpur')
            ->set('newNodeLatitude', '23.810300')
            ->set('newNodeLongitude', '90.412500')
            ->call('saveNode')
            ->assertHasNoErrors();

        $node = NetworkTopologyNode::where('name', 'CAB-MIRPUR-TEST')->firstOrFail();
        $this->assertSame('cabinet', $node->type);
        $this->assertEqualsWithDelta(23.8103, (float) $node->latitude, 0.000001);
        $this->assertEqualsWithDelta(90.4125, (float) $node->longitude, 0.000001);
        $this->assertSame($mapId, (int) $node->map_id);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('verifyNode', $node->id)->call('publishNode', $node->id);
        $this->assertTrue($node->fresh()->is_published);

        $mapComponent = app(NetworkMap::class);
        $mapComponent->mount();
        $mapView = $mapComponent->render();
        $mappedNodes = collect($mapView->getData()['nodes']);
        $mappedAsset = $mappedNodes->firstWhere('map_key', 'topology:'.$node->id);
        $this->assertNotNull($mappedAsset);
        $this->assertSame('cabinet', $mappedAsset['kind']);
        $this->assertSame('unknown', $mappedAsset['status']);
        $this->assertEqualsWithDelta(23.8103, $mappedAsset['lat'], 0.000001);
        $this->assertEqualsWithDelta(90.4125, $mappedAsset['lng'], 0.000001);
    }


    public function test_pending_topology_assets_cannot_be_published_until_verified(): void
    {
        $mapId = (int) NetworkTopologyMap::where('is_default', true)->value('id');
        $node = NetworkTopologyNode::create([
            'map_id' => $mapId, 'type' => 'splitter', 'name' => 'SPL-PENDING-TEST',
        ]);
        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('publishNode', $node->id)
            ->assertSee('Verify the real asset details before publishing this node.');
        $this->assertFalse($node->fresh()->is_published);
        $this->assertSame('pending', $node->fresh()->verification_status);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('verifyNode', $node->id)
            ->call('publishNode', $node->id);
        $this->assertTrue($node->fresh()->is_published);
        $this->assertSame('verified', $node->fresh()->verification_status);
        $this->assertNotNull($node->fresh()->verified_at);
    }

    public function test_topology_and_optical_audit_routes_render_for_network_admin(): void
    {
        $this->get(route('network-topology.designer'))->assertOk()->assertSee('Diagrams')->assertSee('Saved Diagrams')->assertSee('New Diagram')->assertSee('Load Sample')->assertSee('Diagram ID');
        $this->get(route('network-topology.live'))->assertOk()->assertSee('Network Topology v2')->assertSee('Auto Organize')->assertSee('Save Layout')->assertSee('Health & RCA')->assertSee('Live Traffic')->assertSee('Live Telemetry')->assertSee('All Infrastructure (Core + Resellers)')->assertSee('xlink-network-topology-v2');
        $this->get(route('optical-audit'))->assertOk()->assertSee('Virtual OTDR / Optical Audit');
    }


    public function test_diagram_can_be_renamed_without_losing_its_nodes(): void
    {
        $map = NetworkTopologyMap::where('is_default', true)->firstOrFail();
        $node = NetworkTopologyNode::create([
            'map_id' => $map->id, 'type' => 'pop', 'name' => 'Keep this node',
            'verification_status' => 'pending', 'is_published' => false,
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->set('renameMapName', 'Core Network Diagram')
            ->call('renameMap')
            ->assertSee('Diagram renamed.');

        $this->assertDatabaseHas('network_topology_maps', ['id' => $map->id, 'name' => 'Core Network Diagram']);
        $this->assertDatabaseHas('network_topology_nodes', ['id' => $node->id, 'map_id' => $map->id, 'name' => 'Keep this node']);
    }

    public function test_sample_diagram_is_loaded_only_into_an_empty_map_and_remains_unpublished(): void
    {
        $map = NetworkTopologyMap::where('is_default', true)->firstOrFail();

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('loadSample')
            ->assertSee('Sample diagram loaded as draft.');

        $this->assertSame(7, NetworkTopologyNode::where('map_id', $map->id)->count());
        $this->assertSame(6, NetworkTopologyLink::where('map_id', $map->id)->count());
        $this->assertSame(0, NetworkTopologyNode::where('map_id', $map->id)->where('is_published', true)->count());
        $this->assertSame(0, NetworkTopologyLink::where('map_id', $map->id)->where('is_published', true)->count());

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('loadSample')
            ->assertSee('Load Sample is available only for an empty diagram.');

        $this->assertSame(7, NetworkTopologyNode::where('map_id', $map->id)->count());

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->assertViewHas('nodes', function ($nodes) {
                return !collect($nodes)->contains(fn ($node) => in_array(($node['label'] ?? ''), ['MikroTik Router', 'OLT Device'], true));
            });
    }

    public function test_live_topology_saves_only_valid_and_bounded_layout_positions(): void
    {
        $map = NetworkTopologyMap::where('is_default', true)->firstOrFail();

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->call('saveLayout', [
                'router:1' => ['x' => 120.25, 'y' => -80.5],
                'device:2' => ['x' => 50, 'y' => 60],
                'pon:3:PON1' => ['x' => -30, 'y' => 15],
                'splitter:4' => ['x' => 25, 'y' => 35],
                'fiber-cable:5' => ['x' => 80, 'y' => 90],
                'fiber:splice:6:source' => ['x' => 95, 'y' => 105],
                '../../invalid' => ['x' => 10, 'y' => 20],
                'device:99' => ['x' => 1000000, 'y' => 0],
                'onu:4' => ['x' => 'NaN', 'y' => 10],
            ])
            ->assertSee('Diagram layout saved.');

        $this->assertSame(
            [
                'router:1' => ['x' => 120.25, 'y' => -80.5],
                'device:2' => ['x' => 50, 'y' => 60],
                'pon:3:PON1' => ['x' => -30, 'y' => 15],
                'splitter:4' => ['x' => 25, 'y' => 35],
                'fiber-cable:5' => ['x' => 80, 'y' => 90],
                'fiber:splice:6:source' => ['x' => 95, 'y' => 105],
            ],
            $map->fresh()->layout_positions
        );
    }

    public function test_network_map_uses_saved_admin_default_map_settings(): void
    {
        MainSiteData::setValue('ipilot_gis_default_latitude', '24.9000');
        MainSiteData::setValue('ipilot_gis_default_longitude', '91.8000');
        MainSiteData::setValue('ipilot_gis_default_zoom', 14);
        MainSiteData::setValue('ipilot_gis_default_basemap', 'satellite');

        $component = app(NetworkMap::class);
        $component->mount();
        $view = $component->render();
        $mapConfig = $view->getData()['mapConfig'];

        $this->assertSame([91.8, 24.9], $mapConfig['center']);
        $this->assertSame(14, $mapConfig['zoom']);
        $this->assertSame('satellite', $mapConfig['basemap']);
    }

    public function test_live_topology_exposes_recent_olt_port_state_and_traffic(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Test OLT', 'vendor' => 'VSOL', 'model' => 'V1600D4',
            'ip_address' => '192.0.2.44', 'status' => 'online', 'health_status' => 'online',
            'last_checked_at' => now(), 'pon_ports' => 4, 'ge_ports' => 2, 'is_active' => true,
        ]);
        $snapshot = OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id, 'sampled_at' => now(), 'poll_status' => 'success',
            'interface_count' => 1, 'pon_up' => 1, 'onu_total' => 8, 'onu_online' => 7,
        ]);
        OltLiveMetricPort::create([
            'snapshot_id' => $snapshot->id, 'olt_device_id' => $olt->id, 'if_index' => 101,
            'interface_name' => 'EPON0/1', 'role' => 'pon', 'oper_status' => 'up',
            'in_bps' => 1250000, 'out_bps' => 2500000, 'sampled_at' => now(),
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->assertViewHas('nodes', function ($nodes) use ($olt) {
                $node = collect($nodes)->firstWhere('id', 'device:'.$olt->id);

                return $node
                    && $node['status'] === 'online'
                    && $node['device_model'] === 'V1600D4'
                    && $node['port_telemetry_fresh'] === true
                    && $node['port_telemetry_source'] === 'SNMP IF-MIB'
                    && ($node['ports'][0]['name'] ?? null) === 'EPON0/1'
                    && ($node['ports'][0]['status'] ?? null) === 'up'
                    && (float) ($node['ports'][0]['rx_bps'] ?? 0) === 1250000.0;
            });
    }

    public function test_stale_olt_port_telemetry_is_not_rendered_as_live_or_online(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Stale OLT', 'vendor' => 'VSOL', 'model' => 'V1600D4',
            'ip_address' => '192.0.2.45', 'status' => 'online', 'health_status' => 'online',
            'last_checked_at' => now()->subMinutes(20), 'pon_ports' => 4, 'is_active' => true,
        ]);
        $snapshot = OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id, 'sampled_at' => now()->subMinutes(20), 'poll_status' => 'success',
            'interface_count' => 1, 'pon_up' => 1, 'onu_total' => 8, 'onu_online' => 7,
        ]);
        OltLiveMetricPort::create([
            'snapshot_id' => $snapshot->id, 'olt_device_id' => $olt->id, 'if_index' => 101,
            'interface_name' => 'EPON0/1', 'role' => 'pon', 'oper_status' => 'up',
            'in_bps' => 1250000, 'out_bps' => 2500000, 'sampled_at' => now()->subMinutes(20),
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->assertViewHas('nodes', function ($nodes) use ($olt) {
                $node = collect($nodes)->firstWhere('id', 'device:'.$olt->id);

                return $node
                    && $node['status'] === 'unknown'
                    && $node['port_telemetry_fresh'] === false
                    && ($node['ports'][0]['status'] ?? null) === 'unknown'
                    && ($node['ports'][0]['rx_bps'] ?? null) === null;
            });
    }


    public function test_flow_canvas_connection_is_saved_only_as_an_unpublished_draft(): void
    {
        $router = RouterList::create([
            'router_name' => 'Draft Source Router',
            'ip_address' => '192.0.2.88',
            'username' => 'private-router-user',
            'password' => 'private-router-password',
            'action' => 'connected',
        ]);
        $device = NetworkInventoryDevice::create([
            'type' => 'switch',
            'name' => 'Draft Target Switch',
            'ip_address' => '192.0.2.89',
            'status' => 'unknown',
            'health_status' => 'unknown',
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->call('saveFlowConnection', [
                'source' => 'router:'.$router->id,
                'target' => 'device:'.$device->id,
            ])
            ->assertSee('Draft connection created.');

        $this->assertDatabaseHas('network_topology_links', [
            'source_key' => 'router:'.$router->id,
            'target_key' => 'device:'.$device->id,
            'connection_type' => 'logical_service',
            'is_published' => false,
            'verification_status' => 'pending',
        ]);
    }

    public function test_telemetry_endpoint_returns_fresh_inventory_and_alerts_without_credentials(): void
    {
        Queue::fake();

        $olt = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Telemetry API OLT',
            'vendor' => 'VSOL',
            'model' => 'V1600D4',
            'ip_address' => '192.0.2.90',
            'status' => 'online',
            'health_status' => 'online',
            'last_checked_at' => now(),
            'is_active' => true,
            'username' => 'must-not-leak-username',
            'password' => 'must-not-leak-password',
            'snmp_community' => 'must-not-leak-community',
        ]);
        $snapshot = OltLiveMetricSnapshot::create([
            'olt_device_id' => $olt->id,
            'sampled_at' => now(),
            'poll_status' => 'success',
            'interface_count' => 1,
            'pon_up' => 1,
            'onu_total' => 2,
            'onu_online' => 2,
        ]);
        OltLiveMetricPort::create([
            'snapshot_id' => $snapshot->id,
            'olt_device_id' => $olt->id,
            'if_index' => 101,
            'interface_name' => 'EPON0/1',
            'role' => 'pon',
            'oper_status' => 'up',
            'in_bps' => 1250000,
            'out_bps' => 2500000,
            'sampled_at' => now(),
        ]);
        $customerId = DB::table('customers_infos')->insertGetId([
            'customer_unique_id' => 'CID-TOPOLOGY-TELEMETRY-'.$olt->id,
            'customer_name' => 'Topology Telemetry Customer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mapping = \App\Models\OltOnuCustomerMapping::create([
            'olt_device_id' => $olt->id,
            'customer_id' => $customerId,
            'onu_id' => '1',
            'pon_port' => '1',
            'status' => 'online',
            'last_seen_at' => now(),
        ]);
        OltLiveMetricPort::create([
            'snapshot_id' => $snapshot->id,
            'olt_device_id' => $olt->id,
            'if_index' => 201,
            'interface_name' => 'EPON0/1:1',
            'role' => 'onu',
            'oper_status' => 'up',
            'in_bps' => 512000,
            'out_bps' => 1024000,
            'sampled_at' => now(),
        ]);
        NetworkEvent::create([
            'device_id' => $olt->id,
            'source_type' => 'monitoring',
            'event_type' => 'pon_alarm',
            'severity' => 'critical',
            'title' => 'Telemetry API test alarm',
            'message' => 'Read-only alert payload.',
            'status' => 'open',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $response = $this->getJson(route('network-topology.telemetry'))
            ->assertOk()
            ->assertJsonPath('devices.'.$olt->id.'.telemetry_fresh', true)
            ->assertJsonPath('devices.'.$olt->id.'.ports.0.name', 'EPON0/1')
            ->assertJsonPath('devices.'.$olt->id.'.ports.0.rx_bps', 1250000)
            ->assertJsonPath('pons.pon:'.$olt->id.':1.telemetry_fresh', true)
            ->assertJsonPath('pons.pon:'.$olt->id.':1.traffic_rx_bps', 1250000)
            ->assertJsonPath('pons.pon:'.$olt->id.':1.traffic_tx_bps', 2500000)
            ->assertJsonPath('onus.onu:'.$mapping->id.'.traffic_rx_bps', 512000)
            ->assertJsonPath('onus.onu:'.$mapping->id.'.traffic_tx_bps', 1024000)
            ->assertJsonPath('onus.onu:'.$mapping->id.'.traffic_telemetry_fresh', true)
            ->assertJsonPath('alerts.0.title', 'Telemetry API test alarm');

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->assertViewHas('flowNodes', function ($flowNodes) use ($olt, $mapping, $customerId) {
                $ponKey = 'pon:'.$olt->id.':1';
                $onu = collect($flowNodes)->firstWhere('id', 'onu:'.$mapping->id);
                $customer = collect($flowNodes)->firstWhere('id', 'customer:'.$customerId);

                return ($onu['data']['parent_pon_id'] ?? null) === $ponKey
                    && in_array($ponKey, $customer['data']['parent_pon_ids'] ?? [], true);
            });

        $payload = $response->getContent();
        $this->assertStringNotContainsString('must-not-leak-username', $payload);
        $this->assertStringNotContainsString('must-not-leak-password', $payload);
        $this->assertStringNotContainsString('must-not-leak-community', $payload);
    }

    public function test_live_topology_builds_physical_paths_from_verified_fiber_records_only(): void
    {
        $olt = NetworkInventoryDevice::create([
            'type' => 'olt', 'name' => 'Physical Path OLT', 'vendor' => 'VSOL', 'model' => 'V1600D4',
            'ip_address' => '192.0.2.77', 'status' => 'online', 'health_status' => 'online',
            'last_checked_at' => now(), 'pon_ports' => 4, 'is_active' => true,
        ]);
        $timestamps = ['created_at' => now(), 'updated_at' => now()];
        $cable = function (string $id, string $status) use ($timestamps): int {
            return DB::table('fiber_cables')->insertGetId([
                'cable_id' => $id, 'route_name' => $id.' route', 'core_count' => 12,
                'color_standard' => 'TIA-598', 'status' => $status,
            ] + $timestamps);
        };
        $feeder = $cable('FEEDER-TEST-01', 'verified');
        $distribution = $cable('DIST-TEST-01', 'verified');
        $drop = $cable('DROP-TEST-01', 'verified');
        $pending = $cable('PENDING-TEST-01', 'pending');

        $pon = DB::table('fiber_olt_pon_mappings')->insertGetId([
            'olt_device_id' => $olt->id, 'pon_slot' => '1', 'pon_port' => '1',
            'port_description' => 'Physical path test', 'uplink_cable_id' => $feeder,
            'status' => 'verified',
        ] + $timestamps);
        $customer = DB::table('customers_infos')->insertGetId([
            'customer_unique_id' => 'CID-PHYSICAL-TEST', 'customer_name' => 'Physical Path Customer',
            'status' => 'active',
        ] + $timestamps);
        $onuMapping = DB::table('olt_onu_customer_mappings')->insertGetId([
            'olt_device_id' => $olt->id, 'customer_id' => $customer, 'onu_id' => 'ONU-TEST-01',
            'onu_serial' => 'SERIAL-PHYSICAL-TEST', 'onu_mac' => '00:11:22:33:44:55',
            'pon_port' => '1', 'status' => 'online', 'last_seen_at' => now(),
        ] + $timestamps);
        $closure = DB::table('fiber_splice_closures')->insertGetId([
            'closure_id' => 'FOSC-TEST-01', 'location' => 'Test closure',
            'tray_reference' => 'TRAY-01',
        ] + $timestamps);
        $splice = DB::table('fiber_splice_records')->insertGetId([
            'closure_id' => $closure, 'source_cable_id' => $feeder, 'source_core' => 1,
            'target_cable_id' => $distribution, 'target_core' => 2,
            'tray_port' => 'PIGTAIL-01', 'status' => 'verified',
        ] + $timestamps);
        $splitter = DB::table('fiber_splitters')->insertGetId([
            'splitter_id' => 'SPL-TEST-01', 'location' => 'Test POP', 'ratio' => '1:4',
            'input_cable_id' => $distribution, 'input_core' => 2,
            'input_port' => 'IN-1', 'status' => 'verified',
        ] + $timestamps);
        $splitterPort = DB::table('fiber_splitter_ports')->insertGetId([
            'splitter_id' => $splitter, 'output_port' => 1,
            'output_cable_id' => $drop, 'output_core' => 3, 'status' => 'verified',
        ] + $timestamps);
        DB::table('fiber_splitter_ports')->insert([
            'splitter_id' => $splitter, 'output_port' => 2,
            'output_cable_id' => $pending, 'output_core' => 1, 'status' => 'pending',
        ] + $timestamps);
        $verifiedCustomerPort = DB::table('fiber_splitter_ports')->where('id', $splitterPort)->first();
        DB::table('fiber_customer_locations')->insert([
            'customer_id' => $customer, 'latitude' => 23.8103, 'longitude' => 90.4125,
            'location_note' => 'Verified customer drop', 'status' => 'verified',
        ] + $timestamps);
        $customerMapping = DB::table('fiber_customer_mappings')->insertGetId([
            'onu_mapping_id' => $onuMapping, 'customer_id' => $customer,
            'splitter_port_id' => $verifiedCustomerPort->id, 'onu_mac' => '00:11:22:33:44:55',
            'onu_serial' => 'SERIAL-PHYSICAL-TEST', 'status' => 'verified',
        ] + $timestamps);

        Livewire::test(NetworkTopology::class, ['mode' => 'live'])
            ->assertViewHas('nodes', function ($nodes) use ($feeder, $distribution, $drop, $pending, $closure, $splitter) {
                $ids = collect($nodes)->pluck('id')->all();

                return in_array('fiber-cable:'.$feeder, $ids, true)
                    && in_array('fiber-cable:'.$distribution, $ids, true)
                    && in_array('fiber-cable:'.$drop, $ids, true)
                    && in_array('fiber-closure:'.$closure, $ids, true)
                    && in_array('fiber-splitter:'.$splitter, $ids, true)
                    && !in_array('fiber-cable:'.$pending, $ids, true);
            })
            ->assertViewHas('graphEdges', function ($edges) use ($pon, $splice, $splitterPort, $customerMapping, $feeder, $distribution, $splitter, $drop, $onuMapping, $customer) {
                $ids = collect($edges)->pluck('id')->all();
                return in_array('fiber:olt-pon:'.$pon, $ids, true)
                    && in_array('fiber:pon-cable:'.$pon, $ids, true)
                    && in_array('fiber:splice:'.$splice.':source', $ids, true)
                    && in_array('fiber:splice:'.$splice.':target', $ids, true)
                    && in_array('fiber:splitter-input:'.$splitter, $ids, true)
                    && in_array('fiber:splitter-port:'.$splitterPort, $ids, true)
                    && in_array('fiber:customer-drop:'.$customerMapping, $ids, true)
                    && in_array('auto:onu-customer:'.$onuMapping, $ids, true)
                    && !in_array('auto:pon-onu:'.$onuMapping, $ids, true)
                    && collect($edges)->contains(fn ($edge) => ($edge['from'] ?? null) === 'fiber-cable:'.$feeder && ($edge['to'] ?? null) === 'fiber-closure:'.DB::table('fiber_splice_records')->where('id', $splice)->value('closure_id'))
                    && collect($edges)->contains(fn ($edge) => ($edge['from'] ?? null) === 'fiber-splitter:'.$splitter && ($edge['to'] ?? null) === 'fiber-cable:'.$drop)
                    && collect($edges)->contains(fn ($edge) => ($edge['from'] ?? null) === 'fiber-cable:'.$drop && ($edge['to'] ?? null) === 'onu:'.$onuMapping && ($edge['source_core_color'] ?? null) === 'Green')
                    && collect($edges)->contains(fn ($edge) => ($edge['from'] ?? null) === 'fiber-cable:'.$feeder && ($edge['to'] ?? null) === 'fiber-closure:'.DB::table('fiber_splice_records')->where('id', $splice)->value('closure_id') && ($edge['source_core_color'] ?? null) === 'Blue')
                    && collect($edges)->contains(fn ($edge) => ($edge['from'] ?? null) === 'onu:'.$onuMapping && ($edge['to'] ?? null) === 'customer:'.$customer);
            })
            ->assertViewHas('fiberSummary', fn ($summary) => $summary['verified_cables'] === 3
                && $summary['pending_cables'] === 1
                && $summary['verified_olt_pons'] === 1
                && $summary['verified_splices'] === 1
                && $summary['verified_splitters'] === 1
                && $summary['verified_splitter_ports'] === 1
                && $summary['verified_customer_mappings'] === 1
                && $summary['verified_customer_locations'] === 1)
            ->assertSee('Verified Physical Fiber Plant')
            ->assertSee('Show everything')
            ->assertSee('Open Next Hop')
            ->assertSee('Open All Under This Node')
            ->call('locateTopology', 'CID-PHYSICAL-TEST')
            ->assertDispatched('xlink-topology-trace');
    }


    public function test_designer_canvas_is_scoped_to_the_selected_diagram_and_keeps_missing_link_endpoints_visible(): void
    {
        $map = NetworkTopologyMap::create([
            'name' => 'Scoped diagram test',
            'slug' => 'scoped-diagram-test',
            'created_by' => auth()->id(),
        ]);
        $customNode = NetworkTopologyNode::create([
            'map_id' => $map->id,
            'type' => 'cabinet',
            'name' => 'Selected diagram cabinet',
        ]);
        $linkedDevice = NetworkInventoryDevice::create([
            'type' => 'olt',
            'name' => 'Selected diagram OLT',
            'ip_address' => '192.0.2.90',
            'status' => 'unknown',
            'health_status' => 'unknown',
        ]);
        $unrelatedDevice = NetworkInventoryDevice::create([
            'type' => 'switch',
            'name' => 'Unrelated inventory switch',
            'ip_address' => '192.0.2.91',
            'status' => 'unknown',
            'health_status' => 'unknown',
        ]);
        $link = NetworkTopologyLink::create([
            'map_id' => $map->id,
            'source_key' => 'router:999999',
            'target_key' => 'device:'.$linkedDevice->id,
            'connection_type' => 'fiber_core',
            'label' => 'Saved core uplink',
            'status' => 'unknown',
            'is_published' => false,
            'verification_status' => 'verified',
            'created_by' => auth()->id(),
        ]);

        Livewire::test(NetworkTopology::class, ['mode' => 'designer'])
            ->set('mapId', $map->id)
            ->assertViewHas('flowNodes', function ($flowNodes) use ($customNode, $linkedDevice, $unrelatedDevice) {
                $nodes = collect($flowNodes)->keyBy('id');

                return $nodes->count() === 3
                    && $nodes->has('topology:'.$customNode->id)
                    && $nodes->has('device:'.$linkedDevice->id)
                    && $nodes->has('router:999999')
                    && ! $nodes->has('device:'.$unrelatedDevice->id)
                    && ($nodes->get('router:999999')['data']['label'] ?? null) === 'Unresolved endpoint · router:999999';
            })
            ->assertViewHas('flowEdges', function ($flowEdges) use ($link, $linkedDevice) {
                return count($flowEdges) === 1
                    && ($flowEdges[0]['id'] ?? null) === 'link:'.$link->id
                    && ($flowEdges[0]['source'] ?? null) === 'router:999999'
                    && ($flowEdges[0]['target'] ?? null) === 'device:'.$linkedDevice->id;
            })
            ->assertViewHas('currentMap', fn ($currentMap) => $currentMap->canvas_nodes_count === 3);
    }

}

