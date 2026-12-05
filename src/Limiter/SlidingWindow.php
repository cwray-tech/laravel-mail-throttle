<?php

namespace CwrayTech\MailThrottle\Limiter;

/**
 * Pure sliding-window-log maths, shared by the PHP-side limiters.
 * (RedisSlidingWindowLimiter implements the same rules in Lua.)
 *
 * A send recorded at time T occupies a window of length W during [T, T + W).
 */
final class SlidingWindow
{
    /**
     * Drop timestamps that no longer fall inside any window.
     *
     * @param  list<int>  $timestamps  Milliseconds, ascending.
     * @return list<int>
     */
    public static function prune(array $timestamps, LimiterConfig $limiter, int $now): array
    {
        $cutoff = $now - $limiter->longestWindowMs();

        return array_values(array_filter($timestamps, fn (int $t) => $t > $cutoff));
    }

    /**
     * Milliseconds until one more send fits every window (0 = fits now).
     *
     * @param  list<int>  $timestamps  Milliseconds, ascending, already pruned.
     */
    public static function waitFor(array $timestamps, LimiterConfig $limiter, int $now): int
    {
        $wait = 0;

        foreach ($limiter->windows as $window) {
            $inWindow = self::inWindow($timestamps, $window, $now);
            $count = count($inWindow);

            if ($count >= $window->max) {
                // This many of the oldest entries must expire before one more fits.
                $blocking = $inWindow[$count - $window->max];
                $wait = max($wait, $blocking + $window->milliseconds - $now);
            }
        }

        return $wait;
    }

    /**
     * @param  list<int>  $timestamps
     * @return list<int>
     */
    public static function inWindow(array $timestamps, Window $window, int $now): array
    {
        $start = $now - $window->milliseconds;

        return array_values(array_filter($timestamps, fn (int $t) => $t > $start));
    }
}
