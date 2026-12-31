<?php

namespace Tests\Feature\Network;

use App\Models\StatusCheckTarget;
use App\Services\Network\StatusCheckRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusCheckRunnerTest extends TestCase
{
    use RefreshDatabase;

    private function target(string $type, string $address, array $overrides = []): StatusCheckTarget
    {
        return StatusCheckTarget::query()->create(array_merge([
            'name' => 'Status Check Test',
            'check_type' => $type,
            'target' => $address,
            'interval_seconds' => 300,
            'timeout_ms' => 1500,
            'failure_threshold' => 2,
            'ssl_warning_days' => 7,
            'is_enabled' => true,
            'is_public' => false,
        ], $overrides));
    }

    public function test_http_success_returns_only_a_sanitized_status_payload(): void
    {
        Http::fake([
            'https://probe.example/health' => Http::response('private-response-body', 200),
        ]);

        $result = app(StatusCheckRunner::class)->run(
            $this->target('https', 'https://probe.example/health')
        );

        $this->assertSame('up', $result['status']);
        $this->assertSame(200, $result['http_status']);
        $this->assertArrayNotHasKey('body', $result);
        $this->assertStringNotContainsString('private-response-body', json_encode($result));
    }

    public function test_http_server_error_is_reported_as_down(): void
    {
        Http::fake([
            'https://probe.example/health' => Http::response('internal diagnostic', 503),
        ]);

        $result = app(StatusCheckRunner::class)->run(
            $this->target('https', 'https://probe.example/health')
        );

        $this->assertSame('down', $result['status']);
        $this->assertSame(503, $result['http_status']);
        $this->assertNotSame('internal diagnostic', $result['error_code']);
        $this->assertStringNotContainsString('internal diagnostic', json_encode($result));
    }

    public function test_embedded_url_credentials_are_rejected_without_sending_a_request(): void
    {
        Http::fake();

        $result = app(StatusCheckRunner::class)->run(
            $this->target('https', 'https://operator:secret@probe.example/health')
        );

        $this->assertSame('down', $result['status']);
        $this->assertSame('invalid_target', $result['error_code']);
        Http::assertNothingSent();
        $this->assertStringNotContainsString('secret', json_encode($result));
    }

    public function test_dns_check_resolves_a_local_hostname(): void
    {
        $result = app(StatusCheckRunner::class)->run(
            $this->target('dns', 'localhost')
        );

        $this->assertSame('up', $result['status']);
        $this->assertSame('dns_resolved', $result['metadata']['result']);
    }

    public function test_tcp_check_connects_to_a_listening_local_port(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

        if (! $listener) {
            $this->markTestSkipped('Unable to create a local TCP listener.');
        }

        try {
            $address = stream_socket_get_name($listener, false);
            $port = (int) substr(strrchr($address, ':'), 1);

            $result = app(StatusCheckRunner::class)->run(
                $this->target('tcp', '127.0.0.1', ['port' => $port])
            );

            $this->assertSame('up', $result['status']);
        } finally {
            fclose($listener);
        }
    }
}
