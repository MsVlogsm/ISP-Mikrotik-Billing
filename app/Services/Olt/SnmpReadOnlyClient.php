<?php

namespace App\Services\Olt;

use Closure;
use RuntimeException;
use Throwable;

class SnmpReadOnlyClient
{
    private Closure $sessionFactory;

    private ?object $session = null;

    private ?string $lastError = null;

    private ?array $sessionConfig = null;

    public function __construct(?Closure $sessionFactory = null)
    {
        $this->sessionFactory = $sessionFactory ?? function (
            string $version,
            string $host,
            string $credential,
            int $timeout,
            int $retries
        ): object {
            if (! class_exists(\SNMP::class)) {
                throw new RuntimeException('PHP SNMP extension is not installed.');
            }

            $nativeVersion = match ($version) {
                '1' => \SNMP::VERSION_1,
                '2C' => \SNMP::VERSION_2C,
                '3' => \SNMP::VERSION_3,
            };

            return new \SNMP($nativeVersion, $host, $credential, $timeout, $retries);
        };
    }

    public function open(
        string $host,
        string $version,
        string $credential,
        array $security,
        int $timeout,
        int $retries
    ): bool {
        $this->close();
        $this->lastError = null;

        $version = strtoupper(trim($version));
        if (! in_array($version, ['1', '2C', '3'], true)) {
            return $this->fail('Unsupported SNMP version.');
        }

        if (trim($host) === '' || trim($credential) === '') {
            return $this->fail($version === '3'
                ? 'SNMPv3 security name is not configured.'
                : 'SNMP community is not configured.');
        }

        if ($version === '3' && ! $this->validV3Security($security)) {
            return false;
        }

        $config = [
            'version' => $version,
            'host' => trim($host),
            'credential' => $credential,
            'security' => $security,
            'timeout' => max(100000, $timeout),
            'retries' => max(0, $retries),
        ];

        if (! $this->createSession($config)) {
            return false;
        }

        $this->sessionConfig = $config;

        return true;
    }

    public function get(string $oid): mixed
    {
        if (! $this->ensureSession() || ! method_exists($this->session, 'get')) {
            $this->lastError ??= 'No SNMP session is open.';

            return false;
        }

        try {
            return $this->session->get($oid);
        } catch (Throwable $exception) {
            $this->lastError = $exception->getMessage();

            return false;
        } finally {
            $this->releaseSession();
        }
    }

    public function walk(string $oid, ?int $maxRepetitions = null): array|false
    {
        if (! $this->ensureSession() || ! method_exists($this->session, 'walk')) {
            $this->lastError ??= 'No SNMP session is open.';

            return false;
        }

        try {
            $result = $maxRepetitions === null || ($this->sessionConfig['version'] ?? null) === '1'
                ? $this->session->walk($oid)
                : $this->session->walk($oid, false, max(1, min(25, $maxRepetitions)));

            return is_array($result) ? $result : false;
        } catch (Throwable $exception) {
            $this->lastError = $exception->getMessage();

            return false;
        } finally {
            $this->releaseSession();
        }
    }

    public function close(): void
    {
        $this->releaseSession();
        $this->sessionConfig = null;
    }

    public function error(): ?string
    {
        return $this->lastError;
    }

    private function ensureSession(): bool
    {
        if ($this->session) {
            return true;
        }

        return $this->sessionConfig !== null && $this->createSession($this->sessionConfig);
    }

    private function createSession(array $config): bool
    {
        try {
            $session = ($this->sessionFactory)(
                $config['version'],
                $config['host'],
                $config['credential'],
                $config['timeout'],
                $config['retries']
            );

            if (! is_object($session)) {
                return $this->fail('Unable to create an SNMP session.');
            }

            $this->session = $session;

            if (property_exists($session, 'oid_output_format') && defined('SNMP_OID_OUTPUT_NUMERIC')) {
                $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
            }

            if ($config['version'] === '3') {
                if (! method_exists($session, 'setSecurity')) {
                    $this->releaseSession();

                    return $this->fail('The SNMP session does not support SNMPv3 security configuration.');
                }

                $security = $config['security'];
                $securityConfigured = $session->setSecurity(
                    $security['security_level'],
                    $security['auth_protocol'] ?? '',
                    $security['auth_passphrase'] ?? '',
                    $security['privacy_protocol'] ?? '',
                    $security['privacy_passphrase'] ?? '',
                    $security['context_name'] ?? ''
                );

                if ($securityConfigured !== true) {
                    $this->releaseSession();

                    return $this->fail('Unable to configure SNMPv3 security.');
                }
            }

            return true;
        } catch (Throwable $exception) {
            $this->releaseSession();

            return $this->fail($exception->getMessage());
        }
    }

    private function releaseSession(): void
    {
        if ($this->session && method_exists($this->session, 'close')) {
            try {
                $this->session->close();
            } catch (Throwable $exception) {
                $this->lastError = $exception->getMessage();
            }
        }

        $this->session = null;
    }

    private function validV3Security(array $security): bool
    {
        $level = $security['security_level'] ?? null;
        if (! in_array($level, ['noAuthNoPriv', 'authNoPriv', 'authPriv'], true)) {
            return $this->fail('Unsupported SNMPv3 security level.');
        }

        if ($level === 'noAuthNoPriv') {
            return true;
        }

        $authProtocol = strtoupper((string) ($security['auth_protocol'] ?? ''));
        $authPassphrase = (string) ($security['auth_passphrase'] ?? '');
        if (! in_array($authProtocol, ['MD5', 'SHA', 'SHA256', 'SHA512'], true) || $authPassphrase === '') {
            return $this->fail('SNMPv3 authentication protocol and passphrase are required.');
        }

        if ($level === 'authPriv') {
            $privacyProtocol = strtoupper((string) ($security['privacy_protocol'] ?? ''));
            $privacyPassphrase = (string) ($security['privacy_passphrase'] ?? '');
            if (! in_array($privacyProtocol, ['DES', 'AES', 'AES192', 'AES256'], true) || $privacyPassphrase === '') {
                return $this->fail('SNMPv3 privacy protocol and passphrase are required.');
            }
        }

        return true;
    }

    private function fail(string $message): false
    {
        $this->lastError = $message;

        return false;
    }
}
