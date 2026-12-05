<?php

use CwrayTech\MailThrottle\Facades\MailThrottle;

it('shows usage per limiter', function () {
    MailThrottle::acquire(MailThrottle::limiter('resend'));

    $this->artisan('mail-throttle:status', ['limiter' => 'resend'])
        ->expectsTable(['Window', 'Used', 'Limit', 'Remaining'], [
            ['per second', 1, 2, 1],
            ['per minute', 1, 10, 9],
        ])
        ->assertSuccessful();
});

it('clears limiters', function () {
    MailThrottle::acquire(MailThrottle::limiter('resend'));

    $this->artisan('mail-throttle:clear')->assertSuccessful();

    expect(MailThrottle::usage('resend')[0]['used'])->toBe(0);
});
