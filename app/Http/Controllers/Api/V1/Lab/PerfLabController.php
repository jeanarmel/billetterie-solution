<?php

namespace App\Http\Controllers\Api\V1\Lab;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;

class PerfLabController extends Controller
{
    /** Tableau de bord d'un organisateur : ses événements, billets vendus, recette. */
    public function dashboard(User $user)
    {
        $events = $user->organizedEvents()->orderByDesc('starts_at')->get();

        return $events->map(fn (Event $event) => [
            'id' => $event->id,
            'title' => $event->title,
            'venue' => $event->venue->name,
            'tickets_sold' => $event->tickets()->count(),
            'revenue' => $event->orders()->where('status', 'paid')->sum('total'),
            'categories' => $event->ticketCategories->map(fn ($category) => [
                'name' => $category->name,
                'remaining' => $category->quota - $category->tickets()->count(),
            ]),
        ]);
    }

    /** Ventes par jour sur une période (30 derniers jours par défaut). */
    public function dailySales(Request $request)
    {
        $from = $request->date('from') ?? now()->subDays(30);
        $to = $request->date('to') ?? now();

        return Order::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->get()
            ->groupBy(fn (Order $order) => $order->paid_at->toDateString())
            ->map(fn ($orders, $day) => [
                'day' => $day,
                'orders' => $orders->count(),
                'revenue' => $orders->sum('total'),
            ])
            ->sortKeys()
            ->values();
    }

    /** Recherche de billets par nom du porteur (guichet, service client). */
    public function searchTickets(Request $request)
    {
        $holder = $request->string('holder');

        return Ticket::query()
            ->with('ticketCategory.event')
            ->where('holder_name', 'like', "%{$holder}%")
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
    }
}
