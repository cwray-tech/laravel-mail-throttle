<?php

namespace CwrayTech\MailThrottle\Events;

/**
 * A send gave up waiting for a slot (a MailThrottleTimeoutException follows).
 */
class MailThrottleTimedOut
{
    public function __construct(
        public readonly string $limiter,
        public readonly ?string $mailer,
        public readonly int $waitedMs,
        public readonly int $retryAfterMs,
    ) {}
}
