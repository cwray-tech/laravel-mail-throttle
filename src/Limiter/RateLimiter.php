<?php

namespace CwrayTech\MailThrottle\Limiter;

interface RateLimiter
{
    /**
     * Try to reserve a send slot.
     *
     * @return int 0 when a slot was reserved, otherwise the number of
     *             milliseconds until one may be free (nothing is reserved).
     */
    public function attempt(LimiterConfig $limiter): int;

    /**
     * Milliseconds until a slot is free, without reserving one.
     */
    public function availableIn(LimiterConfig $limiter): int;

    /**
     * Sends counted in each window right now.
     *
     * @return array<int, array{window: Window, used: int}>
     */
    public function usage(LimiterConfig $limiter): array;

    /**
     * Forget every recorded send for the limiter.
     */
    public function clear(LimiterConfig $limiter): void;
}
