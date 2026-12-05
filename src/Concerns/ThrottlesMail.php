<?php

namespace CwrayTech\MailThrottle\Concerns;

use CwrayTech\MailThrottle\Queue\ThrottleMail;

/**
 * Add to a queued Mailable or Notification so that, when the mail provider's
 * budget is exhausted for a while, the job is released back to the queue
 * instead of blocking a worker.
 *
 * Set `protected ?string $throttleLimiter = 'resend';` to pick a limiter
 * explicitly; otherwise the mailer's configured limiter is used.
 *
 * If your class already defines middleware(), add `new ThrottleMail` to it
 * instead of using this trait.
 */
trait ThrottlesMail
{
    public function middleware($notifiable = null, $channel = null): array
    {
        if ($channel !== null && $channel !== 'mail') {
            return [];
        }

        return [new ThrottleMail(
            $this->throttleLimiter ?? null,
            property_exists($this, 'mailer') ? $this->mailer : null,
        )];
    }
}
