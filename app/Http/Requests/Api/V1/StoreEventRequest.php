<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\EventCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', Rule::enum(EventCategory::class)],
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'ticket_categories' => ['sometimes', 'array', 'max:10'],
            'ticket_categories.*.name' => ['required', 'string', 'max:50', 'distinct'],
            'ticket_categories.*.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'ticket_categories.*.quota' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
