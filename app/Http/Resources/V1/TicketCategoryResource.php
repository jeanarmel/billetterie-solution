<?php

namespace App\Http\Resources\V1;

use App\Models\TicketCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketCategory
 */
class TicketCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price' => $this->price,
            'currency' => $this->currency,
            // tickets_count vient de withCount('tickets') : calculé par la base
            'remaining' => $this->whenCounted('tickets', fn () => max(0, $this->quota - (int) $this->tickets_count)),
        ];
    }
}
