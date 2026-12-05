<?php

namespace CwrayTech\MailThrottle\Exceptions;

use RuntimeException;

/**
 * Thrown by the "exception" strategy when no send slot is free.
 */
class MailThrottledException extends RuntimeException
{
    public function __construct(
        public readonly string $limiter,
        public readonly ?string $mailer,
        public readonly int $retryAfterMs,
        string $message = '',
    ) {
        parent::__construct($message ?: sprintf(
            'Mail throttle limiter [%s] is full; a slot frees up in %d ms.',
            $limiter,
            $retryAfterMs,
        ));
    }

    public function retryAfterSeconds(): int
    {
        return (int) ceil($this->retryAfterMs / 1000);
    }
}
