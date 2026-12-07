<?php

namespace App\Data;

use App\Models\Order;

final readonly class PurchaseResult
{
    public function __construct(
        public Order $order,
        public bool $replayed,
    ) {}
}
