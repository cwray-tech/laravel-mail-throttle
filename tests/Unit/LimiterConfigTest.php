<?php

use CwrayTech\MailThrottle\Limiter\LimiterConfig;

it('builds windows from shorthands, sorted shortest first', function () {
    $limiter = LimiterConfig::fromArray('resend', [
        'per_day' => 1000,
        'per_second' => '2', // env() values arrive as strings
        'per_minute' => null,
        'per_hour' => '',
        'windows' => [['max' => 10, 'seconds' => 5]],
    ]);

    expect(array_map(fn ($w) => [$w->max, $w->milliseconds], $limiter->windows))
        ->toBe([[2, 1000], [10, 5000], [1000, 86_400_000]])
        ->and($limiter->longestWindowMs())->toBe(86_400_000);
});

it('rejects a limiter without limits', function () {
    LimiterConfig::fromArray('empty', ['per_second' => null]);
})->throws(InvalidArgumentException::class, 'has no limits');

it('rejects invalid limits', function (mixed $value) {
    LimiterConfig::fromArray('bad', ['per_second' => $value]);
})->with([0, -1, 'abc'])->throws(InvalidArgumentException::class);
