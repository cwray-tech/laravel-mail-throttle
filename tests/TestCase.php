<?php

namespace CwrayTech\MailThrottle\Tests;

use CwrayTech\MailThrottle\MailThrottleServiceProvider;
use CwrayTech\MailThrottle\Tests\Fixtures\RecordingTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var array<string, RecordingTransport> */
    protected array $transports = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00.000'));
        Sleep::fake(syncWithCarbon: true);

        Mail::extend('recording', function (array $config) {
            return $this->transports[$config['provider'] ?? 'primary'] ??= new RecordingTransport($config['provider'] ?? 'primary');
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Sleep::fake(false);

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [MailThrottleServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');

        $app['config']->set('mail.default', 'resend');
        $app['config']->set('mail.from', ['address' => 'app@example.com', 'name' => 'App']);
        $app['config']->set('mail.mailers', [
            'resend' => ['transport' => 'recording', 'provider' => 'primary'],
            'resend_marketing' => ['transport' => 'recording', 'provider' => 'primary'],
            'backup' => ['transport' => 'recording', 'provider' => 'backup'],
            'failover' => ['transport' => 'failover', 'mailers' => ['resend', 'backup']],
            'log' => ['transport' => 'log'],
            'array' => ['transport' => 'array'],
        ]);

        $app['config']->set('mail-throttle.driver', 'cache');
        $app['config']->set('mail-throttle.jitter_ms', [0, 0]);
        $app['config']->set('mail-throttle.mailers', [
            'resend' => 'resend',
            'resend_marketing' => 'resend',
        ]);
        $app['config']->set('mail-throttle.limiters', [
            'resend' => ['per_second' => 2, 'per_minute' => 10],
            'backup' => ['per_second' => 1],
        ]);
    }

    protected function transport(string $provider = 'primary'): RecordingTransport
    {
        return $this->transports[$provider] ??= new RecordingTransport($provider);
    }
}
