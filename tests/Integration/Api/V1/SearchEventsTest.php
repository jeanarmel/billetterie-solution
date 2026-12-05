<?php

use App\Models\Event;

use function Pest\Laravel\getJson;

it('recherche par mots-clés dans le titre et la description', function () {
    $jazz = Event::factory()->published()->upcoming()->create(['title' => 'Nuit du jazz', 'description' => 'Trio acoustique']);
    $saxo = Event::factory()->published()->upcoming()->create(['title' => 'Soirée cuivres', 'description' => 'Standards de jazz au saxophone']);
    Event::factory()->published()->upcoming()->create(['title' => 'Match de gala', 'description' => 'Football']);

    $ids = collect(getJson('/api/v1/events?q=jazz')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toHaveCount(2)->toContain($jazz->id, $saxo->id);
});

it('combine la recherche avec les autres filtres', function () {
    Event::factory()->published()->upcoming()->create(['title' => 'Jazz à Abidjan', 'category' => 'concert']);
    Event::factory()->published()->upcoming()->create(['title' => 'Conférence sur le jazz', 'category' => 'conference']);

    getJson('/api/v1/events?q=jazz&filter[category]=concert')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Jazz à Abidjan');
});
