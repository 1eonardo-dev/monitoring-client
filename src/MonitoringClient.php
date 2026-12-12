<?php

namespace LeonardoDev\Monitoring;

use LeonardoDev\Monitoring\Transport\StreamTransport;
use LeonardoDev\Monitoring\Transport\Transport;
use Throwable;

/**
 * Generic PHP client for an error monitoring platform. Speaks the platform's
 * own schema directly against `POST /api/v1/events`.
 *
 * Never throws exceptions: a failure to report an error must not produce
 * a new error in the host application.
 */
class MonitoringClient
{
    public const VERSION = '1.1.0';

    /** Limits enforced by the platform: longer values would get the event rejected (HTTP 422). */
    private const MAX_MESSAGE = 20000;
    private const MAX_SHORT = 50;
    private const MAX_FINGERPRINT = 191;
    private const MAX_PREVIOUS = 5;

    /** Invalid UTF-8 is substituted (not fatal) so a binary byte in a message never loses the event. */
    private const JSON_FLAGS = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** @var Transport */
    private $transport;

    /** @var string */
    private $baseUrl;

    /** @var string */
    private $apiKey;

    /** @var string */
    private $platform;

    /** @var string|null */
    private $version;

    /** @var int */
    private $timeoutSeconds;

    /** @var string */
    private $path;

    /** @var bool */
    private $enabled = true;

    /** @var bool */
    private $groupByOrigin = false;

    /** @var bool */
    private $defer = false;

    /** @var array<int, array{0: string, 1: string, 2: array<string, string>}> */
    private $queue = [];

    /** @var bool */
    private $shutdownRegistered = false;

    public function __construct(
        string $baseUrl,
        string $apiKey,
        string $platform = 'php',
        ?string $version = null,
        int $timeoutSeconds = 2,
        string $path = '/api/v1/events',
        ?Transport $transport = null
    ) {
        $this->baseUrl = $baseUrl;
        $this->apiKey = $apiKey;
        $this->platform = $platform;
        $this->version = $version;
        $this->timeoutSeconds = $timeoutSeconds;
        $this->path = $path;
        $this->transport = $transport ?? new StreamTransport($this->timeoutSeconds);
    }

    public static function fromConfig(Config $config, ?Transport $transport = null): self
    {
        $client = new self(
            $config->baseUrl,
            $config->apiKey,
            $config->platform,
            $config->version,
            $config->timeoutSeconds,
            $config->path,
            $transport
        );

        $client->enabled = $config->enabled;
        $client->groupByOrigin = $config->groupByOrigin;
        $client->defer = $config->defer;

        return $client;
    }

    /**
     * `false` when the client has no URL or API key (or was disabled): it then
     * sends nothing and logs nothing, so an unconfigured environment stays quiet.
     */
    public function isEnabled(): bool
    {
        return $this->enabled && $this->baseUrl !== '' && $this->apiKey !== '';
    }

    /**
     * Opt-in (off by default). Send a stable fingerprint for exceptions (class +
     * file + line) so errors whose message carries ids or numbers still land in
     * the same group. Turning it on changes how new errors are grouped.
     */
    public function groupByOrigin(bool $enabled = true): self
    {
        $this->groupByOrigin = $enabled;

        return $this;
    }

    /**
     * Opt-in (off by default). Queue events and send them when the request ends
     * (after releasing the response when PHP-FPM allows it) instead of blocking
     * the request for up to the timeout. While deferred, `capture*()` / `send()`
     * return `true` once the event is queued: the real result is not known yet.
     */
    public function defer(bool $enabled = true): self
    {
        $this->defer = $enabled;

        return $this;
    }

