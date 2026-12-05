<?php

namespace CwrayTech\MailThrottle;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use CwrayTech\MailThrottle\Events\MailThrottled;
use CwrayTech\MailThrottle\Events\MailThrottleTimedOut;
use CwrayTech\MailThrottle\Exceptions\MailThrottledException;
use CwrayTech\MailThrottle\Exceptions\MailThrottleTimeoutException;
use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\Limiter\RateLimiter;

/**
 * Central service: resolves which limiter a mailer uses and blocks (or
 * throws) until a send slot is reserved.
 */
class MailThrottle
{
    public const STRATEGY_WAIT = 'wait';

    public const STRATEGY_EXCEPTION = 'exception';

    /** @var array<string, LimiterConfig> */
    protected array $limiters = [];

    /** Transports that are never throttled. */
    protected const UNTHROTTLED_TRANSPORTS = ['array', 'log'];

    public function __construct(
        protected RateLimiter $rateLimiter,
        protected Dispatcher $events,
        protected array $config,
    ) {
        $strategy = $this->config['strategy'] ?? self::STRATEGY_WAIT;

        if (! in_array($strategy, [self::STRATEGY_WAIT, self::STRATEGY_EXCEPTION], true)) {
            throw new InvalidArgumentException("Unknown mail throttle strategy [{$strategy}].");
        }
    }

    public function enabled(): bool
    {
        return filter_var($this->config['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The limiter that applies to a mailer, or null if it is not throttled.
     *
     * @param  array  $mailerConfig  The mailer's entry from config/mail.php.
     */
    public function limiterForMailer(?string $mailer, array $mailerConfig = []): ?LimiterConfig
    {
        if (! $this->enabled() || in_array($mailerConfig['transport'] ?? null, self::UNTHROTTLED_TRANSPORTS, true)) {
            return null;
        }

        $map = $this->config['mailers'] ?? [];

        $name = match (true) {
            array_key_exists('throttle', $mailerConfig) => $mailerConfig['throttle'],
            $mailer !== null && array_key_exists($mailer, $map) => $map[$mailer],
            default => $map['*'] ?? null,
        };

        return $name === null || $name === false ? null : $this->limiter($name);
    }

    public function limiter(string $name): LimiterConfig
    {
        if (isset($this->limiters[$name])) {
            return $this->limiters[$name];
        }

        if (! isset($this->config['limiters'][$name])) {
            throw new InvalidArgumentException("Mail throttle limiter [{$name}] is not defined in config/mail-throttle.php.");
        }

        return $this->limiters[$name] = LimiterConfig::fromArray($name, $this->config['limiters'][$name]);
    }

    /**
     * @return array<string, LimiterConfig>
     */
    public function limiters(): array
    {
        foreach (array_keys($this->config['limiters'] ?? []) as $name) {
            $this->limiter($name);
        }

        return $this->limiters;
    }

    /**
     * Reserve a send slot, waiting for one according to the strategy.
     *
     * @throws MailThrottledException
     * @throws MailThrottleTimeoutException
     */
    public function acquire(LimiterConfig $limiter, ?string $mailer = null): void
    {
        $maxWaitMs = (int) (((float) ($this->config['max_wait_seconds'] ?? 30)) * 1000);
        $waited = 0;

        while (($wait = $this->rateLimiter->attempt($limiter)) > 0) {
            if ($this->strategy() === self::STRATEGY_EXCEPTION) {
                throw new MailThrottledException($limiter->name, $mailer, $wait);
            }

            if ($waited + $wait > $maxWaitMs) {
                $this->events->dispatch(new MailThrottleTimedOut($limiter->name, $mailer, $waited, $wait));

                throw new MailThrottleTimeoutException($limiter->name, $mailer, $wait, $waited);
            }

            $sleep = $wait + $this->jitter();
            $this->sleep($sleep);
            $waited += $sleep;
        }

        if ($waited > 0) {
            $this->events->dispatch(new MailThrottled($limiter->name, $mailer, $waited));
        }
    }

    /**
     * Run a callback once a slot is reserved.
     */
    public function throttle(string $limiter, Closure $callback): mixed
    {
        $this->acquire($this->limiter($limiter));

        return $callback();
    }

    public function availableIn(string|LimiterConfig $limiter): int
    {
        return $this->rateLimiter->availableIn($this->resolve($limiter));
    }

    public function usage(string|LimiterConfig $limiter): array
    {
        return $this->rateLimiter->usage($this->resolve($limiter));
    }

    public function clear(string|LimiterConfig $limiter): void
    {
        $this->rateLimiter->clear($this->resolve($limiter));
    }

    public function strategy(): string
    {
        return $this->config['strategy'] ?? self::STRATEGY_WAIT;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    public function rateLimiter(): RateLimiter
    {
        return $this->rateLimiter;
    }

    public function sleep(int $milliseconds): void
    {
        Sleep::for($milliseconds)->milliseconds();
    }

    protected function jitter(): int
    {
        [$min, $max] = array_pad((array) ($this->config['jitter_ms'] ?? [0, 0]), 2, 0);

        return $max > $min ? random_int((int) $min, (int) $max) : (int) $min;
    }

    protected function resolve(string|LimiterConfig $limiter): LimiterConfig
    {
        return $limiter instanceof LimiterConfig ? $limiter : $this->limiter($limiter);
    }
}
