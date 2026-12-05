<?php

namespace CwrayTech\MailThrottle\Tests\Fixtures;

use Illuminate\Support\Carbon;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Fake provider: records when each message was sent, optionally failing.
 */
class RecordingTransport implements TransportInterface
{
    /** @var list<int> send times in ms (Carbon clock) */
    public array $sentAt = [];

    /** @var list<Throwable> thrown (in order) on the next sends */
    public array $failures = [];

    public int $attempts = 0;

    public function __construct(public string $name = 'recording') {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->attempts++;

        if ($failure = array_shift($this->failures)) {
            throw $failure;
        }

        $this->sentAt[] = (int) Carbon::now()->getPreciseTimestamp(3);

        return new SentMessage($message, $envelope ?? Envelope::create($message));
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
