<?php

namespace App\Actions;

use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Catalogue public : événements publiés et à venir.
 */
class ListPublishedEvents
{
    /**
     * @return LengthAwarePaginator<int, Event>
     */
    public function handle(int $perPage = 15): LengthAwarePaginator
    {
        return Event::query()
            ->published()
            ->upcoming()
            ->with('venue')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
