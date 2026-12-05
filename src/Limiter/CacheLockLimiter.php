<?php

namespace CwrayTech\MailThrottle\Limiter;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Sliding-window-log limiter on top of any cache store with atomic locks.
 *
 * Slower than the Redis driver (one lock round-trip per send) and relies on
 * the PHP servers' clocks being in sync, but works with database, memcached
 * and dynamodb stores, and with the array store in tests.
 */
class CacheLockLimiter implements RateLimiter
{
    public function __construct(
        protected Repository $cache,
        protected string $prefix = 'mail-throttle',
        protected int $lockSeconds = 5,
    ) {
        if (! $cache->getStore() instanceof LockProvider) {
            throw new InvalidArgumentException('The mail throttle cache store must support atomic locks.');
        }
    }

    public function attempt(LimiterConfig $limiter): int
    {
        return $this->locked($limiter, function () use ($limiter) {
            $now = $this->now();
            $timestamps = SlidingWindow::prune($this->timestamps($limiter), $limiter, $now);
            $wait = SlidingWindow::waitFor($timestamps, $limiter, $now);

            if ($wait === 0) {
                $timestamps[] = $now;
            }

            $this->cache->put(
                $this->key($limiter),
                $timestamps,
                (int) ceil($limiter->longestWindowMs() / 1000) + 1,
            );

            return $wait;
        });
    }

    public function availableIn(LimiterConfig $limiter): int
    {
        $now = $this->now();

        return SlidingWindow::waitFor(
            SlidingWindow::prune($this->timestamps($limiter), $limiter, $now),
            $limiter,
            $now,
        );
    }

    public function usage(LimiterConfig $limiter): array
    {
        $now = $this->now();
        $timestamps = $this->timestamps($limiter);

        return array_map(fn (Window $window) => [
            'window' => $window,
            'used' => count(SlidingWindow::inWindow($timestamps, $window, $now)),
        ], $limiter->windows);
    }

    public function clear(LimiterConfig $limiter): void
    {
        $this->cache->forget($this->key($limiter));
    }

    /**
     * @return list<int>
     */
    protected function timestamps(LimiterConfig $limiter): array
    {
        return array_values((array) $this->cache->get($this->key($limiter), []));
    }

    protected function locked(LimiterConfig $limiter, callable $callback): int
    {
        /** @var LockProvider $store */
        $store = $this->cache->getStore();

        return $store->lock($this->key($limiter).':lock', $this->lockSeconds)
            ->block($this->lockSeconds, $callback);
    }

    protected function key(LimiterConfig $limiter): string
    {
        return "{$this->prefix}:{$limiter->name}";
    }

    protected function now(): int
    {
        return (int) Carbon::now()->getPreciseTimestamp(3);
    }
}
