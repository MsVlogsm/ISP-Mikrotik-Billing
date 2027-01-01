<?php

namespace Tests\Unit;

use App\Services\Olt\SnmpReadOnlyClient;
use Tests\TestCase;

class SnmpReadOnlyClientTest extends TestCase
{
    public function test_it_opens_snmp_v1_and_v2c_sessions_with_the_community(): void
    {
        foreach (['1', '2C'] as $version) {
            $calls = [];
            $session = new class($calls)
            {
                public array $calls = [];

                public function __construct(array &$calls)
                {
                    $this->calls = &$calls;
                }

                public function close(): void {}
            };

            $client = new SnmpReadOnlyClient(function (...$arguments) use (&$calls, $session) {
                $calls['factory'] = $arguments;

                return $session;
            });

            $this->assertTrue($client->open('192.0.2.10:161', $version, 'readonly-community', [], 1000000, 1));
            $this->assertSame($version, $calls['factory'][0]);
            $this->assertSame('192.0.2.10:161', $calls['factory'][1]);
            $this->assertSame('readonly-community', $calls['factory'][2]);
            $client->close();
        }
    }

    public function test_it_configures_snmp_v3_authentication_and_privacy_security(): void
    {
        $securityCalls = [];
        $session = new class($securityCalls)
        {
            public function __construct(private array &$calls) {}

            public function setSecurity(...$arguments): bool
            {
                $this->calls[] = $arguments;

                return true;
            }

            public function close(): void {}
        };

        $client = new SnmpReadOnlyClient(fn () => $session);

        $this->assertTrue($client->open('192.0.2.10:161', '3', 'olt-reader', [
            'security_level' => 'authPriv',
            'auth_protocol' => 'SHA256',
            'auth_passphrase' => 'auth-secret',
            'privacy_protocol' => 'AES',
            'privacy_passphrase' => 'privacy-secret',
            'context_name' => 'xlink',
        ], 1000000, 1));

        $this->assertSame([[
            'authPriv',
            'SHA256',
            'auth-secret',
            'AES',
            'privacy-secret',
            'xlink',
        ]], $securityCalls);
    }

    public function test_it_accepts_snmp_v3_no_auth_no_priv_without_passphrases(): void
    {
        $securityCalls = [];
        $session = new class($securityCalls)
        {
            public function __construct(private array &$calls) {}

            public function setSecurity(...$arguments): bool
            {
                $this->calls[] = $arguments;

                return true;
            }

            public function close(): void {}
        };

        $client = new SnmpReadOnlyClient(fn () => $session);

        $this->assertTrue($client->open('192.0.2.10:161', '3', 'olt-reader', [
            'security_level' => 'noAuthNoPriv',
        ], 1000000, 1));
        $this->assertSame([['noAuthNoPriv', '', '', '', '', '']], $securityCalls);
    }

    public function test_it_sets_numeric_oid_output_for_native_session_walk_keys_when_supported(): void
    {
        if (! defined('SNMP_OID_OUTPUT_NUMERIC')) {
            define('SNMP_OID_OUTPUT_NUMERIC', 4);
        }

        $session = new class
        {
            public int $oid_output_format = 0;

            public function close(): void {}
        };

        $client = new SnmpReadOnlyClient(fn () => $session);
        $this->assertTrue($client->open('192.0.2.10:161', '2C', 'readonly-community', [], 1000000, 1));
        $this->assertSame(SNMP_OID_OUTPUT_NUMERIC, $session->oid_output_format);
    }

    public function test_it_rejects_snmp_v3_authentication_without_a_valid_auth_protocol_and_passphrase(): void
    {
        $factoryCalled = false;
        $client = new SnmpReadOnlyClient(function () use (&$factoryCalled) {
            $factoryCalled = true;

            return new \stdClass;
        });

        $this->assertFalse($client->open('192.0.2.10:161', '3', 'olt-reader', [
            'security_level' => 'authNoPriv',
            'auth_protocol' => 'INVALID',
        ], 1000000, 1));
        $this->assertFalse($factoryCalled);
    }

    public function test_it_rejects_snmp_v3_auth_priv_without_privacy_credentials(): void
    {
        $factoryCalled = false;
        $client = new SnmpReadOnlyClient(function () use (&$factoryCalled) {
            $factoryCalled = true;

            return new \stdClass;
        });

        $this->assertFalse($client->open('192.0.2.10:161', '3', 'olt-reader', [
            'security_level' => 'authPriv',
            'auth_protocol' => 'SHA',
            'auth_passphrase' => 'auth-secret',
            'privacy_protocol' => 'AES',
        ], 1000000, 1));
        $this->assertFalse($factoryCalled);
    }

    public function test_it_delegates_get_and_walk_to_fresh_sessions_and_closes_each_session(): void
    {
        $sessions = [];
        $sessionFactory = function () use (&$sessions): object {
            $session = new class
            {
                public array $closed = [];
                public array $walkCalls = [];

                public function get(string $oid): string
                {
                    return 'STRING: Generic OLT';
                }

                public function walk(string $oid, bool $suffixAsKey = false, int $maxRepetitions = -1, int $nonRepeaters = -1): array
                {
                    $this->walkCalls[] = [$oid, $suffixAsKey, $maxRepetitions, $nonRepeaters];

                    return [$oid.'.1' => 'INTEGER: 1'];
                }

                public function close(): void
                {
                    $this->closed[] = true;
                }
            };

            $sessions[] = $session;

            return $session;
        };

        $client = new SnmpReadOnlyClient($sessionFactory);
        $this->assertTrue($client->open('192.0.2.10:161', '2C', 'readonly-community', [], 1000000, 1));
        $this->assertSame('STRING: Generic OLT', $client->get('1.3.6.1.2.1.1.1.0'));
        $this->assertSame(['1.3.6.1.2.1.2.2.1.2.1' => 'INTEGER: 1'], $client->walk('1.3.6.1.2.1.2.2.1.2'));
        $client->close();
        $this->assertCount(2, $sessions);
        $this->assertSame([true], $sessions[0]->closed);
        $this->assertSame([true], $sessions[1]->closed);
    }

    public function test_it_uses_bounded_getbulk_repetitions_when_requested(): void
    {
        $session = new class
        {
            public array $walkCalls = [];

            public function walk(string $oid, bool $suffixAsKey = false, int $maxRepetitions = -1, int $nonRepeaters = -1): array
            {
                $this->walkCalls[] = [$oid, $suffixAsKey, $maxRepetitions, $nonRepeaters];

                return [$oid.'.113' => 'INTEGER: -226'];
            }

            public function close(): void {}
        };

        $client = new SnmpReadOnlyClient(fn () => $session);
        $this->assertTrue($client->open('192.0.2.10:161', '2C', 'readonly-community', [], 1000000, 1));

        $this->assertSame(
            ['1.3.6.1.4.1.3320.101.10.5.1.5.113' => 'INTEGER: -226'],
            $client->walk('1.3.6.1.4.1.3320.101.10.5.1.5', 5)
        );
        $this->assertSame([['1.3.6.1.4.1.3320.101.10.5.1.5', false, 5, 0]], $session->walkCalls);
    }

    public function test_default_session_factory_reports_missing_native_snmp_extension(): void
    {
        if (extension_loaded('snmp')) {
            $this->markTestSkipped('The native SNMP extension is installed.');
        }

        $client = new SnmpReadOnlyClient;

        $this->assertFalse($client->open('192.0.2.10:161', '2C', 'readonly-community', [], 1000000, 1));
        $this->assertNotEmpty($client->error());
    }
}
