<?php

namespace CwrayTech\MailThrottle\Exceptions;

/**
 * Thrown by the "wait" strategy when no slot frees up within max_wait_seconds.
 */
class MailThrottleTimeoutException extends MailThrottledException
{
    public function __construct(string $limiter, ?string $mailer, int $retryAfterMs, public readonly int $waitedMs)
    {
        parent::__construct($limiter, $mailer, $retryAfterMs, sprintf(
            'Waited %d ms for mail throttle limiter [%s] without getting a slot; the next one frees up in %d ms. '.
            'Raise mail-throttle.max_wait_seconds or use the ThrottleMail queue middleware for long waits.',
            $waitedMs,
            $limiter,
            $retryAfterMs,
        ));
    }
}
