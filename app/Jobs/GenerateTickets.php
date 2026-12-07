<?php

namespace App\Jobs;

use App\Mail\OrderConfirmed;
use App\Models\Order;
use App\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Génère un PDF par billet (avec QR code), puis envoie l'e-mail de confirmation.
 */
class GenerateTickets implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public Order $order)
    {
        $this->onQueue('tickets');
    }

    /**
     * Secondes d'attente avant chaque nouvel essai.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        $this->order->loadMissing(['user', 'event.venue', 'tickets.ticketCategory']);

        foreach ($this->order->tickets as $ticket) {
            $path = self::pathFor($ticket);

            // Idempotent : un essai précédent a peut-être déjà produit ce PDF
            if (! Storage::disk('tickets')->exists($path)) {
                Storage::disk('tickets')->put($path, $this->renderPdf($ticket));
            }
        }

        Mail::to($this->order->user)->send(new OrderConfirmed($this->order));
    }

    public function failed(?Throwable $exception): void
    {
        // Après le dernier essai : l'équipe est alertée, la commande reste payée et les billets valides
        Log::error('Envoi des billets impossible', [
            'order_id' => $this->order->id,
            'error' => $exception?->getMessage(),
        ]);
    }

    public static function pathFor(Ticket $ticket): string
    {
        return "{$ticket->order_id}/{$ticket->code}.pdf";
    }

    private function renderPdf(Ticket $ticket): string
    {
        // Sortie SVG : ne demande pas l'extension GD, absente de l'image Docker
        $qr = (new QRCode(new QROptions(['outputType' => 'svg', 'outputBase64' => true])))->render($ticket->code);

        return Pdf::loadView('pdf.ticket', [
            'order' => $this->order,
            'ticket' => $ticket,
            'qr' => $qr,
        ])->setPaper('a5')->output();
    }
}
