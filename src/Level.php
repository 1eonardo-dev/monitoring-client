<?php

namespace LeonardoDev\Monitoring;

/**
 * Event levels. The monitoring server works with six (`debug`, `info`,
 * `warning`, `error`, `critical`, `performance`) but also understands the PSR-3
 * ones; this class maps any of them (in any letter case) to the platform's own
 * level, so a `notice` or an `emergency` never gets an event rejected.
 *
 * @internal
 */
final class Level
{
    private const CANONICAL = ['debug', 'info', 'warning', 'error', 'critical', 'performance'];

    private const ALIASES = [
        'notice' => 'info',
        'warn' => 'warning',
        'fatal' => 'critical',
        'alert' => 'critical',
        'emergency' => 'critical',
    ];

    /**
     * The platform level for `$level`, or `null` when it is not recognisable
     * (the platform then derives it from the event type).
     */
    public static function normalize(?string $level): ?string
    {
        if ($level === null) {
            return null;
        }

        $level = strtolower(trim($level));

        if (isset(self::ALIASES[$level])) {
            return self::ALIASES[$level];
        }

        return in_array($level, self::CANONICAL, true) ? $level : null;
    }
}
