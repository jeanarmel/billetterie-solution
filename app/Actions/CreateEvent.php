<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crée un événement en brouillon, avec ses catégories de billets éventuelles.
 */
class CreateEvent
{
    /**
     * @param  array<string, mixed>  $data  données validées
     */
    public function handle(User $organizer, array $data): Event
    {
        return DB::transaction(function () use ($organizer, $data) {
            $categories = $data['ticket_categories'] ?? [];
            unset($data['ticket_categories']);

            $event = $organizer->organizedEvents()->create($data + ['status' => EventStatus::Draft]);
            $event->ticketCategories()->createMany($categories);

            return $event->load(['venue', 'ticketCategories']);
        });
    }
}
