<?php

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use CwrayTech\MailThrottle\Events\ProviderRateLimited;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\Exception\TransportException;

function rateLimitedHttpException(?string $retryAfter = null): HttpTransportException
{
    $client = new MockHttpClient(new MockResponse('{"message":"Too many requests"}', [
        'http_code' => 429,
        'response_headers' => $retryAfter ? ['retry-after' => $retryAfter] : [],
    ]));

    return new HttpTransportException('Unable to send email', $client->request('POST', 'https://api.example.com/emails'));
}

it('retries after a provider 429 using Retry-After', function () {
    Event::fake([ProviderRateLimited::class]);
    $this->transport()->failures = [rateLimitedHttpException('3')];

    Mail::raw('hi', fn (Message $m) => $m->to('a@example.com'));

    expect($this->transport()->attempts)->toBe(2)
        ->and($this->transport()->sentAt)->toHaveCount(1);
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalMilliseconds === 3000, 1);
    Event::assertDispatched(ProviderRateLimited::class, fn ($e) => $e->retryInMs === 3000 && $e->attempt === 1);
})->skip(! class_exists(MockHttpClient::class), 'symfony/http-client not installed');

it('recognises the status code Laravel\'s Resend transport passes through', function () {
    $this->transport()->failures = [
        new TransportException('Request to the Resend API failed. Reason: Too many requests.', 429),
        new TransportException('Request to the Resend API failed. Reason: Too many requests.', 429),
    ];

    Mail::raw('hi', fn (Message $m) => $m->to('a@example.com'));

    expect($this->transport()->attempts)->toBe(3);
    Sleep::assertSequence([Sleep::for(1000)->milliseconds(), Sleep::for(2000)->milliseconds()]);
});

it('gives up after max_retries', function () {
    config()->set('mail-throttle.provider_rate_limit.max_retries', 1);
    $this->transport()->failures = array_fill(0, 3, new TransportException('rate limit exceeded', 429));

    expect(fn () => Mail::raw('hi', fn (Message $m) => $m->to('a@example.com')))
        ->toThrow(TransportException::class);

    expect($this->transport()->attempts)->toBe(2);
});

it('rethrows other transport errors without retrying', function () {
    $this->transport()->failures = [new TransportException('Invalid API key', 401)];

    expect(fn () => Mail::raw('hi', fn (Message $m) => $m->to('a@example.com')))
        ->toThrow(TransportException::class, 'Invalid API key');

    expect($this->transport()->attempts)->toBe(1);
});
