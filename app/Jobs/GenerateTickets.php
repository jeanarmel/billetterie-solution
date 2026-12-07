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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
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
        $this->order = $this->loadFromSource();

        // Garde-fou : une commande payée a toujours des billets. Mieux vaut échouer (et réessayer)
        // qu'envoyer un e-mail « Vos 0 billet(s) ».
        if ($this->order->tickets->isEmpty()) {
            throw new RuntimeException("Commande {$this->order->id} sans billet : données pas encore répliquées ?");
        }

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

    /**
     * Le job démarre quelques millisecondes après l'achat : sur un réplica en retard, les billets
     * n'existent pas encore. On lit donc commande ET relations sur la source (lab de réplication, S5).
     */
    private function loadFromSource(): Order
    {
        $connection = DB::connection($this->order->getConnectionName());
        $connection->useWriteConnectionWhenReading();

        try {
            return Order::query()
                ->with(['user', 'event.venue', 'tickets.ticketCategory'])
                ->findOrFail($this->order->id);
        } finally {
            // Le worker traite d'autres jobs ensuite : il doit revenir aux lectures sur le réplica
            $connection->useWriteConnectionWhenReading(false);
        }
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
