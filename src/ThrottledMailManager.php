<?php

namespace CwrayTech\MailThrottle;

use CwrayTech\MailThrottle\Transport\ThrottledTransport;
use Illuminate\Mail\MailManager;

/**
 * Drop-in MailManager that wraps each mailer's transport in a
 * ThrottledTransport, so every send path (Mail::send, queued mailables,
 * notifications, Mail::raw, third-party packages) is throttled.
 *
 * Failover / round-robin mailers are not wrapped themselves; each of their
 * underlying mailers is, with that mailer's own limiter.
 */
class ThrottledMailManager extends MailManager
{
    /** Internal config key carrying the mailer name to createSymfonyTransport(). */
    public const MAILER_KEY = '__mail_throttle_mailer';

    protected const COMPOSITE_TRANSPORTS = ['failover', 'roundrobin'];

    /**
     * Swap in for an existing manager, keeping custom transports registered
     * with Mail::extend() before the swap.
     */
    public static function fromManager(MailManager $manager, $app): static
    {
        $instance = new static($app);
        $instance->customCreators = $manager->customCreators;

        return $instance;
    }

    public function createSymfonyTransport(array $config)
    {
        $mailer = $config[self::MAILER_KEY] ?? $config['name'] ?? null;
        unset($config[self::MAILER_KEY]);

        $transport = parent::createSymfonyTransport($config);

        if (in_array($config['transport'] ?? null, self::COMPOSITE_TRANSPORTS, true)
            || $transport instanceof ThrottledTransport) {
            return $transport;
        }

        $throttle = $this->app->make(MailThrottle::class);

        $limiter = $throttle->limiterForMailer($mailer, $config);

        return $limiter
            ? new ThrottledTransport($transport, $throttle, $limiter, $this->app['events'], $mailer)
            : $transport;
    }

    protected function getConfig(string $name)
    {
        $config = parent::getConfig($name);

        return is_array($config) ? [...$config, self::MAILER_KEY => $name] : $config;
    }
}
