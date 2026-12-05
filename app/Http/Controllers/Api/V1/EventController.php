<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ListPublishedEvents;
use App\Actions\ShowPublishedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListEventsRequest;
use App\Http\Resources\V1\EventResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends Controller
{
    /**
     * Catalogue des événements publiés et à venir.
     *
     * Filtres combinables (`filter[city]`, `filter[category]`, plage de dates, budget, disponibilité),
     * recherche plein texte `q` et tri `sort` (préfixe `-` pour l'ordre décroissant).
     */
    public function index(ListEventsRequest $request, ListPublishedEvents $action): AnonymousResourceCollection
    {
        return EventResource::collection($action->handle($request->filters()));
    }

    /**
     * Détail d'un événement publié, avec ses catégories de billets.
     */
    public function show(int $event, ShowPublishedEvent $action): EventResource
    {
        return EventResource::make($action->handle($event));
    }
}
