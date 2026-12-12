# PHP Monitoring Client

A lightweight PHP client for reporting events (crashes, exceptions, logs) to an
**error monitoring platform**.

[![Packagist Version](https://img.shields.io/packagist/v/1eonardo-dev/monitoring-client.svg)](https://packagist.org/packages/1eonardo-dev/monitoring-client)
[![PHP Version](https://img.shields.io/packagist/php-v/1eonardo-dev/monitoring-client.svg)](https://packagist.org/packages/1eonardo-dev/monitoring-client)
[![License](https://img.shields.io/packagist/l/1eonardo-dev/monitoring-client.svg)](LICENSE)
[![Downloads](https://img.shields.io/packagist/dt/1eonardo-dev/monitoring-client.svg)](https://packagist.org/packages/1eonardo-dev/monitoring-client)

- **No mandatory dependencies** — runs in any PHP 7.4+ project.
- **Never throws** — a network failure is logged via `error_log()` and the
  method returns `false`, so your application never breaks while reporting.
- **Stream-based HTTP transport** — no `curl` required.
- **Optional framework adapters** for Laravel and Yii2.
- **Quiet when unconfigured** — without a URL and API key (a local environment,
  an unset variable) it sends nothing and logs nothing.

> The Laravel/Yii2 adapter classes are only loaded if the corresponding
> framework is installed (lazy autoloading + `suggest` in `composer.json`),
> so they never break plain-PHP projects.

## The two packages

This package targets modern PHP projects. If you still run PHP 5, use the
legacy package instead:

| Package | PHP | Framework adapters | Type hints |
|---|---|---|---|
| `1eonardo-dev/monitoring-client` | 7.4+ | Laravel & Yii2 | Yes |
| [`1eonardo-dev/monitoring-client-legacy`](https://github.com/1eonardo-dev/monitoring-client-legacy) | 5.6+ | None (pure PHP) | No |

## Requirements

- PHP 7.4 or later (tested on 7.4 and 8.0 – 8.5).

## Installation

```bash
composer require 1eonardo-dev/monitoring-client
```

## Quick start

```php
use LeonardoDev\Monitoring\MonitoringClient;

$monitoring = new MonitoringClient(
    'https://monitoring.your-company.com',
    'mp_...',
    'php',
    '1.0.0',
);

try {
    // your code
} catch (\Throwable $e) {
    $monitoring->captureException($e);
}

$monitoring->captureMessage('Something weird happened', 'warning');
```

## API

### `MonitoringClient`

| Method | Description |
|---|---|
| `captureException(\Throwable $e, array $context = [], ?string $level = null): bool` | Report an exception (class, file, line, stack trace and previous exceptions go in the context). |
| `captureMessage(string $message, string $level = 'info', array $context = []): bool` | Report a log message. |
| `captureEvent(Event $event): bool` | Report a custom event. |
| `send(array $data): bool` | Low-level send with a raw payload. |
| `isEnabled(): bool` | `false` when there is no URL/API key or the client was disabled. |
| `groupByOrigin(bool $enabled = true): self` | Opt-in, see [below](#opt-in-options). |
| `defer(bool $enabled = true): self` | Opt-in, see [below](#opt-in-options). |
| `flush(): void` | Send the queued events now (only with `defer()`). |

All `capture*` methods return `true` when the event was accepted, and `false`
when it was not sent (no configuration, network failure or a rejected event).

### What the client takes care of

- **Levels.** The platform's levels are `debug`, `info`, `warning`, `error`,
  `critical` and `performance`; PSR-3 levels and common aliases are mapped for you
  (`notice` → `info`, `warn` → `warning`, `alert`, `emergency` and `fatal` →
  `critical`), in any letter case. A level that is not recognisable is dropped so
  the platform derives it from the event type.
- **Limits.** Over-long values are cut instead of getting the whole event
  rejected: `message` at 20 000 characters, `platform` and `version` at 50,
  `fingerprint` at 191.
- **Invalid UTF-8.** Binary bytes in a message or in the context are substituted
  instead of making `json_encode()` fail and losing the event.
- **Empty messages.** An exception without a message is reported with its class
  name.

### DTOs

- `Event` — value object for the event payload (`type`, `level`, `message`,
  `platform`, `version`, `fingerprint`, `context`).
- `Config` — groups the connection parameters (`baseUrl`, `apiKey`,
  `platform`, `version`, `timeoutSeconds`, `path`, `enabled`, `groupByOrigin`,
  `defer`).

```php
use LeonardoDev\Monitoring\Config;
use LeonardoDev\Monitoring\Event;
use LeonardoDev\Monitoring\MonitoringClient;

$client = MonitoringClient::fromConfig(new Config(
    'https://monitoring.your-company.com',
    'mp_...',
    'php',
    '1.0.0',
));

$client->captureEvent(new Event('custom', 'warning', 'something happened'));
```

`Config::fromArray()` takes the keys `url`, `key`, `platform`, `version`,
`timeout`, `path`, `enabled`, `group_by_origin` and `defer` (booleans may be
strings such as `'false'` or `'1'`).

### Custom endpoint path

By default events are sent to `{baseUrl}/api/v1/events`. You can change the
path via the `path` argument (or the `path` key in `Config::fromArray`):

```php
$monitoring = new MonitoringClient(
    'https://monitoring.your-company.com',
    'mp_...',
    'php',
    '1.0.0',
    2,
    '/api/custom/ingest',
);
```

## Opt-in options

Both are **off by default**, so upgrading never changes how your existing
errors are grouped or when they are sent.

### Group by origin

```php
$monitoring->groupByOrigin();
```

Sends a stable fingerprint for exceptions (class + file + line). Errors whose
message carries ids or numbers (`User 5 not found`, `User 99 not found`) then
land in **one** group instead of one per message. Turning it on changes how
*new* errors are grouped.

### Deferred sending

```php
$monitoring->defer();
```

By default each `capture*()` call waits for the server (up to the timeout, 2
seconds) before your code continues. With `defer()` the events are queued and
sent when the request ends — after releasing the response when PHP-FPM allows
it (`fastcgi_finish_request()`) — so a slow monitoring server never slows down
your users. While deferred, `capture*()` returns `true` once the event is queued
(the real result is not known yet); call `flush()` to send immediately.

## Laravel integration

The package auto-discovers its service provider and facade. Optionally publish
the config:

```bash
php artisan vendor:publish --tag=monitoring-config
```

Add to your `.env`:

```env
MONITORING_URL=https://monitoring.your-company.com
MONITORING_API_KEY=mp_...
```

All the options (with their defaults):

```env
MONITORING_API_PATH=/api/v1/events
MONITORING_ENABLED=true            # false = send nothing (e.g. in local/testing)
MONITORING_TIMEOUT=2               # seconds
MONITORING_VERSION=                # your app version; falls back to config('app.version')
MONITORING_GROUP_BY_ORIGIN=false   # opt-in
MONITORING_DEFER=false             # opt-in
```

Then use the facade:

```php
use LeonardoDev\Monitoring\Laravel\Monitoring;

try {
    // your code
} catch (\Throwable $e) {
    Monitoring::captureException($e);
}
```

To report every unhandled exception automatically:

```php
// Laravel 11+: bootstrap/app.php
use Illuminate\Foundation\Configuration\Exceptions;
use LeonardoDev\Monitoring\Laravel\Monitoring;

->withExceptions(function (Exceptions $exceptions) {
    $exceptions->report(function (\Throwable $e) {
        Monitoring::captureException($e);
    });
})
```

```php
// Laravel 10 and older: app/Exceptions/Handler.php
public function register(): void
{
    $this->reportable(function (\Throwable $e) {
        \LeonardoDev\Monitoring\Laravel\Monitoring::captureException($e);
    });
}
```

## Yii2 integration

```php
'components' => [
    'monitoring' => [
        'class' => \LeonardoDev\Monitoring\Yii2\MonitoringComponent::class,
        'url' => getenv('MONITORING_URL'),
        'apiKey' => getenv('MONITORING_API_KEY'),
        // optional (defaults shown):
        // 'version' => null, 'platform' => 'yii2', 'timeout' => 2,
        // 'path' => '/api/v1/events', 'enabled' => true,
        // 'groupByOrigin' => false, 'defer' => false,
    ],
],

// Usage:
Yii::$app->monitoring->exception($e);
Yii::$app->monitoring->message('Something weird happened', 'warning');
```

## Custom transport

Implement `LeonardoDev\Monitoring\Transport\Transport` to use your own HTTP
client (Guzzle, cURL, etc.):

```php
use LeonardoDev\Monitoring\MonitoringClient;
use LeonardoDev\Monitoring\Transport\Transport;

class GuzzleTransport implements Transport
{
    public function send(string $url, string $body, array $headers): ?array
    {
        // ... return ['status' => int, 'body' => string], or null on failure.
    }
}

$client = new MonitoringClient(
    'https://monitoring.your-company.com',
    'mp_...',
    'php',
    null,
    2,
    '/api/v1/events',
    new GuzzleTransport(),
);
```

If your transport throws, the client catches it and returns `false`.

## Development

```bash
composer install
composer test
```

CI runs the tests on PHP 7.4 and 8.0 – 8.5, plus static analysis (PHPStan) and
code style (PHP CS Fixer, PSR-12). The tests include the default transport against
a real HTTP server (PHP's built-in one) and the Laravel/Yii2 adapters against minimal
stubs (`tests/stubs`).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).
