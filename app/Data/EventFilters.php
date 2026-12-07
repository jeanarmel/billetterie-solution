<?php

namespace App\Data;

use App\Enums\EventCategory;
use Carbon\CarbonImmutable;

/**
 * Critères du catalogue, validés et typés. L'action ne voit jamais la Request.
 */
final readonly class EventFilters
{
    public const SORTS = ['starts_at', 'title', 'price'];

    public function __construct(
        public ?string $city = null,
        public ?EventCategory $category = null,
        public ?CarbonImmutable $startsAfter = null,
        public ?CarbonImmutable $startsBefore = null,
        public ?int $priceMax = null,
        public bool $available = false,
        public ?string $search = null,
        public string $sort = 'starts_at',
        public int $perPage = 15,
        public int $page = 1,
    ) {}

    /**
     * Clé de cache stable : mêmes critères = même clé, quel que soit l'ordre des paramètres de l'URL.
     */
    public function cacheKey(): string
    {
        return md5(json_encode([
            $this->city, $this->category?->value, $this->startsAfter?->toIso8601String(),
            $this->startsBefore?->toIso8601String(), $this->priceMax, $this->available,
            $this->search, $this->sort, $this->perPage, $this->page,
        ], JSON_THROW_ON_ERROR));
    }

    public function sortField(): string
    {
        return ltrim($this->sort, '-');
    }

    public function sortDirection(): string
    {
        return str_starts_with($this->sort, '-') ? 'desc' : 'asc';
    }
}
