<?php

namespace LeonardoDev\Monitoring\Yii2;

use LeonardoDev\Monitoring\Config;
use LeonardoDev\Monitoring\MonitoringClient;
use Throwable;
use yii\base\Component;

/**
 * Yii2 component for reporting events to an error monitoring platform.
 *
 * Typical configuration (host app's config/web.php):
 *
 *   'components' => [
 *       'monitoring' => [
 *           'class' => \LeonardoDev\Monitoring\Yii2\MonitoringComponent::class,
 *           'url' => getenv('MONITORING_URL'),
 *           'apiKey' => getenv('MONITORING_API_KEY'),
 *           // optional: 'version' => '1.0.0', 'timeout' => 2, 'path' => '/api/v1/events',
 *           //           'enabled' => !YII_DEBUG, 'groupByOrigin' => false, 'defer' => false,
 *       ],
 *   ],
 *
 * Usage: `Yii::$app->monitoring->exception($e);`
 */
class MonitoringComponent extends Component
{
    public string $url = '';

    public string $apiKey = '';

    public ?string $version = null;

    public string $platform = 'yii2';

    public int $timeout = 2;

    public string $path = '/api/v1/events';

    /** Set to `false` to send nothing (for example in development). */
    public bool $enabled = true;

    /** Opt-in: stable fingerprint (class + file + line) so errors group by origin. */
    public bool $groupByOrigin = false;

    /** Opt-in: queue events and send them when the request ends. */
    public bool $defer = false;

    private ?MonitoringClient $client = null;

    /**
     * @param array<string, mixed> $context
     */
    public function exception(Throwable $e, array $context = [], ?string $level = null): bool
    {
        return $this->client()->captureException($e, $context, $level);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function message(string $message, string $level = 'info', array $context = []): bool
    {
        return $this->client()->captureMessage($message, $level, $context);
    }

    private function client(): MonitoringClient
    {
        return $this->client ??= MonitoringClient::fromConfig(new Config(
            $this->url,
            $this->apiKey,
            $this->platform,
            $this->version,
            $this->timeout,
            $this->path,
            $this->enabled,
            $this->groupByOrigin,
            $this->defer
        ));
    }
}
