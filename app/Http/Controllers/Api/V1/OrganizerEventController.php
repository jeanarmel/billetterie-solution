<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CancelEvent;
use App\Actions\CreateEvent;
use App\Actions\PublishEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEventRequest;
use App\Http\Requests\Api\V1\UpdateEventRequest;
use App\Http\Resources\V1\CancellationResource;
use App\Http\Resources\V1\EventResource;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gestion des événements par leurs organisateurs (jeton avec l'ability events:write).
 */
class OrganizerEventController extends Controller
{
    /**
     * Créer un événement (en brouillon).
     */
    public function store(StoreEventRequest $request, CreateEvent $action): JsonResponse
    {
        Gate::authorize('create', Event::class);

        return EventResource::make($action->handle($request->user(), $request->validated()))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Modifier un de ses événements.
     */
    public function update(UpdateEventRequest $request, Event $event): EventResource
    {
        Gate::authorize('update', $event);

        $event->update($request->validated());

        return EventResource::make($event->load('venue'));
    }

    /**
     * Publier un de ses événements.
     */
    public function publish(Event $event, PublishEvent $action): EventResource
    {
        Gate::authorize('publish', $event);

        return EventResource::make($action->handle($event));
    }

    /**
     * Annuler un de ses événements et rembourser les clients.
     *
     * Répond 202 immédiatement : les remboursements sont traités en arrière-plan, par lot.
     */
    public function cancel(Event $event, CancelEvent $action): JsonResponse
    {
        Gate::authorize('cancel', $event);

        return CancellationResource::make($action->handle($event))->response()->setStatusCode(202);
    }

    /**
     * Suivre l'avancement des remboursements d'un événement annulé.
     */
    public function cancellation(Event $event): CancellationResource
    {
        Gate::authorize('cancel', $event);

        $batch = $event->cancellation_batch_id ? Bus::findBatch($event->cancellation_batch_id) : null;

        return CancellationResource::make($batch ?? throw new NotFoundHttpException);
    }
}
