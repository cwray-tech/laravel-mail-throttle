<?php

namespace CwrayTech\MailThrottle\Queue;

use Closure;
use CwrayTech\MailThrottle\Exceptions\MailThrottledException;
use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\MailThrottle;
use Illuminate\Mail\SendQueuedMailable;

/**
 * Job middleware for queued mailables and notifications.
 *
 * If the limiter is busy for longer than queue.release_when_wait_exceeds, the
 * job is released back onto the queue instead of keeping the worker asleep.
 * The transport still reserves the actual slot, so nothing is counted twice.
 *
 * Note: Laravel counts a release as an attempt. Give throttled jobs enough
 * $tries, or use retryUntil(), when long waits are expected.
 */
class ThrottleMail
{
    public function __construct(
        protected ?string $limiter = null,
        protected ?string $mailer = null,
    ) {}

    public function handle(object $job, Closure $next): mixed
    {
        $throttle = app(MailThrottle::class);
        $limiter = $this->resolveLimiter($throttle, $job);

        if ($limiter === null) {
            return $next($job);
        }

        $thresholdMs = (int) ($throttle->config('queue.release_when_wait_exceeds', 5) * 1000);
        $wait = $throttle->availableIn($limiter);

        if ($wait > $thresholdMs) {
            return $this->release($job, $throttle, $wait);
        }

        try {
            return $next($job);
        } catch (MailThrottledException $e) {
            // Exception strategy, or the wait timed out: try again later.
            return $this->release($job, $throttle, $e->retryAfterMs);
        }
    }

    protected function release(object $job, MailThrottle $throttle, int $waitMs): mixed
    {
        $jitter = (int) $throttle->config('queue.release_jitter_seconds', 3);

        $job->release((int) ceil($waitMs / 1000) + ($jitter > 0 ? random_int(0, $jitter) : 0));

        return null;
    }

    protected function resolveLimiter(MailThrottle $throttle, object $job): ?LimiterConfig
    {
        if ($this->limiter !== null) {
            return $throttle->enabled() ? $throttle->limiter($this->limiter) : null;
        }

        $mailer = $this->mailer
            ?? ($job instanceof SendQueuedMailable ? ($job->mailable->mailer ?? null) : null)
            ?? config('mail.default');

        return $throttle->limiterForMailer($mailer, (array) config("mail.mailers.{$mailer}", []));
    }
}
