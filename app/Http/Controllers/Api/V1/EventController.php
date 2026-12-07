<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ListPublishedEvents;
use App\Actions\ShowPublishedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListEventsRequest;
use App\Http\Resources\V1\EventResource;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;

class EventController extends Controller
{
    /**
     * Catalogue des événements publiés et à venir.
     *
     * Filtres combinables (`filter[city]`, `filter[category]`, plage de dates, budget, disponibilité),
     * recherche plein texte `q` et tri `sort` (préfixe `-` pour l'ordre décroissant).
     *
     * @response \Illuminate\Http\Resources\Json\AnonymousResourceCollection<\Illuminate\Pagination\LengthAwarePaginator<EventResource>>
     */
    public function index(ListEventsRequest $request, ListPublishedEvents $action): JsonResponse
    {
        $filters = $request->filters();

        $payload = CatalogCache::list('v1', $filters->cacheKey(), fn () => EventResource::collection(
            $action->handle($filters)->withPath($request->url())->appends($request->except('page'))
        )->response()->getData(true));

        return response()->json($payload);
    }

    /**
     * Détail d'un événement publié, avec ses catégories de billets.
     *
     * @response EventResource
     */
    public function show(int $event, ShowPublishedEvent $action): JsonResponse
    {
        $payload = CatalogCache::detail('v1', $event, fn () => EventResource::make($action->handle($event))
            ->response()->getData(true));

        return response()->json($payload);
    }
}
