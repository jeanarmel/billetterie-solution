<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Mail\OrderRefunded;
use App\Models\Order;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Rembourse une commande payée d'un événement annulé, puis prévient le client.
 */
class RefundOrder implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public int $orderId) {}

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $refunded = DB::transaction(function () {
            // Verrou + relecture sur la source : deux exécutions du job ne remboursent pas deux fois
            $order = Order::onWriteConnection()->lockForUpdate()->find($this->orderId);

            if ($order === null || $order->status !== OrderStatus::Paid) {
                return null;   // déjà remboursée, annulée ou supprimée : rien à faire (idempotent)
            }

            // Ici, l'appel au prestataire de paiement (simulé dans ce projet)
            $order->update(['status' => OrderStatus::Refunded]);

            return $order;
        });

        if ($refunded !== null) {
            Mail::to($refunded->user)->send(new OrderRefunded($refunded));
        }
    }
}
