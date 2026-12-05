<?php

namespace CwrayTech\MailThrottle\Transport;

use Closure;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Throwable;

/**
 * Recognises "429 Too Many Requests" style failures from mail providers.
 *
 * Providers surface rate limiting differently: Symfony HTTP transports carry
 * the response, Laravel's Resend transport passes the status as the code,
 * SES reports "Throttling". The whole exception chain is checked.
 */
class ProviderRateLimitDetector
{
    protected static ?Closure $using = null;

    /**
     * Override detection, e.g. for a custom transport:
     * ProviderRateLimitDetector::using(fn (Throwable $e) => $e instanceof MyRateLimit);
     */
    public static function using(?Closure $callback): void
    {
        static::$using = $callback;
    }

    public function isRateLimited(Throwable $e): bool
    {
        if (static::$using) {
            return (bool) (static::$using)($e);
        }

        foreach ($this->chain($e) as $exception) {
            if ($this->statusCode($exception) === 429 || $exception->getCode() === 429) {
                return true;
            }

            if (preg_match('/\b429\b|too many requests|rate.?limit|throttl/i', $exception->getMessage())) {
                return true;
            }
        }

        return false;
    }

    /**
     * The provider's Retry-After, in milliseconds, when it sent one.
     */
    public function retryAfterMs(Throwable $e): ?int
    {
        foreach ($this->chain($e) as $exception) {
            if (! $exception instanceof HttpTransportException) {
                continue;
            }

            try {
                $value = $exception->getResponse()->getHeaders(false)['retry-after'][0] ?? null;
            } catch (Throwable) {
                continue;
            }

            if ($value === null) {
                continue;
            }

            if (is_numeric($value)) {
                return (int) ceil(((float) $value) * 1000);
            }

            if (($time = strtotime($value)) !== false) {
                return max(0, ($time - time()) * 1000);
            }
        }

        return null;
    }

    protected function statusCode(Throwable $e): ?int
    {
        if ($e instanceof HttpTransportException) {
            try {
                return $e->getResponse()->getStatusCode();
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * @return iterable<Throwable>
     */
    protected function chain(Throwable $e): iterable
    {
        for ($depth = 0; $e && $depth < 10; $depth++, $e = $e->getPrevious()) {
            yield $e;
        }
    }
}
