<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderRefunded extends Mailable
{
    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Annulation de {$this->order->event->title} : vous êtes remboursé");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-refunded');
    }
}
