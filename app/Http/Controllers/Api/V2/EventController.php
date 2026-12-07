<?php

namespace App\Http\Controllers\Api\V2;

use App\Actions\ListPublishedEvents;
use App\Actions\ShowPublishedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListEventsRequest;
use App\Http\Resources\V2\EventResource;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;

/**
 * v2 : réutilise la Form Request et les Actions de la v1 ; seule la Resource diffère.
 */
class EventController extends Controller
{
    /**
     * Catalogue des événements (prix en unités mineures).
     *
     * @response \Illuminate\Http\Resources\Json\AnonymousResourceCollection<\Illuminate\Pagination\LengthAwarePaginator<EventResource>>
     */
    public function index(ListEventsRequest $request, ListPublishedEvents $action): JsonResponse
    {
        $filters = $request->filters();

        $payload = CatalogCache::list('v2', $filters->cacheKey(), fn () => EventResource::collection(
            $action->handle($filters)->withPath($request->url())->appends($request->except('page'))
        )->response()->getData(true));

        return response()->json($payload);
    }

    /**
     * Détail d'un événement (prix en unités mineures).
     *
     * @response EventResource
     */
    public function show(int $event, ShowPublishedEvent $action): JsonResponse
    {
        $payload = CatalogCache::detail('v2', $event, fn () => EventResource::make($action->handle($event))
            ->response()->getData(true));

        return response()->json($payload);
    }
}
