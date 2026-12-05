<?php

namespace CwrayTech\MailThrottle;

use CwrayTech\MailThrottle\Limiter\CacheLockLimiter;
use CwrayTech\MailThrottle\Limiter\RateLimiter;
use CwrayTech\MailThrottle\Limiter\RedisSlidingWindowLimiter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class MailThrottleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mail-throttle.php', 'mail-throttle');

        $this->app->singleton(RateLimiter::class, fn (Application $app) => $this->createRateLimiter($app));

        $this->app->singleton(MailThrottle::class, fn (Application $app) => new MailThrottle(
            $app->make(RateLimiter::class),
            $app['events'],
            $app['config']['mail-throttle'],
        ));

        $this->app->extend('mail.manager', function (MailManager $manager, Application $app) {
            return $manager instanceof ThrottledMailManager
                ? $manager
                : ThrottledMailManager::fromManager($manager, $app);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/mail-throttle.php' => config_path('mail-throttle.php'),
            ], 'mail-throttle-config');

            $this->commands([
                Commands\StatusCommand::class,
                Commands\ClearCommand::class,
            ]);
        }
    }

    protected function createRateLimiter(Application $app): RateLimiter
    {
        $config = $app['config']['mail-throttle'];
        $prefix = $config['prefix'] ?? 'mail-throttle';

        return match ($config['driver'] ?? 'redis') {
            'redis' => new RedisSlidingWindowLimiter($app['redis'], $config['redis']['connection'] ?? null, $prefix),
            'cache' => new CacheLockLimiter($app['cache']->store($config['cache']['store'] ?? null), $prefix),
            default => throw new InvalidArgumentException("Unknown mail throttle driver [{$config['driver']}]."),
        };
    }
}
