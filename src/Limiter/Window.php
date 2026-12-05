<?php

namespace CwrayTech\MailThrottle\Limiter;

use InvalidArgumentException;

/**
 * "At most $max sends in any $milliseconds-long period."
 */
final class Window
{
    public function __construct(
        public readonly int $max,
        public readonly int $milliseconds,
    ) {
        if ($max < 1 || $milliseconds < 1) {
            throw new InvalidArgumentException('A throttle window needs a positive max and length.');
        }
    }

    public function label(): string
    {
        return match ($this->milliseconds) {
            1000 => 'second',
            60_000 => 'minute',
            3_600_000 => 'hour',
            86_400_000 => 'day',
            default => ($this->milliseconds / 1000).'s',
        };
    }
}
