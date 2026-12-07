<?php

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function eventPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Festival des grillades',
        'category' => 'festival',
        'venue_id' => Venue::factory()->create()->id,
        'starts_at' => now()->addMonth()->toIso8601String(),
        'ticket_categories' => [['name' => 'Standard', 'price' => 5000, 'quota' => 200]],
    ], $overrides);
}

it('crée un événement en brouillon pour l\'organisateur', function () {
    $organizer = User::factory()->organizer()->create();
    Sanctum::actingAs($organizer, ['events:write']);

    $id = postJson('/api/v1/events', eventPayload())
        ->assertCreated()
        ->assertJsonPath('data.ticket_categories.0.name', 'Standard')
        ->json('data.id');

    expect(Event::find($id))
        ->status->toBe(EventStatus::Draft)
        ->organizer_id->toBe($organizer->id);
});

it('exige un jeton', function () {
    postJson('/api/v1/events', eventPayload())->assertUnauthorized()->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse un jeton sans l\'ability events:write', function () {
    Sanctum::actingAs(User::factory()->organizer()->create(), []);

    postJson('/api/v1/events', eventPayload())->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse la création à un client, même avec l\'ability', function () {
    Sanctum::actingAs(User::factory()->customer()->create(), ['events:write']);

    postJson('/api/v1/events', eventPayload())->assertForbidden();
});

it('valide les données de l\'événement', function () {
    Sanctum::actingAs(User::factory()->organizer()->create(), ['events:write']);

    postJson('/api/v1/events', eventPayload(['starts_at' => now()->subDay()->toIso8601String(), 'category' => 'cinema']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['starts_at', 'category']);
});

it('ne laisse modifier que ses propres événements', function () {
    $event = Event::factory()->draft()->upcoming()->create();

    Sanctum::actingAs(User::factory()->organizer()->create(), ['events:write']);
    patchJson("/api/v1/events/{$event->id}", ['title' => 'Piraté'])->assertForbidden();

    Sanctum::actingAs($event->organizer, ['events:write']);
    patchJson("/api/v1/events/{$event->id}", ['title' => 'Nouveau titre'])->assertOk()->assertJsonPath('data.title', 'Nouveau titre');
});

it('laisse l\'admin modifier n\'importe quel événement', function () {
    $event = Event::factory()->draft()->upcoming()->create();
    Sanctum::actingAs(User::factory()->admin()->create(), ['events:write']);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'Modéré'])->assertOk();
});

it('publie un événement vendable', function () {
    $event = Event::factory()->draft()->upcoming()->has(TicketCategory::factory())->create();
    Sanctum::actingAs($event->organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/publish")->assertOk();

    expect($event->fresh()->status)->toBe(EventStatus::Published);
});

it('refuse de publier sans catégorie ou avec une date passée', function () {
    $noCategory = Event::factory()->draft()->upcoming()->create();
    $past = Event::factory()->draft()->past()->has(TicketCategory::factory())->create();

    Sanctum::actingAs($noCategory->organizer, ['events:write']);
    postJson("/api/v1/events/{$noCategory->id}/publish")->assertUnprocessable()->assertJsonValidationErrors('ticket_categories');

    Sanctum::actingAs($past->organizer, ['events:write']);
    postJson("/api/v1/events/{$past->id}/publish")->assertUnprocessable()->assertJsonValidationErrors('starts_at');
});
