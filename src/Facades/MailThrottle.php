<?php

namespace CwrayTech\MailThrottle\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \CwrayTech\MailThrottle\Limiter\LimiterConfig limiter(string $name)
 * @method static array limiters()
 * @method static \CwrayTech\MailThrottle\Limiter\LimiterConfig|null limiterForMailer(?string $mailer, array $mailerConfig = [])
 * @method static void acquire(\CwrayTech\MailThrottle\Limiter\LimiterConfig $limiter, ?string $mailer = null)
 * @method static mixed throttle(string $limiter, \Closure $callback)
 * @method static int availableIn(string|\CwrayTech\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static array usage(string|\CwrayTech\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static void clear(string|\CwrayTech\MailThrottle\Limiter\LimiterConfig $limiter)
 * @method static bool enabled()
 *
 * @see \CwrayTech\MailThrottle\MailThrottle
 */
class MailThrottle extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \CwrayTech\MailThrottle\MailThrottle::class;
    }
}
