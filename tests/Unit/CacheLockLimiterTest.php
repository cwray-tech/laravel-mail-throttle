<?php

use CwrayTech\MailThrottle\Limiter\CacheLockLimiter;
use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-01-01 00:00:00'));
    $this->rateLimiter = new CacheLockLimiter(new Repository(new ArrayStore));
    $this->limiter = LimiterConfig::fromArray('t', ['per_second' => 2, 'per_minute' => 3]);
});

afterEach(fn () => Carbon::setTestNow());

it('reserves slots until a window is full', function () {
    expect($this->rateLimiter->attempt($this->limiter))->toBe(0)
        ->and($this->rateLimiter->attempt($this->limiter))->toBe(0)
        ->and($this->rateLimiter->attempt($this->limiter))->toBe(1000)
        ->and($this->rateLimiter->availableIn($this->limiter))->toBe(1000);

    Carbon::setTestNow(now()->addSecond());

    expect($this->rateLimiter->attempt($this->limiter))->toBe(0)
        // minute window now full: first send leaves it 59s from now
        ->and($this->rateLimiter->attempt($this->limiter))->toBe(59_000);
});

it('does not reserve a slot when checking availability', function () {
    $this->rateLimiter->availableIn($this->limiter);
    $this->rateLimiter->availableIn($this->limiter);

    expect($this->rateLimiter->usage($this->limiter)[0]['used'])->toBe(0);
});

it('reports usage per window and can be cleared', function () {
    $this->rateLimiter->attempt($this->limiter);
    Carbon::setTestNow(now()->addSeconds(2));
    $this->rateLimiter->attempt($this->limiter);

    expect(array_column($this->rateLimiter->usage($this->limiter), 'used'))->toBe([1, 2]);

    $this->rateLimiter->clear($this->limiter);

    expect(array_column($this->rateLimiter->usage($this->limiter), 'used'))->toBe([0, 0]);
});
