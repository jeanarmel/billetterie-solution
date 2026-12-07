<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\PurchaseTickets;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    /**
     * Acheter des billets.
     *
     * L'en-tête `Idempotency-Key` (un UUID par intention d'achat) est obligatoire : rejouer la même requête
     * renvoie la même commande, avec l'en-tête `Idempotent-Replayed: true`. 409 si les places manquent.
     */
    public function store(StoreOrderRequest $request, PurchaseTickets $action): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $result = $action->handle(
            $request->user(),
            $request->integer('ticket_category_id'),
            $request->integer('quantity'),
            array_values($request->validated('holders')),
            $request->idempotencyKey(),
            $request->fingerprint(),
        );

        return OrderResource::make($result->order->load('tickets'))
            ->response()
            ->setStatusCode(201)
            ->header('Idempotent-Replayed', $result->replayed ? 'true' : 'false');
    }
}
