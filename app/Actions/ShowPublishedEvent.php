<?php

namespace App\Actions;

use App\Models\Event;

/**
 * Détail d'un événement publié, avec les places restantes de chaque catégorie.
 */
class ShowPublishedEvent
{
    public function handle(int $eventId): Event
    {
        return Event::query()
            ->published()
            ->with([
                'venue',
                'ticketCategories' => fn ($query) => $query->withCount('tickets')->orderBy('price'),
            ])
            ->withMin('ticketCategories', 'price')
            ->findOrFail($eventId);
    }
}
