<?php

namespace CwrayTech\MailThrottle\Tests\Fixtures;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use CwrayTech\MailThrottle\Concerns\ThrottlesMail;

class OrderShipped extends Mailable implements ShouldQueue
{
    use Queueable, ThrottlesMail;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Order shipped');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Your order has shipped.</p>');
    }
}
