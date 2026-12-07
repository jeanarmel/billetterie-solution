<?php

namespace App\Models;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Support\CatalogCache;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property EventCategory $category
 * @property EventStatus $status
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 */
#[Fillable(['organizer_id', 'venue_id', 'title', 'description', 'category', 'status', 'cancellation_batch_id', 'starts_at', 'ends_at'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /** Toute modification visible au catalogue invalide son cache. */
    protected static function booted(): void
    {
        static::saved(fn () => CatalogCache::flush());
        static::deleted(fn () => CatalogCache::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => EventCategory::class,
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<TicketCategory, $this>
     */
    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasManyThrough<Ticket, TicketCategory, $this>
     */
    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, TicketCategory::class);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', EventStatus::Published);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now());
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function inCity(Builder $query, string $city): void
    {
        $query->whereHas('venue', fn (Builder $venue) => $venue->where('city', $city));
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function startsAfter(Builder $query, \DateTimeInterface $date): void
    {
        $query->where('starts_at', '>=', $date);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function startsBefore(Builder $query, \DateTimeInterface $date): void
    {
        $query->where('starts_at', '<=', $date);
    }

    /**
     * Au moins UNE catégorie qui respecte tous les critères à la fois.
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function withCategoryMatching(Builder $query, ?int $priceMax, bool $available): void
    {
        $query->whereHas('ticketCategories', function (Builder $category) use ($priceMax, $available) {
            $category
                ->when($priceMax !== null, fn (Builder $q) => $q->where('price', '<=', $priceMax))
                ->when($available, fn (Builder $q) => $q->whereRaw(
                    'quota > (select count(*) from tickets where tickets.ticket_category_id = ticket_categories.id)'
                ));
        });
    }

    /**
     * Recherche plein texte (index FULLTEXT sur title, description).
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $terms): void
    {
        $query->whereFullText(['title', 'description'], $terms);
    }
}
