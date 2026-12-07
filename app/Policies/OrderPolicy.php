<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /** Seuls les clients achètent. */
    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Customer);
    }

    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id || $user->hasRole(UserRole::Admin);
    }
}
