<?php

namespace LeonardoDev\Monitoring\Tests;

use LeonardoDev\Monitoring\Config;
use LeonardoDev\Monitoring\Level;
use LeonardoDev\Monitoring\MonitoringClient;
use LeonardoDev\Monitoring\Transport\Transport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Cases that used to lose an event (or log noise) — the platform would reject
 * them or the client never sent them.
 */
class HardeningTest extends TestCase
{
    private function client(FakeTransport $transport, string $url = 'https://monitoring.example', string $key = 'mp_test'): MonitoringClient
    {
        return new MonitoringClient($url, $key, 'php', '1.0.0', 2, '/api/v1/events', $transport);
    }

    public function test_it_is_inert_without_url_or_api_key(): void
    {
        foreach ([['', 'mp_test'], ['https://monitoring.example', ''], ['', '']] as $case) {
            $transport = new FakeTransport();
            $client = $this->client($transport, $case[0], $case[1]);

            $this->assertFalse($client->isEnabled());
            $this->assertFalse($client->captureMessage('x'));
            $this->assertFalse($client->captureException(new RuntimeException('x')));
            $this->assertNull($transport->lastUrl, 'nothing must be sent');
        }
    }

    public function test_it_can_be_disabled_by_configuration(): void
    {
        $transport = new FakeTransport();
        $client = MonitoringClient::fromConfig(
            new Config('https://monitoring.example', 'mp_test', 'php', null, 2, '/api/v1/events', false),
            $transport
        );

        $this->assertFalse($client->isEnabled());
        $this->assertFalse($client->captureMessage('x'));
        $this->assertNull($transport->lastUrl);
    }

    public function test_invalid_utf8_no_longer_loses_the_event(): void
    {
        $transport = new FakeTransport();

        $this->assertTrue($this->client($transport)->captureMessage("binary \xB1\x31 byte", 'info', ['raw' => "\xC3\x28"]));

        $this->assertStringStartsWith('binary ', $transport->lastPayload['message']);
        $this->assertStringEndsWith(' byte', $transport->lastPayload['message']);
        $this->assertArrayHasKey('raw', $transport->lastPayload['context']);
    }

    public function test_unicode_and_slashes_are_sent_as_is(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureMessage('ñandú 日本 /ruta/larga');

        $this->assertSame('ñandú 日本 /ruta/larga', $transport->lastPayload['message']);
    }

    public function test_fields_are_cut_to_what_the_platform_accepts(): void
    {
        $transport = new FakeTransport();
        $client = new MonitoringClient('https://monitoring.example', 'mp_test', str_repeat('p', 80), str_repeat('v', 80), 2, '/api/v1/events', $transport);

        $client->send(['type' => 'log', 'message' => str_repeat('ñ', 25000), 'fingerprint' => str_repeat('f', 300)]);

        $this->assertSame(20000, mb_strlen($transport->lastPayload['message'], 'UTF-8'));
        $this->assertSame(50, strlen($transport->lastPayload['platform']));
        $this->assertSame(50, strlen($transport->lastPayload['version']));
        $this->assertSame(191, strlen($transport->lastPayload['fingerprint']));
    }

    public function test_psr3_levels_are_mapped_to_the_platforms(): void
    {
        $expected = [
            'debug' => 'debug', 'info' => 'info', 'notice' => 'info', 'warning' => 'warning', 'warn' => 'warning',
            'error' => 'error', 'critical' => 'critical', 'alert' => 'critical', 'emergency' => 'critical',
            'fatal' => 'critical', 'performance' => 'performance', 'ERROR' => 'error', ' Notice ' => 'info',
        ];

        foreach ($expected as $given => $sent) {
            $transport = new FakeTransport();
            $this->client($transport)->captureMessage('x', $given);

            $this->assertSame($sent, $transport->lastPayload['level'], "level '{$given}'");
        }
    }

    public function test_an_unknown_level_is_dropped_so_the_platform_derives_it(): void
    {
        $transport = new FakeTransport();

        $this->assertTrue($this->client($transport)->captureMessage('x', 'banana'));
        $this->assertArrayNotHasKey('level', $transport->lastPayload);
    }

    public function test_level_normalize(): void
    {
        $this->assertNull(Level::normalize(null));
        $this->assertNull(Level::normalize(''));
        $this->assertSame('critical', Level::normalize('EMERGENCY'));
    }

    public function test_exception_levels_are_normalized_too(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureException(new RuntimeException('x'), [], 'alert');

        $this->assertSame('critical', $transport->lastPayload['level']);
    }

    public function test_exception_with_an_empty_message_reports_its_class(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureException(new RuntimeException());

        $this->assertSame(RuntimeException::class, $transport->lastPayload['message']);
    }

    public function test_previous_exceptions_are_included(): void
    {
        $transport = new FakeTransport();
        $error = new RuntimeException('outer', 0, new \LogicException('middle', 0, new \InvalidArgumentException('root')));

        $this->client($transport)->captureException($error);

        $previous = $transport->lastPayload['context']['previous'];
        $this->assertCount(2, $previous);
        $this->assertSame(\LogicException::class, $previous[0]['exception']);
        $this->assertSame('middle', $previous[0]['message']);
        $this->assertSame('root', $previous[1]['message']);
    }

    public function test_no_previous_key_without_a_cause(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureException(new RuntimeException('x'));

        $this->assertArrayNotHasKey('previous', $transport->lastPayload['context']);
    }

    public function test_user_context_still_overrides_the_default_keys(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureException(new RuntimeException('x'), ['stack' => 'custom', 'exception' => 'Mine']);

        $this->assertSame('custom', $transport->lastPayload['context']['stack']);
        $this->assertSame('Mine', $transport->lastPayload['context']['exception']);
    }

    public function test_a_transport_that_throws_does_not_break_the_caller(): void
    {
        $transport = new class () implements Transport {
            public function send(string $url, string $body, array $headers): ?array
            {
                throw new RuntimeException('transport exploded');
            }
        };
        $previous = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

        $client = new MonitoringClient('https://monitoring.example', 'mp_test', 'php', null, 2, '/api/v1/events', $transport);

        $this->assertFalse($client->captureMessage('x'));

        ini_set('error_log', (string) $previous);
    }

    public function test_requests_carry_accept_and_user_agent_headers(): void
    {
        $transport = new FakeTransport();

        $this->client($transport)->captureMessage('x');

        $this->assertSame('application/json', $transport->lastHeaders['Accept']);
        $this->assertSame('monitoring-client-php/' . MonitoringClient::VERSION, $transport->lastHeaders['User-Agent']);
        $this->assertSame('application/json', $transport->lastHeaders['Content-Type']);
    }
}
