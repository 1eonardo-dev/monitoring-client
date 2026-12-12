<?php

namespace LeonardoDev\Monitoring\Tests;

use LeonardoDev\Monitoring\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    public function test_from_array_maps_keys(): void
    {
        $config = Config::fromArray([
            'url' => 'https://monitoring.example',
            'key' => 'mp_test',
            'platform' => 'laravel',
            'version' => '1.2.3',
            'timeout' => 5,
            'path' => '/api/v2/events',
        ]);

        $this->assertSame('https://monitoring.example', $config->baseUrl);
        $this->assertSame('mp_test', $config->apiKey);
        $this->assertSame('laravel', $config->platform);
        $this->assertSame('1.2.3', $config->version);
        $this->assertSame(5, $config->timeoutSeconds);
        $this->assertSame('/api/v2/events', $config->path);
    }

    public function test_from_array_defaults(): void
    {
        $config = Config::fromArray([
            'url' => 'https://monitoring.example',
            'key' => 'mp_test',
        ]);

        $this->assertSame('php', $config->platform);
        $this->assertNull($config->version);
        $this->assertSame(2, $config->timeoutSeconds);
        $this->assertSame('/api/v1/events', $config->path);
    }

    public function test_new_options_default_to_the_previous_behaviour(): void
    {
        $config = Config::fromArray(['url' => 'https://monitoring.example', 'key' => 'mp_test']);

        $this->assertTrue($config->enabled);
        $this->assertFalse($config->groupByOrigin);
        $this->assertFalse($config->defer);
    }

    public function test_booleans_accept_strings_from_the_environment(): void
    {
        $config = Config::fromArray([
            'url' => 'u', 'key' => 'k',
            'enabled' => 'false', 'group_by_origin' => '1', 'defer' => 'true',
        ]);

        $this->assertFalse($config->enabled);
        $this->assertTrue($config->groupByOrigin);
        $this->assertTrue($config->defer);

        // empty or unparseable values fall back to the default
        $fallback = Config::fromArray(['enabled' => '', 'defer' => 'maybe']);
        $this->assertTrue($fallback->enabled);
        $this->assertFalse($fallback->defer);
    }

    public function test_an_empty_version_is_null(): void
    {
        $this->assertNull(Config::fromArray(['version' => ''])->version);
    }
}
