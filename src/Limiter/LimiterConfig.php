<?php

namespace CwrayTech\MailThrottle\Limiter;

use InvalidArgumentException;

/**
 * One rate-limit budget (usually one provider account) and its windows.
 */
final class LimiterConfig
{
    private const SHORTHANDS = [
        'per_second' => 1,
        'per_minute' => 60,
        'per_hour' => 3600,
        'per_day' => 86400,
    ];

    /**
     * @param  list<Window>  $windows  Sorted by window length, shortest first.
     */
    public function __construct(
        public readonly string $name,
        public readonly array $windows,
    ) {
        if ($windows === []) {
            throw new InvalidArgumentException("Mail throttle limiter [{$name}] has no limits configured.");
        }
    }

    public static function fromArray(string $name, array $config): self
    {
        $windows = [];

        foreach (self::SHORTHANDS as $key => $seconds) {
            if (self::filled($config[$key] ?? null)) {
                $windows[] = new Window(self::toInt($config[$key], "{$name}.{$key}"), $seconds * 1000);
            }
        }

        foreach ($config['windows'] ?? [] as $i => $window) {
            if (! isset($window['max'], $window['seconds'])) {
                throw new InvalidArgumentException("Mail throttle limiter [{$name}] window #{$i} needs 'max' and 'seconds'.");
            }

            $windows[] = new Window(
                self::toInt($window['max'], "{$name}.windows.{$i}.max"),
                (int) round(((float) $window['seconds']) * 1000),
            );
        }

        usort($windows, fn (Window $a, Window $b) => $a->milliseconds <=> $b->milliseconds);

        return new self($name, $windows);
    }

    public function longestWindowMs(): int
    {
        return $this->windows[array_key_last($this->windows)]->milliseconds;
    }

    private static function filled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== false;
    }

    private static function toInt(mixed $value, string $key): int
    {
        if (! is_numeric($value) || (int) $value < 1) {
            throw new InvalidArgumentException("Mail throttle limit [{$key}] must be a positive integer.");
        }

        return (int) $value;
    }
}
