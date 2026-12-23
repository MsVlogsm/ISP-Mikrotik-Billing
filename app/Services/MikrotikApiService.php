<?php

namespace App\Services;

use Exception;
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Query;

class MikrotikApiService
{
    protected $client;

    public function __construct($host, $port, $username, $password, int $timeout = 5, bool $ssl = false)
    {
        $parameters = [
            'host' => $host,
            'user' => $username,
            'pass' => $password,
            'port' => $port ?? ($ssl ? 8729 : 8728),
            'ssl' => $ssl,
            'timeout' => $timeout,
            'attempts' => 1,
        ];

        try {
            $this->client = new Client(new Config($parameters));
        } catch (Exception $e) {
            // Legacy RouterOS API-SSL without a certificate needs anonymous DH.
            // Retry with OpenSSL security level 0 only for an SSL socket handshake failure.
            $isSslHandshakeFailure = $ssl
                && str_contains(strtolower($e->getMessage()), 'unable to establish socket session');

            if (! $isSslHandshakeFailure) {
                throw new Exception('Failed to connect to MikroTik: '.$e->getMessage(), 0, $e);
            }

            try {
                $parameters['ssl_options'] = array_merge(
                    Config::SSL_OPTIONS,
                    ['ciphers' => 'ADH:ALL@SECLEVEL=0']
                );
                $this->client = new Client(new Config($parameters));
            } catch (Exception $retry) {
                throw new Exception('Failed to connect to MikroTik: '.$retry->getMessage(), 0, $retry);
            }
        }
    }

    /**
     * Execute a MikroTik API command
     *
     * @param  string  $command  The RouterOS command (e.g., '/system/resource/print')
     * @param  array  $params  Optional command parameters
     * @return array|string
     */
    public function executeCommand(string $command, array $params = [], array $filters = [])
    {
        try {
            $query = new Query($command);

            // Add filters (?) first as required by RouterOS API for some commands
            foreach ($filters as $key => $value) {
                $query->where($key, $value);
            }

            // Add parameters (=)
            foreach ($params as $key => $value) {
                $query->equal($key, $value);
            }

            $response = $this->client->query($query)->read();

            return $response;
        } catch (Exception $e) {
            report($e);

            return 'Error: MikroTik API command failed.';
        }
    }

    /**
     * Start a tagged, persistent RouterOS log listener.
     */
    public function startLogListener(string $tag)
    {
        $this->client->query((new Query('/log/listen'))->tag($tag));
        $socket = $this->client->getSocket();

        if (! is_resource($socket)) {
            throw new \RuntimeException('RouterOS listener socket is unavailable.');
        }

        stream_set_blocking($socket, false);
        stream_set_timeout($socket, 0);

        return $socket;
    }

    /**
     * Cancel a tagged listener before closing its API connection.
     */
    public function cancelLogListener(string $tag): void
    {
        $socket = $this->client->getSocket();
        if (! is_resource($socket)) {
            return;
        }

        stream_set_blocking($socket, true);
        $this->client->query(new Query('/cancel', ['=tag='.$tag]));
        fclose($socket);
    }

    /**
     * Read a bounded set of RouterOS menu items in one API request.
     */
    public function executeCommandForIds(string $command, array $ids, string $proplist)
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        try {
            $query = new Query($command);
            foreach ($ids as $id) {
                $query->where('.id', (string) $id);
            }
            if (count($ids) > 1) {
                $query->operations(str_repeat('|', count($ids) - 1));
            }
            $query->equal('.proplist', $proplist);

            return $this->client->query($query)->read();
        } catch (Exception $e) {
            report($e);

            return 'Error: MikroTik API command failed.';
        }
    }
}
