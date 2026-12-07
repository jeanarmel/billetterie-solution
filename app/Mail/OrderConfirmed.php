<?php

namespace App\Mail;

use App\Jobs\GenerateTickets;
use App\Models\Order;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderConfirmed extends Mailable
{
    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Vos billets pour {$this->order->event->title}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-confirmed');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->order->tickets
            ->map(fn ($ticket) => Attachment::fromStorageDisk('tickets', GenerateTickets::pathFor($ticket))
                ->as("billet-{$ticket->code}.pdf")
                ->withMime('application/pdf'))
            ->values()
            ->all();
    }
}
