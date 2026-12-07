<?php

use App\Jobs\GenerateTickets;
use App\Mail\OrderConfirmed;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

it('génère un PDF par billet puis envoie la confirmation avec les pièces jointes', function () {
    Storage::fake('tickets');
    Mail::fake();

    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->create();
    $order = Order::factory()->paid()->for($event)->create();
    $tickets = Ticket::factory()->count(2)->for($order)->for($category)->create();

    (new GenerateTickets($order))->handle();

    foreach ($tickets as $ticket) {
        Storage::disk('tickets')->assertExists(GenerateTickets::pathFor($ticket));
        expect(Storage::disk('tickets')->get(GenerateTickets::pathFor($ticket)))->toStartWith('%PDF');
    }
    Mail::assertSent(OrderConfirmed::class, fn (OrderConfirmed $mail) => $mail->hasTo($order->user->email)
        && count($mail->attachments()) === 2);
});

it('déclare ses essais et ses délais', function () {
    $job = new GenerateTickets(Order::factory()->create());

    expect($job->tries)->toBe(3)->and($job->backoff())->toBe([10, 60, 300]);
});

it('échoue sans envoyer d\'e-mail si la commande n\'a pas encore de billets', function () {
    Mail::fake();
    $order = Order::factory()->paid()->create();   // aucun billet : cas d'un réplica en retard

    expect(fn () => (new GenerateTickets($order))->handle())->toThrow(RuntimeException::class);
    Mail::assertNothingSent();
});

it('rend la connexion aux lectures normales après son passage', function () {
    Storage::fake('tickets');
    Mail::fake();
    $event = Event::factory()->published()->upcoming()->create();
    $order = Order::factory()->paid()->for($event)->create();
    Ticket::factory()->for($order)->for(TicketCategory::factory()->for($event))->create();

    (new GenerateTickets($order))->handle();

    $readOnWrite = (fn () => $this->readOnWriteConnection)->call(DB::connection());
    expect($readOnWrite)->toBeFalse();
});
