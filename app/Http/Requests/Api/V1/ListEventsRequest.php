<?php

namespace App\Http\Requests\Api\V1;

use App\Data\EventFilters;
use App\Enums\EventCategory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListEventsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $sorts = collect(EventFilters::SORTS)->flatMap(fn (string $field) => [$field, "-{$field}"])->all();

        return [
            'filter' => ['sometimes', 'array:city,category,starts_after,starts_before,price_max,available'],
            'filter.city' => ['sometimes', 'string', 'max:100'],
            'filter.category' => ['sometimes', Rule::enum(EventCategory::class)],
            'filter.starts_after' => ['sometimes', 'date'],
            'filter.starts_before' => ['sometimes', 'date', 'after_or_equal:filter.starts_after'],
            'filter.price_max' => ['sometimes', 'integer', 'min:0'],
            'filter.available' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'min:3', 'max:100'],
            'sort' => ['sometimes', Rule::in($sorts)],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): EventFilters
    {
        $date = fn (string $key) => $this->filled($key) ? CarbonImmutable::parse($this->string($key)->value()) : null;

        return new EventFilters(
            city: $this->filled('filter.city') ? $this->string('filter.city')->value() : null,
            category: $this->enum('filter.category', EventCategory::class),
            startsAfter: $date('filter.starts_after'),
            startsBefore: $date('filter.starts_before'),
            priceMax: $this->filled('filter.price_max') ? $this->integer('filter.price_max') : null,
            available: $this->boolean('filter.available'),
            search: $this->filled('q') ? $this->string('q')->value() : null,
            sort: $this->string('sort', 'starts_at')->value(),
            perPage: $this->integer('per_page', 15),
            page: $this->integer('page', 1),
        );
    }
}
