<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

it('charge le tableau de bord en un nombre constant de requêtes', function (int $events) {
    $organizer = User::factory()->organizer()->create();
    Event::factory()->count($events)->for($organizer, 'organizer')
        ->has(TicketCategory::factory()->count(2))->create();

    DB::enableQueryLog();
    getJson("/api/v1/lab/organizers/{$organizer->id}/dashboard")->assertOk()->assertJsonCount($events, 'data');

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(6);
})->with([1, 10, 30]);

it('calcule billets vendus, recette et places restantes', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->for($organizer, 'organizer')->create();
    $category = TicketCategory::factory()->for($event)->create(['quota' => 100]);
    $paid = Order::factory()->paid()->for($event)->create(['total' => 30000]);
    Order::factory()->cancelled()->for($event)->create(['total' => 99999]);
    Ticket::factory()->count(3)->for($paid)->for($category)->create();

    getJson("/api/v1/lab/organizers/{$organizer->id}/dashboard")
        ->assertJsonPath('data.0.tickets_sold', 3)
        ->assertJsonPath('data.0.revenue', '30000.00')
        ->assertJsonPath('data.0.categories.0.remaining', 97);
});
