<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Validation\ValidationException;

/**
 * Publie un brouillon s'il est vendable : au moins une catégorie, date future.
 */
class PublishEvent
{
    public function handle(Event $event): Event
    {
        $errors = [];

        if (! $event->ticketCategories()->exists()) {
            $errors['ticket_categories'] = 'Ajoutez au moins une catégorie de billets avant de publier.';
        }
        if ($event->starts_at->isPast()) {
            $errors['starts_at'] = 'Un événement passé ne peut pas être publié.';
        }
        if ($event->status === EventStatus::Cancelled) {
            $errors['status'] = 'Un événement annulé ne peut pas être publié.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $event->update(['status' => EventStatus::Published]);

        return $event->load(['venue', 'ticketCategories']);
    }
}
