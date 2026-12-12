<?php

namespace LeonardoDev\Monitoring\Tests;

use LeonardoDev\Monitoring\Config;
use LeonardoDev\Monitoring\MonitoringClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The two opt-in options: both are off by default (existing behaviour is kept).
 */
class OptInTest extends TestCase
{
    /**
     * @return array{0: MonitoringClient, 1: FakeTransport}
     */
    private function make(): array
    {
        $transport = new FakeTransport();

        return [new MonitoringClient('https://monitoring.example', 'mp_test', 'php', null, 2, '/api/v1/events', $transport), $transport];
    }

    private function boom(string $message): RuntimeException
    {
        return new RuntimeException($message); // same file and line every time
    }

    // ── group by origin ────────────────────────────────────────────────

    public function test_no_fingerprint_is_sent_by_default(): void
    {
        [$client, $transport] = $this->make();

        $client->captureException($this->boom('user 5 not found'));

        $this->assertArrayNotHasKey('fingerprint', $transport->lastPayload);
    }

    public function test_group_by_origin_sends_a_stable_fingerprint(): void
    {
        [$client, $transport] = $this->make();
        $client->groupByOrigin();

        $client->captureException($this->boom('user 5 not found'));
        $first = $transport->lastPayload['fingerprint'];
        $client->captureException($this->boom('user 99 not found'));

        $this->assertMatchesRegularExpression('/^php:[0-9a-f]{32}$/', $first);
        $this->assertSame($first, $transport->lastPayload['fingerprint'], 'same origin, different message');
    }

    public function test_group_by_origin_separates_different_origins(): void
    {
        [$client, $transport] = $this->make();
        $client->groupByOrigin();

        $client->captureException($this->boom('x'));
        $first = $transport->lastPayload['fingerprint'];
        $client->captureException(new \LogicException('x')); // another class and line

        $this->assertNotSame($first, $transport->lastPayload['fingerprint']);
    }

    public function test_group_by_origin_can_be_turned_off_again_and_does_not_touch_messages(): void
    {
        [$client, $transport] = $this->make();

        $client->groupByOrigin()->groupByOrigin(false)->captureMessage('hello');

        $this->assertArrayNotHasKey('fingerprint', $transport->lastPayload);
    }

    public function test_group_by_origin_comes_from_the_config(): void
    {
        $transport = new FakeTransport();
        $client = MonitoringClient::fromConfig(Config::fromArray(['url' => 'https://m.test', 'key' => 'k', 'group_by_origin' => 'true']), $transport);

        $client->captureException($this->boom('x'));

        $this->assertArrayHasKey('fingerprint', $transport->lastPayload);
    }

    // ── defer ──────────────────────────────────────────────────────────

    public function test_events_are_sent_immediately_by_default(): void
    {
        [$client, $transport] = $this->make();

        $client->captureMessage('now');

        $this->assertSame('now', $transport->lastPayload['message']);
    }

    public function test_deferred_events_wait_for_the_flush(): void
    {
        [$client, $transport] = $this->make();
        $client->defer();

        $this->assertTrue($client->captureMessage('later'));
        $this->assertTrue($client->captureMessage('even later'));
        $this->assertNull($transport->lastUrl, 'nothing is sent while deferred');

        $client->flush();

        $this->assertSame('even later', $transport->lastPayload['message']);
        $this->assertCount(2, $transport->sent);
        $this->assertSame('later', json_decode($transport->sent[0][1], true)['message']);
    }

    public function test_flush_does_not_send_twice(): void
    {
        [$client, $transport] = $this->make();
        $client->defer()->captureMessage('once');

        $client->flush();
        $client->flush();

        $this->assertCount(1, $transport->sent);
    }

    public function test_a_disabled_client_queues_nothing(): void
    {
        $transport = new FakeTransport();
        $client = (new MonitoringClient('', '', 'php', null, 2, '/api/v1/events', $transport))->defer();

        $this->assertFalse($client->captureMessage('x'));
        $client->flush();

        $this->assertCount(0, $transport->sent);
    }

    public function test_defer_comes_from_the_config(): void
    {
        $transport = new FakeTransport();
        $client = MonitoringClient::fromConfig(Config::fromArray(['url' => 'https://m.test', 'key' => 'k', 'defer' => '1']), $transport);

        $client->captureMessage('x');

        $this->assertNull($transport->lastUrl);
        $client->flush();
        $this->assertNotNull($transport->lastUrl);
    }
}
