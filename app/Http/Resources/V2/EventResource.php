<?php

namespace App\Http\Resources\V2;

use App\Http\Resources\V1\VenueResource;
use App\Models\Event;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'starts_at' => $this->starts_at->toIso8601String(),
            'price_from' => $this->whenHas('ticket_categories_min_price', fn ($min) => $min === null
                ? null
                : Money::toMinor($min, config('api.currency'))),
            'venue' => VenueResource::make($this->whenLoaded('venue')),
            'ticket_categories' => TicketCategoryResource::collection($this->whenLoaded('ticketCategories')),
        ];
    }
}
