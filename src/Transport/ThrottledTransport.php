<?php

namespace CwrayTech\MailThrottle\Transport;

use CwrayTech\MailThrottle\Events\ProviderRateLimited;
use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\MailThrottle;
use Illuminate\Contracts\Events\Dispatcher;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Wraps a real transport (Resend, SES, SMTP, ...) and reserves a slot from
 * the shared limiter before every send.
 */
class ThrottledTransport implements TransportInterface
{
    public function __construct(
        protected TransportInterface $transport,
        protected MailThrottle $throttle,
        protected LimiterConfig $limiter,
        protected Dispatcher $events,
        protected ?string $mailer = null,
        protected ?ProviderRateLimitDetector $detector = null,
    ) {
        $this->detector ??= new ProviderRateLimitDetector;
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $retry = (bool) $this->throttle->config('provider_rate_limit.retry', true);
        $maxRetries = (int) $this->throttle->config('provider_rate_limit.max_retries', 3);
        $attempt = 0;

        while (true) {
            $this->throttle->acquire($this->limiter, $this->mailer);

            try {
                return $this->transport->send($message, $envelope);
            } catch (TransportExceptionInterface $e) {
                if (! $this->detector->isRateLimited($e)) {
                    throw $e;
                }

                $attempt++;
                $retryIn = $this->detector->retryAfterMs($e);

                $this->events->dispatch(new ProviderRateLimited($this->limiter->name, $this->mailer, $attempt, $retryIn, $e));

                if (! $retry || $attempt > $maxRetries) {
                    throw $e;
                }

                $this->throttle->sleep($retryIn ?? $this->backoff($attempt));
            }
        }
    }

    public function getTransport(): TransportInterface
    {
        return $this->transport;
    }

    public function getLimiter(): LimiterConfig
    {
        return $this->limiter;
    }

    public function __toString(): string
    {
        return (string) $this->transport;
    }

    protected function backoff(int $attempt): int
    {
        $backoff = array_values((array) $this->throttle->config('provider_rate_limit.backoff_ms', [1000]));

        return (int) ($backoff[min($attempt, count($backoff)) - 1] ?? 1000);
    }
}
