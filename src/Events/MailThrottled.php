<?php

namespace CwrayTech\MailThrottle\Events;

/**
 * A send had to wait for a free slot before going out.
 */
class MailThrottled
{
    public function __construct(
        public readonly string $limiter,
        public readonly ?string $mailer,
        public readonly int $waitedMs,
    ) {}
}
