<?php

use CwrayTech\MailThrottle\Exceptions\MailThrottledException;
use CwrayTech\MailThrottle\Facades\MailThrottle;
use CwrayTech\MailThrottle\Queue\ThrottleMail;
use CwrayTech\MailThrottle\Tests\Fixtures\InvoicePaid;
use CwrayTech\MailThrottle\Tests\Fixtures\OrderShipped;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function fillMinuteWindow(): void
{
    $limiter = MailThrottle::limiter('resend');

    for ($i = 0; $i < 10; $i++) {
        MailThrottle::acquire($limiter);
    }
}

function fakeJob(): object
{
    return new class(new OrderShipped)
    {
        public ?int $releasedFor = null;

        public function __construct(public OrderShipped $mailable) {}

        public function release($delay = 0): void
        {
            $this->releasedFor = $delay;
        }
    };
}

it('runs the job when the wait is short', function () {
    $job = fakeJob();
    $ran = false;

    (new ThrottleMail)->handle($job, function () use (&$ran) {
        $ran = true;
    });

    expect($ran)->toBeTrue()->and($job->releasedFor)->toBeNull();
});

it('releases the job when the wait is longer than the threshold', function () {
    config()->set('mail-throttle.queue.release_jitter_seconds', 0);
    app()->forgetInstance(CwrayTech\MailThrottle\MailThrottle::class);
    fillMinuteWindow();

    $job = fakeJob();
    $ran = false;

    (new ThrottleMail)->handle($job, function () use (&$ran) {
        $ran = true;
    });

    expect($ran)->toBeFalse()
        ->and($job->releasedFor)->toBeGreaterThan(50)->toBeLessThanOrEqual(60);
});

it('releases the job when the transport throws a throttle exception', function () {
    config()->set('mail-throttle.strategy', 'exception');
    config()->set('mail-throttle.queue.release_jitter_seconds', 0);
    app()->forgetInstance(CwrayTech\MailThrottle\MailThrottle::class);

    $job = fakeJob();

    (new ThrottleMail)->handle($job, fn () => throw new MailThrottledException('resend', 'resend', 1500));

    expect($job->releasedFor)->toBe(2);
});

it('is attached to queued mailables and mail notifications by the trait', function () {
    $mailable = new OrderShipped;
    $notification = new InvoicePaid;

    expect($mailable->middleware())->sequence(fn ($m) => $m->toBeInstanceOf(ThrottleMail::class))
        ->and($notification->middleware(null, 'mail'))->toHaveCount(1)
        ->and($notification->middleware(null, 'database'))->toBeEmpty();

    Queue::fake();
    Mail::to('a@example.com')->queue(new OrderShipped);

    Queue::assertPushed(SendQueuedMailable::class, fn (SendQueuedMailable $job) => count($job->middleware) === 1
        && $job->middleware[0] instanceof ThrottleMail);
});
