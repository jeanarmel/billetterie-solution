<?php

use App\Models\Event;
use App\Models\TicketCategory;
use App\Support\Money;

use function Pest\Laravel\getJson;

it('expose les prix en unités mineures en v2', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 15000, 'currency' => 'XOF']);

    getJson('/api/v2/events')
        ->assertOk()
        ->assertJsonPath('data.0.price_from', ['amount' => 15000, 'currency' => 'XOF']);

    getJson("/api/v2/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.ticket_categories.0.price', ['amount' => 15000, 'currency' => 'XOF']);
});

it('garde le format v1 inchangé', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 15000]);

    getJson('/api/v1/events')->assertJsonPath('data.0.price_from', '15000.00');
});

it('convertit selon les décimales de la devise', function () {
    expect(Money::toMinor('19.99', 'EUR'))->toBe(['amount' => 1999, 'currency' => 'EUR'])
        ->and(Money::toMinor('15000.00', 'XOF'))->toBe(['amount' => 15000, 'currency' => 'XOF']);
});
