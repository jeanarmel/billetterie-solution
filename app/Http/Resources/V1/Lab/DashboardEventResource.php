<?php

namespace App\Http\Resources\V1\Lab;

use App\Models\Event;
use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne du tableau de bord organisateur. Attend un événement chargé avec
 * venue, ticketCategories (withCount tickets), tickets_count et orders_sum_total.
 *
 * @mixin Event
 */
class DashboardEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'venue' => $this->venue->name,
            'tickets_sold' => $this->tickets_count,
            // withSum renvoie null sans commande payée ; l'ancien sum() renvoyait 0
            'revenue' => $this->orders_sum_total ?? 0,
            'categories' => $this->ticketCategories->map(fn (TicketCategory $category) => [
                'name' => $category->name,
                'remaining' => $category->quota - $category->tickets_count,
            ]),
        ];
    }
}
