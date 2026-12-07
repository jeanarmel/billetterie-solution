<?php

namespace App\Http\Resources\V1\Lab;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Billet trouvé au guichet : ce dont le guichetier a besoin, rien de plus.
 *
 * @mixin Ticket
 */
class TicketSearchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'holder_name' => $this->holder_name,
            'scanned_at' => $this->scanned_at?->toIso8601String(),
            'category' => $this->ticketCategory->name,
            'event' => [
                'id' => $this->ticketCategory->event->id,
                'title' => $this->ticketCategory->event->title,
                'starts_at' => $this->ticketCategory->event->starts_at->toIso8601String(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
