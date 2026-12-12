<?php

namespace LeonardoDev\Monitoring;

/**
 * Client configuration. Groups the connection parameters that previously
 * lived as separate arguments in the MonitoringClient constructor.
 */
final class Config
{
    /** @var string */
    public $baseUrl;

    /** @var string */
    public $apiKey;

    /** @var string */
    public $platform;

    /** @var string|null */
    public $version;

    /** @var int */
    public $timeoutSeconds;

    /** @var string */
    public $path;

    /**
     * When `false` the client sends nothing (handy to turn it off per environment).
     *
     * @var bool
     */
    public $enabled;

    /**
     * Opt-in. Send a stable fingerprint (exception class + file + line) so errors
     * whose message carries ids or numbers still land in the same group.
     *
     * @var bool
     */
    public $groupByOrigin;

    /**
     * Opt-in. Queue events and send them when the request ends (after the
     * response is released, if PHP-FPM allows it) instead of blocking the request.
     *
     * @var bool
     */
    public $defer;

    public function __construct(
        string $baseUrl,
        string $apiKey,
        string $platform = 'php',
        ?string $version = null,
        int $timeoutSeconds = 2,
        string $path = '/api/v1/events',
        bool $enabled = true,
        bool $groupByOrigin = false,
        bool $defer = false
    ) {
        $this->baseUrl = $baseUrl;
        $this->apiKey = $apiKey;
        $this->platform = $platform;
        $this->version = $version;
        $this->timeoutSeconds = $timeoutSeconds;
        $this->path = $path;
        $this->enabled = $enabled;
        $this->groupByOrigin = $groupByOrigin;
        $this->defer = $defer;
    }

    /**
     * Build the configuration from an associative array (keys: url, key,
     * platform, version, timeout, path, enabled, group_by_origin, defer).
     * Useful for framework adapters; booleans may come as strings (`'false'`, `'0'`).
     *
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            (string) ($config['url'] ?? ''),
            (string) ($config['key'] ?? ''),
            (string) ($config['platform'] ?? 'php'),
            isset($config['version']) && $config['version'] !== '' ? (string) $config['version'] : null,
            isset($config['timeout']) ? (int) $config['timeout'] : 2,
            isset($config['path']) ? (string) $config['path'] : '/api/v1/events',
            self::toBool($config['enabled'] ?? null, true),
            self::toBool($config['group_by_origin'] ?? null, false),
            self::toBool($config['defer'] ?? null, false)
        );
    }

    /**
     * @param mixed $value
     */
    private static function toBool($value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed === null ? $default : $parsed;
    }
}
