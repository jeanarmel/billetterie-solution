<?php

use App\Models\Event;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

it('liste uniquement les événements publiés et à venir', function () {
    Event::factory()->published()->upcoming()->count(3)->create();
    Event::factory()->draft()->upcoming()->create();
    Event::factory()->published()->past()->create();

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure([
            'data' => [['id', 'title', 'category', 'starts_at', 'venue' => ['id', 'name', 'city']]],
            'links', 'meta',
        ]);
});

it('trie par date de début croissante', function () {
    $later = Event::factory()->published()->create(['starts_at' => now()->addDays(10)]);
    $sooner = Event::factory()->published()->create(['starts_at' => now()->addDays(2)]);

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonPath('data.0.id', $sooner->id)
        ->assertJsonPath('data.1.id', $later->id);
});

it('pagine par 15 par défaut et accepte per_page', function () {
    Event::factory()->published()->upcoming()->count(20)->create();

    getJson('/api/v1/events')->assertJsonCount(15, 'data')->assertJsonPath('meta.per_page', 15);
    getJson('/api/v1/events?per_page=5')->assertJsonCount(5, 'data');
});

it('refuse un per_page hors bornes', function (string $value) {
    getJson("/api/v1/events?per_page={$value}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
})->with(['0', '101', 'abc']);

it('charge les lieux sans N+1', function () {
    $count = function (int $events): int {
        Event::query()->delete();
        Event::factory()->published()->upcoming()->count($events)->create();
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/events')->assertOk();

        return count(DB::getQueryLog());
    };

    expect($count(2))->toBe($count(10));
});
