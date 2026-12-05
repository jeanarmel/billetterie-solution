<?php

namespace App\Actions;

use App\Data\EventFilters;
use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Catalogue public : événements publiés et à venir, filtrés et triés.
 */
class ListPublishedEvents
{
    /**
     * @return LengthAwarePaginator<int, Event>
     */
    public function handle(EventFilters $filters = new EventFilters): LengthAwarePaginator
    {
        $sortColumn = match ($filters->sortField()) {
            'price' => 'ticket_categories_min_price',
            default => $filters->sortField(),
        };

        return Event::query()
            ->published()
            ->upcoming()
            ->when($filters->city, fn ($q, string $city) => $q->inCity($city))
            ->when($filters->category, fn ($q, $category) => $q->where('category', $category))
            ->when($filters->startsAfter, fn ($q, $date) => $q->startsAfter($date))
            ->when($filters->startsBefore, fn ($q, $date) => $q->startsBefore($date))
            ->when(
                $filters->priceMax !== null || $filters->available,
                fn ($q) => $q->withCategoryMatching($filters->priceMax, $filters->available),
            )
            ->when($filters->search, fn ($q, string $search) => $q->search($search))
            ->with('venue')
            ->withMin('ticketCategories', 'price')
            ->orderBy($sortColumn, $filters->sortDirection())
            ->orderBy('id')
            ->paginate($filters->perPage)
            ->withQueryString();
    }
}
