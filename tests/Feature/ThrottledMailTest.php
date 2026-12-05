<?php

use CwrayTech\MailThrottle\Events\MailThrottled;
use CwrayTech\MailThrottle\Events\MailThrottleTimedOut;
use CwrayTech\MailThrottle\Exceptions\MailThrottledException;
use CwrayTech\MailThrottle\Exceptions\MailThrottleTimeoutException;
use CwrayTech\MailThrottle\Facades\MailThrottle;
use CwrayTech\MailThrottle\Tests\Fixtures\InvoicePaid;
use CwrayTech\MailThrottle\Tests\Fixtures\OrderShipped;
use CwrayTech\MailThrottle\Transport\ThrottledTransport;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

function sendRaw(int $times, ?string $mailer = null): void
{
    for ($i = 0; $i < $times; $i++) {
        Mail::mailer($mailer)->raw("Mail {$i}", fn (Message $m) => $m->to("user{$i}@example.com"));
    }
}

it('wraps throttled mailers and leaves others alone', function () {
    expect(Mail::mailer('resend')->getSymfonyTransport())->toBeInstanceOf(ThrottledTransport::class)
        ->and(Mail::mailer('backup')->getSymfonyTransport())->not->toBeInstanceOf(ThrottledTransport::class)
        ->and(Mail::mailer('log')->getSymfonyTransport())->not->toBeInstanceOf(ThrottledTransport::class)
        ->and(Mail::mailer('array')->getSymfonyTransport())->not->toBeInstanceOf(ThrottledTransport::class);
});

it('throttles sync mail to the configured per-second and per-minute limits', function () {
    config()->set('mail-throttle.max_wait_seconds', 120);

    sendRaw(12);

    $sent = $this->transport()->sentAt;

    expect($sent)->toHaveCount(12);
    assertWithinLimits($sent, MailThrottle::limiter('resend')->windows);

    // 10/minute: sends 11 and 12 had to wait for the minute window to slide
    expect(end($sent) - $sent[0])->toBeGreaterThanOrEqual(60_000);
});

it('does not sleep while under the limit', function () {
    sendRaw(2);

    Sleep::assertNeverSlept();
});

it('throttles mailables, queued mailables and notifications through one budget', function () {
    Mail::to('a@example.com')->send(new OrderShipped);
    Mail::to('b@example.com')->queue(new OrderShipped);       // sync queue
    Notification::route('mail', 'c@example.com')->notify(new InvoicePaid);
    Notification::route('mail', 'd@example.com')->notifyNow(new InvoicePaid);
    Mail::mailer('resend_marketing')->raw('promo', fn (Message $m) => $m->to('e@example.com'));

    $sent = $this->transport()->sentAt;

    expect($sent)->toHaveCount(5);
    assertWithinLimits($sent, MailThrottle::limiter('resend')->windows);
    expect(end($sent) - $sent[0])->toBeGreaterThanOrEqual(2000); // 5 sends at 2/s
});

it('throttles the underlying mailers of a failover mailer', function () {
    config()->set('mail-throttle.mailers.backup', 'backup');

    $transport = Mail::mailer('failover')->getSymfonyTransport();

    expect($transport)->not->toBeInstanceOf(ThrottledTransport::class);

    sendRaw(4, 'failover');

    assertWithinLimits($this->transport()->sentAt, MailThrottle::limiter('resend')->windows);
    expect($this->transport()->sentAt)->toHaveCount(4);
});

it('can opt a mailer in from config/mail.php', function () {
    config()->set('mail.mailers.backup.throttle', 'backup');

    sendRaw(3, 'backup');

    $sent = $this->transport('backup')->sentAt;
    expect($sent)->toHaveCount(3);
    assertWithinLimits($sent, MailThrottle::limiter('backup')->windows);
});

it('can throttle every mailer with a wildcard', function () {
    config()->set('mail-throttle.mailers', ['*' => 'backup']);

    expect(Mail::mailer('backup')->getSymfonyTransport())->toBeInstanceOf(ThrottledTransport::class)
        ->and(Mail::mailer('log')->getSymfonyTransport())->not->toBeInstanceOf(ThrottledTransport::class);
});

it('does nothing when disabled', function () {
    config()->set('mail-throttle.enabled', false);

    sendRaw(5);

    expect($this->transport()->sentAt)->toHaveCount(5);
    Sleep::assertNeverSlept();
});

it('dispatches an event when a send had to wait', function () {
    Event::fake([MailThrottled::class]);

    sendRaw(3);

    Event::assertDispatched(MailThrottled::class, fn (MailThrottled $e) => $e->limiter === 'resend'
        && $e->mailer === 'resend'
        && $e->waitedMs === 1000);
});

it('throws immediately with the exception strategy', function () {
    config()->set('mail-throttle.strategy', 'exception');

    sendRaw(3);
})->throws(MailThrottledException::class, 'frees up in 1000 ms');

it('gives up after max_wait_seconds', function () {
    config()->set('mail-throttle.max_wait_seconds', 10);
    Event::fake([MailThrottleTimedOut::class]);

    try {
        sendRaw(11); // the 11th send would wait ~55s for the minute window
        $this->fail('Expected a timeout.');
    } catch (MailThrottleTimeoutException $e) {
        expect($e->retryAfterMs)->toBeGreaterThan(10_000);
    }

    expect($this->transport()->sentAt)->toHaveCount(10);
    Event::assertDispatched(MailThrottleTimedOut::class);
});
