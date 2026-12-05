<?php

namespace CwrayTech\MailThrottle\Events;

use Throwable;

/**
 * The provider rejected a send with "429 Too Many Requests" despite the
 * throttle. Usually means another app shares the account, or the configured
 * limits are higher than the provider's.
 */
class ProviderRateLimited
{
    public function __construct(
        public readonly string $limiter,
        public readonly ?string $mailer,
        public readonly int $attempt,
        public readonly ?int $retryInMs,
        public readonly Throwable $exception,
    ) {}
}
