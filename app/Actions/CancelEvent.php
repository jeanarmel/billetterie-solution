<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Jobs\RefundOrder;
use App\Models\Event;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Annule un événement et lance un lot de remboursements, un job par commande payée.
 */
class CancelEvent
{
    public function handle(Event $event): Batch
    {
        return DB::transaction(function () use ($event) {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->status === EventStatus::Cancelled) {
                throw new ApiException(409, 'Conflit', 'Cet événement est déjà annulé.');
            }

            $jobs = $event->orders()
                ->where('status', OrderStatus::Paid)
                ->pluck('id')
                ->map(fn (int $orderId) => new RefundOrder($orderId))
                ->all();

            $eventId = $event->id;
            $batch = Bus::batch($jobs)
                ->name("Annulation de l'événement {$eventId}")
                ->allowFailures()                  // un remboursement en échec ne bloque pas les autres
                ->onQueue('default')
                ->finally(function (Batch $batch) use ($eventId) {
                    Log::info('Remboursements terminés', [
                        'event_id' => $eventId, 'total' => $batch->totalJobs, 'failed' => $batch->failedJobs,
                    ]);
                })
                ->dispatch();

            $event->update(['status' => EventStatus::Cancelled, 'cancellation_batch_id' => $batch->id]);

            return $batch;
        });
    }
}
