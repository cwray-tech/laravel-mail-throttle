<?php

namespace MailThrottle\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \MailThrottle\Limiter\LimiterConfig limiter(string $name)
 * @method static array limiters()
 * @method static \MailThrottle\Limiter\LimiterConfig|null limiterForMailer(?string $mailer, array $mailerConfig = [])
 * @method static void acquire(\MailThrottle\Limiter\LimiterConfig $limiter, ?string $mailer = null)
 * @method static mixed throttle(string $limiter, \Closure $callback)
 * @method static int availableIn(string|\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static array usage(string|\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static void clear(string|\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static bool enabled()
 *
 * @see \MailThrottle\MailThrottle
 */
class MailThrottle extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \MailThrottle\MailThrottle::class;
    }
}
