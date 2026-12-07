<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

function queriesDuring(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();

    return count(DB::getQueryLog());
}

it('sert la liste et le détail depuis le cache après le premier appel', function (string $url) {
    $event = Event::factory()->published()->upcoming()->has(TicketCategory::factory())->create();
    $url = str_replace('{id}', (string) $event->id, $url);

    expect(queriesDuring(fn () => getJson($url)->assertOk()))->toBeGreaterThan(0)
        ->and(queriesDuring(fn () => getJson($url)->assertOk()))->toBe(0);
})->with([
    'liste v1' => '/api/v1/events',
    'liste v2' => '/api/v2/events',
    'détail v1' => '/api/v1/events/{id}',
    'détail v2' => '/api/v2/events/{id}',
]);

it('partage la clé quel que soit l\'ordre des paramètres', function () {
    Event::factory()->published()->upcoming()->create(['category' => 'concert']);

    getJson('/api/v1/events?filter[category]=concert&sort=title')->assertOk();

    expect(queriesDuring(fn () => getJson('/api/v1/events?sort=title&filter[category]=concert')->assertOk()))->toBe(0);
});

it('invalide le cache quand un événement ou une catégorie change', function () {
    $event = Event::factory()->published()->upcoming()->create(['title' => 'Avant']);
    $category = TicketCategory::factory()->for($event)->create(['price' => 10000]);

    getJson('/api/v1/events')->assertJsonPath('data.0.title', 'Avant');
    $event->update(['title' => 'Après']);
    getJson('/api/v1/events')->assertJsonPath('data.0.title', 'Après');

    getJson("/api/v1/events/{$event->id}")->assertJsonPath('data.price_from', '10000.00');
    $category->update(['price' => 8000]);
    getJson("/api/v1/events/{$event->id}")->assertJsonPath('data.price_from', '8000.00');
});

it('ne fige pas les places restantes plus de 30 secondes', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(10)->create();

    getJson("/api/v1/events/{$event->id}")->assertJsonPath('data.ticket_categories.0.remaining', 10);

    $order = Order::factory()->paid()->for($event)->create();
    Ticket::factory()->count(4)->for($order)->for($category)->create();

    $this->travel(31)->seconds();
    getJson("/api/v1/events/{$event->id}")->assertJsonPath('data.ticket_categories.0.remaining', 6);
});

it('garde les filtres dans les liens de pagination', function () {
    Event::factory()->published()->upcoming()->count(3)->create(['category' => 'sport']);

    expect(getJson('/api/v1/events?filter[category]=sport&per_page=1')->json('links.next'))
        ->toContain('filter%5Bcategory%5D=sport')->toContain('page=2');
});
