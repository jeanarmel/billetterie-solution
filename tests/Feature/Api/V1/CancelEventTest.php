<?php

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Jobs\RefundOrder;
use App\Mail\OrderRefunded;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function eventWithOrders(int $paid = 3, int $cancelled = 1): Event
{
    $event = Event::factory()->published()->upcoming()->create();
    Order::factory()->count($paid)->paid()->for($event)->create();
    Order::factory()->count($cancelled)->cancelled()->for($event)->create();

    return $event;
}

it('annule l\'événement et lance un remboursement par commande payée', function () {
    Bus::fake();
    $event = eventWithOrders(paid: 3, cancelled: 1);
    Sanctum::actingAs($event->organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/cancel")
        ->assertAccepted()
        ->assertJsonStructure(['data' => ['batch_id', 'total', 'processed', 'progress']]);

    expect($event->fresh()->status)->toBe(EventStatus::Cancelled);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 3
        && $batch->jobs->every(fn ($job) => $job instanceof RefundOrder)
        && $batch->allowsFailures());
});

it('rembourse, prévient les clients et suit l\'avancement', function () {
    Mail::fake();
    $event = eventWithOrders(paid: 2, cancelled: 1);
    Sanctum::actingAs($event->organizer, ['events:write']);

    // QUEUE_CONNECTION=sync en test : le lot s'exécute pendant la requête
    postJson("/api/v1/events/{$event->id}/cancel")->assertAccepted();

    getJson("/api/v1/events/{$event->id}/cancellation")
        ->assertOk()
        ->assertJson(['data' => ['total' => 2, 'processed' => 2, 'failed' => 0, 'progress' => 100, 'finished' => true]]);

    expect($event->orders()->where('status', OrderStatus::Refunded)->count())->toBe(2)
        ->and($event->orders()->where('status', OrderStatus::Cancelled)->count())->toBe(1);
    Mail::assertSent(OrderRefunded::class, 2);
});

it('considère terminé un lot sans commande à rembourser', function () {
    $event = eventWithOrders(paid: 0, cancelled: 0);
    Sanctum::actingAs($event->organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/cancel")->assertAccepted()->assertJsonPath('data.finished', true);
});

it('ne rembourse pas deux fois une commande', function () {
    Mail::fake();
    $order = Order::factory()->paid()->create();

    (new RefundOrder($order->id))->handle();
    (new RefundOrder($order->id))->handle();

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded);
    Mail::assertSent(OrderRefunded::class, 1);
});

it('refuse d\'annuler deux fois', function () {
    Bus::fake();
    $event = eventWithOrders();
    Sanctum::actingAs($event->organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/cancel")->assertAccepted();
    postJson("/api/v1/events/{$event->id}/cancel")->assertConflict();
});

it('réserve l\'annulation à l\'organisateur ou à un admin', function () {
    Bus::fake();
    $event = eventWithOrders();

    Sanctum::actingAs(User::factory()->organizer()->create(), ['events:write']);
    postJson("/api/v1/events/{$event->id}/cancel")->assertForbidden();
    getJson("/api/v1/events/{$event->id}/cancellation")->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create(), ['events:write']);
    postJson("/api/v1/events/{$event->id}/cancel")->assertAccepted();
});

it('renvoie 404 pour le suivi d\'un événement non annulé', function () {
    $event = eventWithOrders();
    Sanctum::actingAs($event->organizer, ['events:write']);

    getJson("/api/v1/events/{$event->id}/cancellation")->assertNotFound();
});
