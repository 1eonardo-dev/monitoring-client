<?php

namespace LeonardoDev\Monitoring\Tests;

use LeonardoDev\Monitoring\Config;
use LeonardoDev\Monitoring\MonitoringClient;
use LeonardoDev\Monitoring\Transport\StreamTransport;
use PHPUnit\Framework\TestCase;

/**
 * StreamTransport and the client against a real HTTP server (PHP's built-in one).
 */
class StreamTransportTest extends TestCase
{
    /** @var resource|null */
    private static $process;

    /** @var int */
    private static $port = 0;

    /** @var string */
    private static $out = '';

    public static function setUpBeforeClass(): void
    {
        if (! function_exists('proc_open')) {
            return;
        }

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) stream_socket_get_name($probe, false), (int) strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
        fclose($probe);

        self::$out = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mc-last-request-' . self::$port . '.json';

        $pipes = [];
        self::$process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/fixtures/server.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['MC_OUT' => self::$out])
        );

        // wait until the port answers
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);
            if ($socket) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }

        self::stopServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::stopServer();

        if (self::$out !== '' && is_file(self::$out)) {
            @unlink(self::$out);
        }
    }

    private static function stopServer(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }

        self::$process = null;
    }

    protected function setUp(): void
    {
        if (! is_resource(self::$process)) {
            $this->markTestSkipped('Could not start the PHP built-in web server.');
        }
    }

    private function url(string $path = ''): string
    {
        return 'http://127.0.0.1:' . self::$port . $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function lastRequest(): array
    {
        return json_decode((string) file_get_contents(self::$out), true);
    }

    public function test_it_posts_json_with_the_api_key_and_reads_the_status(): void
    {
        $response = (new StreamTransport(2))->send($this->url('/api/v1/events'), '{"type":"log"}', [
            'Content-Type' => 'application/json',
            'X-API-KEY' => 'mp_real',
        ]);

        $this->assertSame(201, $response['status']);
        $this->assertSame('{"accepted":true}', $response['body']);

        $request = $this->lastRequest();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('/api/v1/events', $request['path']);
        $this->assertSame('{"type":"log"}', $request['body']);
        $this->assertSame('mp_real', $request['headers']['X-API-KEY']);
    }

    public function test_it_returns_the_status_of_error_responses_instead_of_failing(): void
    {
        $transport = new StreamTransport(2);

        $this->assertSame(422, $transport->send($this->url('/unprocessable'), '{}', [])['status']);
        $this->assertSame(500, $transport->send($this->url('/boom'), '{}', [])['status']);
    }

    public function test_it_returns_null_when_nothing_is_listening(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        $this->assertNull((new StreamTransport(1))->send('http://' . $name . '/x', '{}', []));
    }

    public function test_the_client_works_end_to_end_with_the_default_transport(): void
    {
        $client = MonitoringClient::fromConfig(new Config($this->url(), 'mp_e2e', 'php', '9.9.9'));

        $this->assertTrue($client->captureException(new \RuntimeException('real request'), ['k' => 'v']));

        $request = $this->lastRequest();
        $payload = json_decode($request['body'], true);

        $this->assertSame('/api/v1/events', $request['path']);
        $this->assertSame('mp_e2e', $request['headers']['X-API-KEY']);
        $this->assertSame('application/json', $request['headers']['Accept']);
        $this->assertStringStartsWith('monitoring-client-php/', $request['headers']['User-Agent']);
        $this->assertSame('real request', $payload['message']);
        $this->assertSame('9.9.9', $payload['version']);
        $this->assertSame('v', $payload['context']['k']);
        $this->assertArrayHasKey('stack', $payload['context']);
    }

    public function test_the_client_reports_false_on_a_rejected_event(): void
    {
        $previous = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

        $client = new MonitoringClient($this->url(), 'mp_e2e', 'php', null, 2, '/unprocessable');

        $this->assertFalse($client->captureMessage('x'));

        ini_set('error_log', (string) $previous);
    }
}
