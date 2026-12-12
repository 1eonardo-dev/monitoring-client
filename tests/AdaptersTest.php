<?php

namespace LeonardoDev\Monitoring\Tests;

use ArrayAccess;
use Closure;
use LeonardoDev\Monitoring\Laravel\MonitoringServiceProvider;
use LeonardoDev\Monitoring\MonitoringClient;
use LeonardoDev\Monitoring\Yii2\MonitoringComponent;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Laravel provider and Yii2 component, against the minimal stubs in tests/stubs.
 */
class AdaptersTest extends TestCase
{
    /**
     * @return mixed
     */
    private function privateValue(object $object, string $property)
    {
        $reflection = new ReflectionProperty($object, $property);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }

        return $reflection->getValue($object);
    }

    /**
     * A Laravel-like container: `$app['config']`, `singleton()` and `make()`.
     *
     * @param array<string, mixed> $monitoring
     * @param mixed $appVersion
     */
    private function laravelApp(array $monitoring, $appVersion = null): object
    {
        $config = new class ($monitoring, $appVersion) {
            /** @var array<string, mixed> */
            public $items;

            public function __construct(array $monitoring, $appVersion)
            {
                $this->items = ['monitoring' => $monitoring, 'app.version' => $appVersion];
            }

            public function get($key, $default = null)
            {
                return $this->items[$key] ?? $default;
            }

            public function set($key, $value)
            {
                $this->items[$key] = $value;
            }
        };

        return new class ($config) implements ArrayAccess {
            /** @var object */
            private $config;

            /** @var array<string, Closure> */
            private $bindings = [];

            public function __construct($config)
            {
                $this->config = $config;
            }

            public function singleton(string $abstract, Closure $concrete): void
            {
                $this->bindings[$abstract] = $concrete;
            }

            public function make(string $abstract)
            {
                return ($this->bindings[$abstract])($this);
            }

            public function runningInConsole(): bool
            {
                return false;
            }

            public function offsetExists($offset): bool
            {
                return $offset === 'config';
            }

            #[\ReturnTypeWillChange]
            public function offsetGet($offset)
            {
                return $this->config;
            }

            public function offsetSet($offset, $value): void
            {
            }

            public function offsetUnset($offset): void
            {
            }
        };
    }

    /**
     * @param array<string, mixed> $monitoring
     * @param mixed $appVersion
     */
    private function laravelClient(array $monitoring, $appVersion = null): MonitoringClient
    {
        $app = $this->laravelApp($monitoring, $appVersion);
        (new MonitoringServiceProvider($app))->register();

        return $app->make(MonitoringClient::class);
    }

    public function test_laravel_provider_builds_the_client_from_the_config(): void
    {
        $client = $this->laravelClient(['url' => 'https://monitoring.example', 'key' => 'mp_test']);

        $this->assertInstanceOf(MonitoringClient::class, $client);
        $this->assertTrue($client->isEnabled());
        $this->assertSame('laravel', $this->privateValue($client, 'platform'));
        $this->assertSame(2, $this->privateValue($client, 'timeoutSeconds'));
        $this->assertSame('/api/v1/events', $this->privateValue($client, 'path'));
    }

    public function test_laravel_defaults_keep_the_opt_ins_off(): void
    {
        $client = $this->laravelClient(['url' => 'https://monitoring.example', 'key' => 'mp_test']);

        $this->assertFalse($this->privateValue($client, 'groupByOrigin'));
        $this->assertFalse($this->privateValue($client, 'defer'));
    }

    public function test_laravel_without_url_or_key_is_silent(): void
    {
        $this->assertFalse($this->laravelClient([])->isEnabled());
    }

    public function test_laravel_can_be_disabled_from_the_config(): void
    {
        $client = $this->laravelClient(['url' => 'https://monitoring.example', 'key' => 'mp_test', 'enabled' => 'false']);

        $this->assertFalse($client->isEnabled());
    }

    public function test_laravel_version_prefers_monitoring_version_then_app_version(): void
    {
        $own = $this->laravelClient(['url' => 'u', 'key' => 'k', 'version' => '2.0.0'], '9.9.9');
        $fallback = $this->laravelClient(['url' => 'u', 'key' => 'k', 'version' => ''], '9.9.9');
        $none = $this->laravelClient(['url' => 'u', 'key' => 'k']);

        $this->assertSame('2.0.0', $this->privateValue($own, 'version'));
        $this->assertSame('9.9.9', $this->privateValue($fallback, 'version'));
        $this->assertNull($this->privateValue($none, 'version'));
    }

    public function test_laravel_passes_timeout_and_the_opt_ins(): void
    {
        $client = $this->laravelClient([
            'url' => 'u', 'key' => 'k', 'timeout' => '5', 'group_by_origin' => 'true', 'defer' => 'true',
        ]);

        $this->assertSame(5, $this->privateValue($client, 'timeoutSeconds'));
        $this->assertTrue($this->privateValue($client, 'groupByOrigin'));
        $this->assertTrue($this->privateValue($client, 'defer'));
    }

    public function test_the_published_config_file_exposes_every_option(): void
    {
        $config = require __DIR__ . '/../src/Laravel/config/monitoring.php';

        foreach (['url', 'key', 'path', 'enabled', 'timeout', 'version', 'group_by_origin', 'defer'] as $key) {
            $this->assertArrayHasKey($key, $config);
        }
        $this->assertSame(false, $config['group_by_origin']);
        $this->assertSame(false, $config['defer']);
    }

    public function test_yii2_component_keeps_its_defaults(): void
    {
        $component = new MonitoringComponent();

        $this->assertSame('yii2', $component->platform);
        $this->assertSame(2, $component->timeout);
        $this->assertSame('/api/v1/events', $component->path);
        $this->assertTrue($component->enabled);
        $this->assertFalse($component->groupByOrigin);
        $this->assertFalse($component->defer);
    }

    public function test_yii2_component_without_configuration_is_silent(): void
    {
        $component = new MonitoringComponent();

        $this->assertFalse($component->message('x'));
        $this->assertFalse($component->exception(new \RuntimeException('x')));
    }

    public function test_yii2_component_passes_its_settings_to_the_client(): void
    {
        $component = new MonitoringComponent();
        $component->url = 'https://monitoring.example';
        $component->apiKey = 'mp_test';
        $component->version = '3.1.0';
        $component->timeout = 4;
        $component->path = '/custom';
        $component->defer = true;
        $component->groupByOrigin = true;

        $client = (function () {
            return $this->client();
        })->call($component);

        $this->assertTrue($client->isEnabled());
        $this->assertSame('yii2', $this->privateValue($client, 'platform'));
        $this->assertSame('3.1.0', $this->privateValue($client, 'version'));
        $this->assertSame(4, $this->privateValue($client, 'timeoutSeconds'));
        $this->assertSame('/custom', $this->privateValue($client, 'path'));
        $this->assertTrue($this->privateValue($client, 'defer'));
        $this->assertTrue($this->privateValue($client, 'groupByOrigin'));

        $component->enabled = false;
        $disabled = (function () {
            $this->client = null;

            return $this->client();
        })->call($component);
        $this->assertFalse($disabled->isEnabled());
    }
}
