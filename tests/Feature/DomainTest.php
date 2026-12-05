<?php

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;

it('crée des utilisateurs avec chaque rôle', function () {
    expect(User::factory()->organizer()->create()->role)->toBe(UserRole::Organizer)
        ->and(User::factory()->admin()->create()->role)->toBe(UserRole::Admin)
        ->and(User::factory()->create()->role)->toBe(UserRole::Customer);
});

it('fournit des états de factory pour les événements', function () {
    expect(Event::factory()->draft()->create()->status)->toBe(EventStatus::Draft)
        ->and(Event::factory()->published()->upcoming()->create()->starts_at->isFuture())->toBeTrue()
        ->and(Event::factory()->past()->create()->starts_at->isPast())->toBeTrue();
});

it('relie un billet à sa catégorie et à son événement', function () {
    $category = TicketCategory::factory()->quota(10)->create();
    Ticket::factory()->count(3)->for($category)->create();

    expect($category->tickets)->toHaveCount(3)
        ->and($category->event->tickets)->toHaveCount(3);
});
