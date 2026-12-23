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
    public function it_parses_routeros_account_login_and_logout_with_hyphenated_usernames(): void
    {
        $service = new RouterOsEventCaptureService;
        $login = $service->parseEvent(
            'pppoe,ppp,info,account',
            'xlink-lab-user logged in, 10.77.0.20 from 52:54:00:12:34:57'
        );
        $logout = $service->parseEvent(
            'pppoe,ppp,info,account',
            'xlink-lab-user logged out, 257 743 38 10 5 from 52:54:00:12:34:57'
        );

        $this->assertSame('ppp_connect', $login['event_type']);
        $this->assertSame('xlink-lab-user', $login['ppp_username']);
        $this->assertSame('10.77.0.20', $login['ip_address']);
        $this->assertSame('52:54:00:12:34:57', $login['caller_mac']);
        $this->assertSame('ppp_disconnect', $logout['event_type']);
        $this->assertSame('xlink-lab-user', $logout['ppp_username']);
        $this->assertSame('52:54:00:12:34:57', $logout['caller_mac']);
        $this->assertNull($logout['ip_address']);
    }

    #[Test]
    public function it_does_not_parse_a_caller_mac_as_an_ipv6_address(): void
    {
        $event = (new RouterOsEventCaptureService)->parseEvent(
            'pppoe,ppp,info,account',
            'xlink-lab-user logged out, 257 743 38 10 5 from 52:54:00:12:34:57'
        );

        $this->assertSame('52:54:00:12:34:57', $event['caller_mac']);
        $this->assertNull($event['ip_address']);
    }

    #[Test]
    public function it_parses_valid_ipv6_addresses(): void
    {
        $event = (new RouterOsEventCaptureService)->parseEvent(
            'ppp,info',
            'xlink-v6-user logged in, 2001:db8::20 from 52:54:00:12:34:57'
        );

        $this->assertSame('2001:db8::20', $event['ip_address']);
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
    #[Test]
    public function it_does_not_replay_existing_logs_when_a_cursor_is_first_initialized(): void
    {
        $service = new RouterOsEventCaptureService();

        $this->assertSame([], $service->newLogIds(['*1', '*2', '*3'], null, false));
    }

    #[Test]
    public function it_captures_new_logs_after_an_initially_empty_router_buffer(): void
    {
        $service = new RouterOsEventCaptureService();

        $this->assertSame(['*1'], $service->newLogIds(['*1'], '__empty__', false));
    }

    #[Test]
    public function it_returns_only_log_ids_after_the_saved_cursor(): void
    {
        $service = new RouterOsEventCaptureService();

        $this->assertSame(['*3', '*4'], $service->newLogIds(['*1', '*2', '*3', '*4'], '*2', true));
    }

    #[Test]
    public function it_resynchronizes_when_the_router_log_buffer_rolls_over_or_cursor_identity_changes(): void
    {
        $service = new RouterOsEventCaptureService();

        $this->assertSame(['*8', '*9'], $service->newLogIds(['*8', '*9'], '*2', true));
        $this->assertSame(['*1', '*2', '*3'], $service->newLogIds(['*1', '*2', '*3'], '*2', false));
    }

    #[Test]
    public function it_fingerprints_log_content_for_cursor_reuse_detection(): void
    {
        $service = new RouterOsEventCaptureService();
        $first = ['time' => 'dec/18 14:00:00', 'topics' => 'ppp,info', 'message' => 'user logged out'];
        $changed = ['time' => 'dec/18 14:00:01', 'topics' => 'ppp,info', 'message' => 'user logged out'];

        $this->assertNotSame($service->logFingerprint($first), $service->logFingerprint($changed));
    }

}
