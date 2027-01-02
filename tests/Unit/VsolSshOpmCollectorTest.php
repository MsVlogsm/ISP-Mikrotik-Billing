<?php

namespace Tests\Unit;

use App\Services\Olt\VsolSshOpmCollector;
use phpseclib3\Net\SSH2;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class VsolSshOpmCollectorTest extends TestCase
{
    public function test_it_finds_each_pon_with_online_onus_missing_from_a_partial_opm_table(): void
    {
        $collector = new VsolSshOpmCollector;
        $method = new ReflectionMethod($collector, 'missingPonNumbers');

        $missing = $method->invoke($collector, [
            ['pon_port' => '1', 'onu_id' => '0', 'status' => 'online'],
            ['pon_port' => '1', 'onu_id' => '1', 'status' => 'online'],
            ['pon_port' => '2', 'onu_id' => '0', 'status' => 'online'],
            ['pon_port' => '3', 'onu_id' => '0', 'status' => 'offline'],
        ], [
            ['cli_key' => '1:1'],
            ['cli_key' => '1:2'],
        ]);

        $this->assertSame([2], $missing);
    }

    public function test_it_parses_only_dynamic_mac_rows_for_exact_epon_pon_onu_interfaces(): void
    {
        $collector = new VsolSshOpmCollector;
        $parser = new ReflectionMethod($collector, 'parseClientMacTable');
        $rows = $parser->invoke($collector, implode("\n", [
            '3361 6464.4ad8.7b13 Dynamic EPON0/1:43',
            '3361 64:64:4a:d8:7b:14 Dynamic EPON0/1:44',
            '3362 64-64-4a-d8-7b-15 Dynamic EPON0/2:9',
            '3361 64:64:4a:d8:7b:16 Static EPON0/1:45',
            '3361 64:64:4a:d8:7b:17 Dynamic GE0/1',
            '3361 invalid-mac Dynamic EPON0/1:46',
            'invalid row without a VLAN or interface',
        ]));

        $this->assertCount(3, $rows);
        $this->assertSame(3361, $rows[0]['vlan']);
        $this->assertSame('64:64:4a:d8:7b:13', $rows[0]['mac']);
        $this->assertSame('1', $rows[0]['pon']);
        $this->assertSame('43', $rows[0]['onu']);
        $this->assertSame('1:43', $rows[0]['cli_key']);
        $this->assertSame('64:64:4a:d8:7b:14', $rows[1]['mac']);
        $this->assertSame('64:64:4a:d8:7b:15', $rows[2]['mac']);
    }

    public function test_it_reads_cli_prompts_using_phpseclib_regex_mode(): void
    {
        $ssh = $this->createMock(SSH2::class);
        $ssh->expects($this->once())
            ->method('read')
            ->with('/OLT#\\s*$/', SSH2::READ_REGEX)
            ->willReturn('OLT#');

        $collector = new VsolSshOpmCollector;
        $reader = new ReflectionMethod($collector, 'readRegex');

        $this->assertSame('OLT#', $reader->invoke($collector, $ssh, '/OLT#\\s*$/'));
    }

    public function test_it_extracts_the_last_prompt_line_when_the_olt_echoes_the_enable_command(): void
    {
        $collector = new VsolSshOpmCollector;
        $lastPromptLine = new ReflectionMethod($collector, 'lastPromptLine');

        $this->assertSame('Password:', $lastPromptLine->invoke($collector, "enable\r\nPassword:"));
        $this->assertSame('BT-EPON-OLT#', $lastPromptLine->invoke($collector, "enable\r\nBT-EPON-OLT#"));
    }

}
