<?php

namespace App\Http\Controllers\Api\V1\Lab;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lab\DailySalesRequest;
use App\Http\Requests\Lab\SearchTicketsRequest;
use App\Http\Resources\V1\Lab\DashboardEventResource;
use App\Http\Resources\V1\Lab\TicketSearchResource;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PerfLabController extends Controller
{
    /**
     * Tableau de bord d'un organisateur : ses événements, billets vendus, recette.
     *
     * Nombre de requêtes constant (4), quel que soit le nombre d'événements :
     * relations chargées d'avance, comptes et sommes calculés par MySQL.
     */
    public function dashboard(User $user): AnonymousResourceCollection
    {
        $events = $user->organizedEvents()
            ->with([
                'venue:id,name',
                'ticketCategories' => fn (HasMany $query) => $query->withCount('tickets'),
            ])
            ->withCount('tickets')
            ->withSum(['orders' => fn (Builder $query) => $query->where('status', OrderStatus::Paid)], 'total')
            ->orderByDesc('starts_at')
            ->get();

        return DashboardEventResource::collection($events);
    }

    /**
     * Ventes par jour sur une période (30 derniers jours par défaut, un an au plus).
     *
     * MySQL agrège : une ligne par jour remonte, au lieu de dizaines de milliers de modèles.
     *
     * @return list<array{day: string, orders: int, revenue: float}>
     */
    public function dailySales(DailySalesRequest $request): array
    {
        return Order::query()
            ->selectRaw('DATE(paid_at) as day, COUNT(*) as orders, SUM(total) as revenue')
            ->where('status', OrderStatus::Paid)
            ->whereBetween('paid_at', [$request->from(), $request->to()])
            ->groupByRaw('DATE(paid_at)')
            ->orderBy('day')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'day' => (string) $row->day,
                'orders' => (int) $row->orders,
                'revenue' => (float) $row->revenue,
            ])
            ->values()
            ->all();
    }

    /**
     * Recherche de billets par nom du porteur (guichet, service client).
     *
     * Index FULLTEXT sur holder_name ; tri par clé primaire décroissante (= ordre de création) :
     * avec LIMIT 50, MySQL s'arrête dès les 50 plus récents, sans trier tous les résultats.
     */
    public function searchTickets(SearchTicketsRequest $request): AnonymousResourceCollection
    {
        $query = $request->fullTextQuery();

        $tickets = $query === '' ? collect() : Ticket::query()
            ->with('ticketCategory.event')
            ->whereFullText('holder_name', $query, ['mode' => 'boolean'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return TicketSearchResource::collection($tickets);
    }
}
