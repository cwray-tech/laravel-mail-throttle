<?php

use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\Limiter\SlidingWindow;

beforeEach(function () {
    $this->limiter = LimiterConfig::fromArray('t', ['per_second' => 2, 'per_minute' => 3]);
});

it('allows sends while every window has room', function () {
    expect(SlidingWindow::waitFor([], $this->limiter, 10_000))->toBe(0)
        ->and(SlidingWindow::waitFor([10_000], $this->limiter, 10_000))->toBe(0);
});

it('waits until the blocking send leaves the short window', function () {
    // two sends at 10_000 and 10_400: the third may go at 11_000
    expect(SlidingWindow::waitFor([10_000, 10_400], $this->limiter, 10_500))->toBe(500)
        ->and(SlidingWindow::waitFor([10_000, 10_400], $this->limiter, 11_000))->toBe(0);
});

it('uses the longest wait across windows', function () {
    // minute window is full (3 sends); oldest leaves it at 70_000
    expect(SlidingWindow::waitFor([10_000, 20_000, 30_000], $this->limiter, 31_000))->toBe(39_000);
});

it('prunes sends older than the longest window', function () {
    expect(SlidingWindow::prune([1_000, 60_999, 61_500], $this->limiter, 121_000))->toBe([61_500]);
});
