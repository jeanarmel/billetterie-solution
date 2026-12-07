<?php

namespace App\Http\Controllers\Api\V2;

use App\Actions\ListPublishedEvents;
use App\Actions\ShowPublishedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListEventsRequest;
use App\Http\Resources\V2\EventResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * v2 : réutilise la Form Request et les Actions de la v1 ; seule la Resource diffère.
 */
class EventController extends Controller
{
    /**
     * Catalogue des événements (prix en unités mineures).
     */
    public function index(ListEventsRequest $request, ListPublishedEvents $action): AnonymousResourceCollection
    {
        return EventResource::collection($action->handle($request->filters()));
    }

    /**
     * Détail d'un événement (prix en unités mineures).
     */
    public function show(int $event, ShowPublishedEvent $action): EventResource
    {
        return EventResource::make($action->handle($event));
    }
}
