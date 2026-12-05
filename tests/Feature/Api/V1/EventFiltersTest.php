<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\Venue;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

function ids(string $query): array
{
    return collect(getJson("/api/v1/events?{$query}")->assertOk()->json('data'))->pluck('id')->all();
}

function soldOut(TicketCategory $category): void
{
    $order = Order::factory()->paid()->create(['event_id' => $category->event_id]);
    Ticket::factory()->count($category->quota)->for($order)->for($category)->create();
}

it('filtre par ville, catégorie et dates', function () {
    $abidjan = Venue::factory()->create(['city' => 'Abidjan']);
    $bouake = Venue::factory()->create(['city' => 'Bouaké']);

    $match = Event::factory()->published()->for($abidjan)->create(['category' => 'concert', 'starts_at' => now()->addDays(10)]);
    Event::factory()->published()->for($bouake)->create(['category' => 'concert', 'starts_at' => now()->addDays(10)]);
    Event::factory()->published()->for($abidjan)->create(['category' => 'sport', 'starts_at' => now()->addDays(10)]);
    Event::factory()->published()->for($abidjan)->create(['category' => 'concert', 'starts_at' => now()->addDays(60)]);

    $after = now()->addDays(5)->toDateString();
    $before = now()->addDays(30)->toDateString();

    expect(ids("filter[city]=Abidjan&filter[category]=concert&filter[starts_after]={$after}&filter[starts_before]={$before}"))
        ->toBe([$match->id]);
});

it('filtre par budget', function () {
    $cheap = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($cheap)->create(['price' => 5000]);
    $expensive = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($expensive)->create(['price' => 50000]);

    expect(ids('filter[price_max]=10000'))->toBe([$cheap->id]);
});

it('exige une catégorie à la fois disponible et dans le budget', function () {
    // Standard pas chère mais complète + VIP disponible mais chère : ne doit pas sortir
    $trap = Event::factory()->published()->upcoming()->create();
    soldOut(TicketCategory::factory()->for($trap)->quota(2)->create(['price' => 5000]));
    TicketCategory::factory()->for($trap)->quota(50)->create(['price' => 80000]);

    $ok = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($ok)->quota(50)->create(['price' => 8000]);

    expect(ids('filter[price_max]=10000&filter[available]=1'))->toBe([$ok->id]);
});

it('filtre sans requête par événement', function () {
    $count = function (int $n): int {
        Event::query()->delete();
        Event::factory()->published()->upcoming()->count($n)
            ->has(TicketCategory::factory()->count(2))->create();
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/events?filter[price_max]=1000000&filter[available]=1&sort=price')->assertOk();

        return count(DB::getQueryLog());
    };

    expect($count(2))->toBe($count(8));
});

it('trie selon chaque tri autorisé', function (string $sort, Closure $expected) {
    $a = Event::factory()->published()->create(['title' => 'Alpha', 'starts_at' => now()->addDays(3)]);
    TicketCategory::factory()->for($a)->create(['price' => 20000]);
    $b = Event::factory()->published()->create(['title' => 'Bravo', 'starts_at' => now()->addDays(1)]);
    TicketCategory::factory()->for($b)->create(['price' => 30000]);
    $c = Event::factory()->published()->create(['title' => 'Charlie', 'starts_at' => now()->addDays(2)]);
    TicketCategory::factory()->for($c)->create(['price' => 10000]);

    $titles = collect(getJson("/api/v1/events?sort={$sort}")->assertOk()->json('data'))->pluck('title')->all();

    expect($titles)->toBe($expected());
})->with([
    'starts_at' => ['starts_at', fn () => ['Bravo', 'Charlie', 'Alpha']],
    '-starts_at' => ['-starts_at', fn () => ['Alpha', 'Charlie', 'Bravo']],
    'title' => ['title', fn () => ['Alpha', 'Bravo', 'Charlie']],
    '-title' => ['-title', fn () => ['Charlie', 'Bravo', 'Alpha']],
    'price' => ['price', fn () => ['Charlie', 'Alpha', 'Bravo']],
    '-price' => ['-price', fn () => ['Bravo', 'Alpha', 'Charlie']],
]);

it('expose price_from, le prix minimum', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 25000]);
    TicketCategory::factory()->for($event)->create(['price' => 15000]);

    getJson('/api/v1/events')->assertJsonPath('data.0.price_from', '15000.00');
});

it('départage deux événements de même date par id', function () {
    $date = now()->addDays(4)->startOfHour();
    $first = Event::factory()->published()->create(['starts_at' => $date]);
    $second = Event::factory()->published()->create(['starts_at' => $date]);

    expect(ids('sort=starts_at'))->toBe([$first->id, $second->id])
        ->and(ids('sort=-starts_at'))->toBe([$first->id, $second->id]);
});
