<?php

use App\Jobs\GenerateTickets;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

beforeEach(fn () => Queue::fake());

function buy(TicketCategory $category, int $quantity = 1, ?string $key = 'cle-1', ?array $holders = null): TestResponse
{
    return postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => $quantity,
        'holders' => $holders ?? array_fill(0, $quantity, 'Awa Koné'),
    ], $key === null ? [] : ['Idempotency-Key' => $key]);
}

function openCategory(int $quota = 10, int $price = 5000): TicketCategory
{
    $event = Event::factory()->published()->upcoming()->create();

    return TicketCategory::factory()->for($event)->quota($quota)->create(['price' => $price]);
}

it('crée une commande payée et ses billets', function () {
    Sanctum::actingAs($customer = User::factory()->customer()->create());
    $category = openCategory(price: 5000);

    buy($category, 2)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.total', '10000.00')
        ->assertJsonCount(2, 'data.tickets');

    expect($customer->orders()->sole()->tickets)->toHaveCount(2);
});

it('vend la dernière place puis répond 409 avec les places restantes', function () {
    Sanctum::actingAs(User::factory()->customer()->create());
    $category = openCategory(quota: 1);

    buy($category, key: 'a')->assertCreated();

    buy($category, key: 'b')
        ->assertStatus(409)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['type' => 'https://api.tickethub.test/errors/conflict', 'remaining' => 0]);
});

it('réserve l\'achat aux clients', function () {
    Sanctum::actingAs(User::factory()->organizer()->create());
    buy(openCategory())->assertForbidden();

    app('auth')->forgetGuards();
    postJson('/api/v1/orders', [])->assertUnauthorized();
});

it('valide la quantité et les porteurs', function (int $quantity, array $holders, string $field) {
    Sanctum::actingAs(User::factory()->customer()->create());

    buy(openCategory(), $quantity, holders: $holders)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'quantité nulle' => [0, [], 'quantity'],
    'plus de 6' => [7, array_fill(0, 7, 'X'), 'quantity'],
    'porteurs manquants' => [3, ['A', 'B'], 'holders'],
]);

it('refuse un événement non publié ou passé', function (Closure $makeEvent) {
    Sanctum::actingAs(User::factory()->customer()->create());
    $category = TicketCategory::factory()->for($makeEvent())->create();

    buy($category)->assertUnprocessable()->assertJsonValidationErrors('ticket_category_id');
})->with([
    'brouillon' => fn () => Event::factory()->draft()->upcoming()->create(),
    'passé' => fn () => Event::factory()->published()->past()->create(),
]);

it('exige l\'en-tête Idempotency-Key', function () {
    Sanctum::actingAs(User::factory()->customer()->create());

    buy(openCategory(), key: null)->assertStatus(400)->assertHeader('Content-Type', 'application/problem+json');
});

it('renvoie la même commande pour la même clé, sans nouveau billet', function () {
    Sanctum::actingAs($customer = User::factory()->customer()->create());
    $category = openCategory();

    $first = buy($category, 2, 'meme-cle')->assertCreated()->json('data.id');
    $second = buy($category, 2, 'meme-cle')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->json('data.id');

    expect($second)->toBe($first)
        ->and(Order::count())->toBe(1)
        ->and($category->tickets()->count())->toBe(2);
    Queue::assertPushedTimes(GenerateTickets::class, 1);
});

it('refuse la même clé avec un corps différent', function () {
    Sanctum::actingAs(User::factory()->customer()->create());
    $category = openCategory();

    buy($category, 1, 'cle')->assertCreated();
    buy($category, 2, 'cle')->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
});

it('laisse deux clients utiliser la même clé', function () {
    $category = openCategory();

    Sanctum::actingAs(User::factory()->customer()->create());
    buy($category, key: 'commune')->assertCreated();

    Sanctum::actingAs(User::factory()->customer()->create());
    buy($category, key: 'commune')->assertCreated()->assertHeader('Idempotent-Replayed', 'false');
});

it('pousse le job de génération des billets avec la bonne commande, sur la file tickets', function () {
    Sanctum::actingAs(User::factory()->customer()->create());

    $id = buy(openCategory())->json('data.id');

    Queue::assertPushedOn('tickets', GenerateTickets::class, fn (GenerateTickets $job) => $job->order->id === $id);
});
