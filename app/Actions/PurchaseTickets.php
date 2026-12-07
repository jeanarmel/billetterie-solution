<?php

namespace App\Actions;

use App\Data\PurchaseResult;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Exceptions\NotEnoughSeatsException;
use App\Jobs\GenerateTickets;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Achat de billets : jamais de survente, jamais de double achat pour une même intention.
 */
class PurchaseTickets
{
    /**
     * @param  list<string>  $holders
     */
    public function handle(User $user, int $categoryId, int $quantity, array $holders, string $idempotencyKey, string $fingerprint): PurchaseResult
    {
        if ($existing = $this->findReplay($user, $idempotencyKey, $fingerprint)) {
            return new PurchaseResult($existing, replayed: true);
        }

        try {
            $order = DB::transaction(fn () => $this->purchase($user, $categoryId, $quantity, $holders, $idempotencyKey, $fingerprint));
        } catch (UniqueConstraintViolationException) {
            // Deux requêtes simultanées avec la même clé : la seconde renvoie la commande de la première
            return new PurchaseResult($this->findReplay($user, $idempotencyKey, $fingerprint) ?? throw new \LogicException('Commande introuvable.'), replayed: true);
        }

        return new PurchaseResult($order, replayed: false);
    }

    private function findReplay(User $user, string $key, string $fingerprint): ?Order
    {
        $order = $user->orders()->where('idempotency_key', $key)->first();

        if ($order && $order->request_hash !== $fingerprint) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Cette clé d\'idempotence a déjà servi pour une autre commande.',
            ]);
        }

        return $order;
    }

    /**
     * @param  list<string>  $holders
     */
    private function purchase(User $user, int $categoryId, int $quantity, array $holders, string $key, string $fingerprint): Order
    {
        // Verrou exclusif sur la catégorie jusqu'au commit : les achats concurrents attendent leur tour
        $category = TicketCategory::query()->with('event')->lockForUpdate()->findOrFail($categoryId);

        if ($category->event->status !== EventStatus::Published || $category->event->starts_at->isPast()) {
            throw ValidationException::withMessages([
                'ticket_category_id' => 'Cet événement n\'est pas ouvert à la vente.',
            ]);
        }

        $remaining = $category->quota - $category->tickets()->count();
        if ($remaining < $quantity) {
            throw new NotEnoughSeatsException(max(0, $remaining));
        }

        $order = $user->orders()->create([
            'event_id' => $category->event_id,
            'status' => OrderStatus::Paid,          // paiement simulé dans ce projet
            'total' => number_format((float) $category->price * $quantity, 2, '.', ''),
            'currency' => $category->currency,
            'paid_at' => now(),
            'idempotency_key' => $key,
            'request_hash' => $fingerprint,
        ]);

        $order->tickets()->createMany(array_map(fn (string $holder) => [
            'ticket_category_id' => $category->id,
            'code' => (string) Str::uuid(),
            'holder_name' => $holder,
        ], $holders));

        // Lancé seulement après le commit : le worker trouvera forcément la commande
        GenerateTickets::dispatch($order)->afterCommit();

        return $order;
    }
}
