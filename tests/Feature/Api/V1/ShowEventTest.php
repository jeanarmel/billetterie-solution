<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;

use function Pest\Laravel\getJson;

it('affiche un événement publié avec ses catégories et les places restantes', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(10)->create();
    $order = Order::factory()->paid()->for($event)->create();
    Ticket::factory()->count(3)->for($order)->for($category)->create();

    getJson("/api/v1/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.ticket_categories.0.name', $category->name)
        ->assertJsonPath('data.ticket_categories.0.remaining', 7);
});

it('renvoie une 404 au format du contrat pour un brouillon ou un id inconnu', function (int $id) {
    getJson("/api/v1/events/{$id}")
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/not-found',
            'title' => 'Ressource introuvable',
            'status' => 404,
        ]);
})->with([
    'brouillon' => fn () => Event::factory()->draft()->create()->id,
    'inconnu' => 999999,
]);
