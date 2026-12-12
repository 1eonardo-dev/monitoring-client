# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-11

Backwards compatible: every existing signature and default behaviour is kept. The
two new options are **off by default**.

### Added

- Opt-in `groupByOrigin()` (Config `groupByOrigin`, Laravel `MONITORING_GROUP_BY_ORIGIN`,
  Yii2 `groupByOrigin`): sends a stable fingerprint (exception class + file + line) so
  errors whose message carries ids or numbers land in one group.
- Opt-in `defer()` + `flush()` (Config `defer`, Laravel `MONITORING_DEFER`, Yii2 `defer`):
  queue events and send them when the request ends, after releasing the response with
  `fastcgi_finish_request()` when available.
- `MonitoringClient::isEnabled()` and a Config `enabled` flag (Laravel `MONITORING_ENABLED`,
  Yii2 `enabled`).
- Previous exceptions (`getPrevious()` chain, up to 5) are included in the context of
  `captureException()`.
- PSR-3 levels and aliases are mapped to the platform's levels (`notice` → `info`,
  `warn` → `warning`, `alert`/`emergency`/`fatal` → `critical`), in any letter case.
- Laravel config: `enabled`, `timeout`, `version`, `group_by_origin` and `defer`. Yii2
  component: `platform`, `timeout`, `path`, `enabled`, `groupByOrigin` and `defer`.
- `Accept` and `User-Agent` request headers.
- README: how to report unhandled exceptions in Laravel 11+ and in older versions.
- Tests for `StreamTransport` against a real HTTP server and for the Laravel/Yii2
  adapters (against minimal stubs); CI on PHP 7.4 and 8.0 – 8.6, PHPStan and PHP CS Fixer.

### Fixed

- An event whose message or context had invalid UTF-8 was lost (`json_encode()` failed);
  the bytes are now substituted.
- A message longer than 20 000 characters got the whole event rejected (HTTP 422); it is
  now cut. The same for `platform`, `version` (50) and `fingerprint` (191).
- A level the platform does not accept (`notice`, `emergency`...) got the event rejected;
  PSR-3 levels are mapped and an unknown one is dropped so the platform derives it.
- Without a URL or API key (for example a local environment) every call tried to send
  to a relative URL and wrote to the error log; the client is now silent.
- A custom transport that throws could break the caller; it is caught and the call
  returns `false`.
- An exception with an empty message is reported with its class name.
- Laravel: `config('monitoring.version')` was ignored (only `app.version` was used).
- PHP 8.5: reading `$http_response_header` is deprecated; the response status is now read
  with `fopen()` + `stream_get_meta_data()`, which works the same on every version.

### Changed

- `phpunit/phpunit` constraint also allows `^13.0`.
- `composer.json`: `homepage` and `support` links; `.gitattributes` keeps development
  files out of the Composer dist.
- License holder is now Aldea Global.

## [1.0.0] - 2026-09-20

### Added

- Configurable API path (`path`, default `/api/v1/events`).
- Core `MonitoringClient` speaking the platform's own schema directly
  against `POST /api/v1/events`.
- Stream-based HTTP transport (`StreamTransport`) with a pluggable
  `Transport` interface (no `curl` dependency).
- `Event` and `Config` value objects.
- Laravel adapter: auto-discovered service provider, `Monitoring` facade and
  publishable config (`config/monitoring.php`).
- Yii2 adapter: `MonitoringComponent`.
- Unit test suite (PHPUnit) covering the core client and DTOs.

### Changed

- README examples use positional arguments for PHP 7.4 compatibility.
