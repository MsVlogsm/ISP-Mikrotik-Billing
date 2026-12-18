<?php

namespace Tests\Unit;

use App\Services\RouterOsEventCaptureService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RouterOsEventCaptureServiceTest extends TestCase
{
    #[Test]
    public function it_parses_ppp_disconnect_with_username_mac_and_ip(): void
    {
        $event = (new RouterOsEventCaptureService())->parseEvent(
            'ppp,info',
            'bt.arsad logged out, 10.160.3.130 from E0:D3:62:99:21:7C'
        );

        $this->assertSame('ppp_disconnect', $event['event_type']);
        $this->assertSame('bt.arsad', $event['ppp_username']);
        $this->assertSame('E0:D3:62:99:21:7C', $event['caller_mac']);
        $this->assertSame('10.160.3.130', $event['ip_address']);
    }

    #[Test]
    public function it_parses_pppoe_connect_events(): void
    {
        $event = (new RouterOsEventCaptureService())->parseEvent(
            'pppoe,ppp,info',
            '<pppoe-bt.arsad>: authenticated'
        );

        $this->assertSame('ppp_connect', $event['event_type']);
        $this->assertSame('bt.arsad', $event['ppp_username']);
    }

    #[Test]
    public function it_parses_interface_link_state_events(): void
    {
        $event = (new RouterOsEventCaptureService())->parseEvent(
            'interface,info',
            'ether1 link down'
        );

        $this->assertSame('interface_link_down', $event['event_type']);
        $this->assertSame('ether1', $event['interface_name']);
        $this->assertSame('down', $event['link_state']);
    }

    #[Test]
    public function it_correlates_dynamic_pppoe_interface_link_events_to_the_ppp_username(): void
    {
        $event = (new RouterOsEventCaptureService())->parseEvent(
            'interface,info',
            '<pppoe-bt.arsad> link down'
        );

        $this->assertSame('ppp_disconnect', $event['event_type']);
        $this->assertSame('bt.arsad', $event['ppp_username']);
        $this->assertSame('<pppoe-bt.arsad>', $event['interface_name']);
    }

    #[Test]
    public function it_ignores_unrelated_router_logs(): void
    {
        $this->assertNull(
            (new RouterOsEventCaptureService())->parseEvent('system,info', 'configuration changed')
        );
    }
}
