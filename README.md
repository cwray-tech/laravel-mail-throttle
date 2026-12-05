# Laravel Mail Throttle

Keep every email your Laravel app sends under your mail provider's rate limits, such as Resend's
requests-per-second limit, across **all** queues, workers and servers.

- Throttles **everything** that goes through a mailer: `Mail::send`, queued mailables, mail
  notifications, `Mail::raw`, and mail sent by third-party packages. You don't need to change any of
  your classes.
- **Several limits at once:** per second, per minute, per hour, per day, or any custom window. A send
  has to fit all of them.
- **Strict sliding windows** using an atomic Redis Lua script and Redis' own clock. The limits can't
  be exceeded even when many workers hit them at the same moment.
- **One budget per provider account:** several mailers can share a limiter.
- **Optional queue middleware** releases queued mail back onto the queue during long waits, so no
  worker sits asleep.
- **Safety net for provider `429` responses:** the send is retried, using `Retry-After` when the
  provider sends it.

## Installation

```bash
composer require cwray-tech/laravel-mail-throttle
php artisan vendor:publish --tag=mail-throttle-config
```

Requires PHP 8.2+, Laravel 12–13, and Redis (recommended) or any cache store that supports atomic
locks.

## Configuration

`config/mail-throttle.php`:

```php
'limiters' => [
    'resend' => [
        'per_second' => env('MAIL_THROTTLE_PER_SECOND', 2),
        'per_minute' => env('MAIL_THROTTLE_PER_MINUTE'),   // null = no limit
        'per_hour'   => env('MAIL_THROTTLE_PER_HOUR'),
        'per_day'    => env('MAIL_THROTTLE_PER_DAY'),
        'windows'    => [/* ['max' => 10, 'seconds' => 5] */],
    ],
],

// mailer name (config/mail.php) => limiter
'mailers' => [
    'resend' => 'resend',
    // '*' => 'resend',  // every mailer not listed
],
```

Or opt a mailer in from `config/mail.php`. This takes precedence over the map above:

```php
'resend' => ['transport' => 'resend', 'throttle' => 'resend'],
```

Typical `.env`:

```dotenv
MAIL_THROTTLE_PER_SECOND=2
MAIL_THROTTLE_PER_DAY=3000
```

Notes:

- **Failover and round-robin mailers** aren't throttled themselves. Each mailer inside them is
  throttled with its own limiter, so map those mailers.
- **`log` and `array` mailers**, and `Mail::fake()`, are never throttled.
- **Everything that sends mail must share the same store.** Apps that share one provider account
  should also share the same `prefix`, so they share one budget.

## What happens when the limit is reached

| `strategy`       | Behaviour |
|------------------|-----------|
| `wait` (default) | Sleeps until a slot frees up, then sends. Gives up with `MailThrottleTimeoutException` if the wait would go past `max_wait_seconds`. |
| `exception`      | Throws `MailThrottledException` immediately. `$e->retryAfterMs` says when a slot frees up. |

Per-second limits only mean short pauses, so `wait` is usually what you want. With minute, hour or
day limits, waits can get long, so use the queue middleware below.

### Queued mail: release instead of sleeping

```php
use CwrayTech\MailThrottle\Concerns\ThrottlesMail;

class OrderShipped extends Mailable implements ShouldQueue
{
    use Queueable, ThrottlesMail;
}

class InvoicePaid extends Notification implements ShouldQueue
{
    use Queueable, ThrottlesMail; // only applies to the mail channel
}
```

If the next slot is more than `queue.release_when_wait_exceeds` seconds away, the job is released
back onto the queue (with a little random delay) instead of keeping a worker asleep. It is also
released if the transport throws a throttle exception. If your class already has a `middleware()`
method, add `new \CwrayTech\MailThrottle\Queue\ThrottleMail` to it instead.

> Laravel counts each release as an attempt. If you expect long waits, give these jobs a generous
> `$tries` or use `retryUntil()`.

## Provider 429s

The provider may still reject a send, for example because another app uses the same account or
because your plan's limit is lower than you configured. The send is then retried up to
`provider_rate_limit.max_retries` times, waiting for `Retry-After` or `backoff_ms`. A
`ProviderRateLimited` event is dispatched each time. If you see that event regularly, lower your
limits.

Custom detection:

```php
ProviderRateLimitDetector::using(fn (Throwable $e) => $e instanceof MyProviderRateLimit);
```

## Monitoring

```bash
php artisan mail-throttle:status          # usage per window, and when the next slot frees up
php artisan mail-throttle:clear [limiter]
```

Events:

- `MailThrottled` (limiter, mailer, `waitedMs`)
- `MailThrottleTimedOut`
- `ProviderRateLimited`

Facade:

```php
use CwrayTech\MailThrottle\Facades\MailThrottle;

MailThrottle::usage('resend');        // [['window' => Window, 'used' => 1], ...]
MailThrottle::availableIn('resend');  // ms until a slot frees up
MailThrottle::throttle('resend', fn () => $client->batch->send($emails)); // throttle your own API calls
```

## How it works

The package replaces Laravel's `MailManager` with a subclass. That subclass wraps each mailer's
Symfony transport in a `ThrottledTransport`. Before every send, the wrapper reserves a slot by
running one Lua script against a Redis sorted set of send times. The script removes old entries,
counts each window, and either records the send or returns how long until a slot frees up, all in
one atomic step.

Fixed windows (Laravel's `RateLimiter`) can let through twice the limit at a window edge. Symfony's
`setMaxPerSecond()` only limits a single process. Neither prevents a provider from returning 429.

## Testing

```bash
redis-server --port 6390 --daemonize yes   # or set MAIL_THROTTLE_TEST_REDIS_PORT
composer test
```

The Redis tests, including a test with several processes sending at once, are skipped when Redis
isn't reachable.

## License

MIT
