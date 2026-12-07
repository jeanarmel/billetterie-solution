<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /** L'admin peut tout ; null = on laisse les autres méthodes décider. */
    public function before(User $user): ?bool
    {
        return $user->hasRole(UserRole::Admin) ? true : null;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Organizer);
    }

    public function update(User $user, Event $event): bool
    {
        return $event->organizer_id === $user->id;
    }

    public function publish(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    public function cancel(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }
}
