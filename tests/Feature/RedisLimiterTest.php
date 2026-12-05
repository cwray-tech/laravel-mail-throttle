<?php

use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\Limiter\RateLimiter;
use CwrayTech\MailThrottle\Limiter\RedisSlidingWindowLimiter;
use CwrayTech\MailThrottle\MailThrottle;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;

const TEST_REDIS_PORT = 6390;

function redisAvailable(): bool
{
    if (! extension_loaded('redis')) {
        return false;
    }

    try {
        $client = new \Redis;

        return @$client->connect('127.0.0.1', (int) (getenv('MAIL_THROTTLE_TEST_REDIS_PORT') ?: TEST_REDIS_PORT), 0.2);
    } catch (Throwable) {
        return false;
    }
}

beforeEach(function () {
    if (! redisAvailable()) {
        $this->markTestSkipped('Redis is not running on port '.TEST_REDIS_PORT.' (set MAIL_THROTTLE_TEST_REDIS_PORT).');
    }

    $this->port = (int) (getenv('MAIL_THROTTLE_TEST_REDIS_PORT') ?: TEST_REDIS_PORT);
    $this->prefix = 'mail-throttle-test-'.bin2hex(random_bytes(4));

    config()->set('database.redis.client', 'phpredis');
    config()->set('database.redis.options.prefix', ''); // workers below use a bare client
    config()->set('database.redis.default', ['host' => '127.0.0.1', 'port' => $this->port, 'database' => 0]);
    config()->set('mail-throttle.driver', 'redis');
    config()->set('mail-throttle.prefix', $this->prefix);

    $this->limiter = app(RateLimiter::class);
});

afterEach(function () {
    if (isset($this->prefix)) {
        foreach (Redis::connection()->keys($this->prefix.'*') as $key) {
            Redis::connection()->del($key);
        }
    }
});

it('uses the redis driver', function () {
    expect($this->limiter)->toBeInstanceOf(RedisSlidingWindowLimiter::class);
});

it('reserves slots until a window is full and reports the wait', function () {
    $config = LimiterConfig::fromArray('t', ['per_second' => 2, 'per_minute' => 3]);

    expect($this->limiter->attempt($config))->toBe(0)
        ->and($this->limiter->attempt($config))->toBe(0);

    $wait = $this->limiter->attempt($config);
    expect($wait)->toBeGreaterThan(900)->toBeLessThanOrEqual(1000)
        ->and($this->limiter->availableIn($config))->toBeGreaterThan(0)
        ->and(array_column($this->limiter->usage($config), 'used'))->toBe([2, 2]);

    usleep(($wait + 5) * 1000);

    expect($this->limiter->attempt($config))->toBe(0)
        ->and($this->limiter->attempt($config))->toBeGreaterThan(58_000); // minute window full

    $this->limiter->clear($config);

    expect($this->limiter->availableIn($config))->toBe(0);
});

it('expires its key once every window has passed', function () {
    $config = LimiterConfig::fromArray('ttl', ['per_second' => 5]);
    $this->limiter->attempt($config);

    $ttl = Redis::connection()->pttl("{$this->prefix}:ttl");

    expect($ttl)->toBeGreaterThan(0)->toBeLessThanOrEqual(1000);
});

it('throttles real sends through redis', function () {
    Sleep::fake(false); // real time: Redis uses its own clock

    config()->set('mail-throttle.limiters.resend', ['windows' => [['max' => 2, 'seconds' => 0.3]]]);
    app()->forgetInstance(MailThrottle::class);

    $started = microtime(true);

    for ($i = 0; $i < 5; $i++) {
        Mail::raw("Mail {$i}", fn (Message $m) => $m->to('a@example.com'));
    }

    // 5 sends at 2 per 300ms need at least 2 full windows
    expect(microtime(true) - $started)->toBeGreaterThanOrEqual(0.6)
        ->and($this->transport()->attempts)->toBe(5);
});

it('never exceeds any window when many processes share a limiter', function () {
    $workers = 6;
    $sendsPerWorker = 6;
    $startAt = microtime(true) + 0.5;
    $processes = [];

    foreach (range(1, $workers) as $_) {
        $processes[] = proc_open(
            [PHP_BINARY, __DIR__.'/../Fixtures/concurrency-worker.php', (string) $this->port, $this->prefix, (string) $sendsPerWorker, (string) $startAt],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $outputs[] = $pipes;
    }

    foreach ($processes as $i => $process) {
        $stderr = stream_get_contents($outputs[$i][2]);
        expect(proc_close($process))->toBe(0, $stderr);
    }

    $config = LimiterConfig::fromArray('concurrency', require __DIR__.'/../Fixtures/concurrency-limits.php');
    $scores = array_map('intval', array_values(Redis::connection()->zrange("{$this->prefix}:concurrency", 0, -1, ['withscores' => true])));

    expect($scores)->toHaveCount($workers * $sendsPerWorker);
    assertWithinLimits($scores, $config->windows);
});