    /**
     * Sends the queued events now (only relevant with `defer()`; it also runs
     * by itself at the end of the request).
     */
    public function flush(): void
    {
        $queue = $this->queue;
        $this->queue = [];

        foreach ($queue as $item) {
            $this->deliver($item[0], $item[1], $item[2]);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function captureException(Throwable $e, array $context = [], ?string $level = null): bool
    {
        $message = $e->getMessage();

        return $this->captureEvent(new Event(
            'exception',
            $level ?? 'error',
            $message !== '' ? $message : get_class($e),
            null,
            null,
            $this->groupByOrigin ? self::originFingerprint($e) : null,
            array_merge(self::exceptionContext($e), $context)
        ));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function captureMessage(string $message, string $level = 'info', array $context = []): bool
    {
        return $this->captureEvent(new Event(
            'log',
            $level,
            $message,
            null,
            null,
            null,
            $context
        ));
    }

    public function captureEvent(Event $event): bool
    {
        return $this->send($event->toArray());
    }

    /**
     * Low-level send for cases that do not fit into captureException/
     * captureMessage/captureEvent — `$data` follows the API schema
     * (`type`, `level`, `message`, `fingerprint`, `context`, ...).
     *
     * @param array<string, mixed> $data
     */
    public function send(array $data): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        $body = json_encode($this->preparePayload($data), self::JSON_FLAGS);

        if ($body === false) {
            error_log('[MonitoringClient] failed to serialize the payload to JSON.');

            return false;
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'monitoring-client-php/' . self::VERSION,
            'X-API-KEY' => $this->apiKey,
        ];

        if ($this->defer) {
            $this->queue[] = [$this->endpoint(), $body, $headers];
            $this->registerShutdown();

            return true;
        }

        return $this->deliver($this->endpoint(), $body, $headers);
    }

    /**
     * Adds the client's platform/version and brings the payload within what the
     * platform accepts: a PSR-3 level becomes its platform level (an unknown one
     * is dropped so the platform derives it from the type) and over-long fields
     * are cut instead of getting the whole event rejected.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function preparePayload(array $data): array
    {
        $payload = array_filter(array_merge([
            'platform' => $this->platform,
            'version' => $this->version,
        ], $data), static function ($value) {
            return $value !== null && $value !== [];
        });

        if (isset($payload['level'])) {
            $level = Level::normalize((string) $payload['level']);

            if ($level === null) {
                unset($payload['level']);
            } else {
                $payload['level'] = $level;
            }
        }

        foreach (['platform' => self::MAX_SHORT, 'version' => self::MAX_SHORT, 'message' => self::MAX_MESSAGE, 'fingerprint' => self::MAX_FINGERPRINT] as $field => $max) {
            if (isset($payload[$field])) {
                $payload[$field] = self::cut((string) $payload[$field], $max);
            }
        }

        return $payload;
    }

    /**
     * @param array<string, string> $headers
     */
    private function deliver(string $url, string $body, array $headers): bool
    {
        try {
            $response = $this->transport->send($url, $body, $headers);
        } catch (Throwable $e) {
            error_log('[MonitoringClient] the transport failed: ' . $e->getMessage());

            return false;
        }

        if ($response === null) {
            error_log('[MonitoringClient] request failed (timeout or connection refused).');

            return false;
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            error_log("[MonitoringClient] unexpected response: HTTP {$response['status']}.");

            return false;
        }

        return true;
    }

    private function registerShutdown(): void
    {
        if ($this->shutdownRegistered) {
            return;
        }

        $this->shutdownRegistered = true;

        register_shutdown_function(function () {
            // release the visitor first: PHP-FPM keeps the worker, not the connection
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            $this->flush();
        });
    }

    private function endpoint(): string
    {
        return rtrim($this->baseUrl, '/') . '/' . ltrim($this->path, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private static function exceptionContext(Throwable $e): array
    {
        $context = [
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'stack' => $e->getTraceAsString(),
        ];

        $previous = [];
        for ($cause = $e->getPrevious(); $cause !== null && count($previous) < self::MAX_PREVIOUS; $cause = $cause->getPrevious()) {
            $previous[] = [
                'exception' => get_class($cause),
                'message' => $cause->getMessage(),
                'file' => $cause->getFile(),
                'line' => $cause->getLine(),
            ];
        }

        if ($previous !== []) {
            $context['previous'] = $previous;
        }

        return $context;
    }

    private static function originFingerprint(Throwable $e): string
    {
        return 'php:' . substr(hash('sha256', get_class($e) . '|' . basename($e->getFile()) . '|' . $e->getLine()), 0, 32);
    }

    private static function cut(string $value, int $max): string
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8') > $max ? mb_substr($value, 0, $max, 'UTF-8') : $value;
        }

        return strlen($value) > $max ? substr($value, 0, $max) : $value;
    }
}
