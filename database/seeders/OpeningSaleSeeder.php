<?php

namespace Database\Seeders;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use App\Support\CatalogCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ouverture des ventes (séance 7, BIL-703) : un concert de 500 places et 50 fans.
 * Relançable entre deux passages : l'événement précédent et ses ventes sont supprimés.
 *
 *   php artisan db:seed --class=OpeningSaleSeeder --force
 */
class OpeningSaleSeeder extends Seeder
{
    public const TITLE = 'Concert de l\'année — ouverture des ventes';

    public const SEATS = 500;

    public const FANS = 50;

    public function run(): void
    {
        DB::transaction(function () {
            $this->purgePreviousRun();

            $organizer = User::query()->where('email', 'organisateur@tickethub.test')->firstOrFail();
            $venue = Venue::query()->where('city', 'Abidjan')->orderByDesc('capacity')->firstOrFail();

            $event = Event::query()->create([
                'organizer_id' => $organizer->id,
                'venue_id' => $venue->id,
                'title' => self::TITLE,
                'description' => 'Événement de test de charge : '.self::SEATS.' places, une seule catégorie.',
                'category' => EventCategory::Concert,
                'status' => EventStatus::Published,
                'starts_at' => now()->addWeeks(2)->setTime(20, 0),
            ]);
            $category = TicketCategory::query()->create([
                'event_id' => $event->id, 'name' => 'Fosse', 'price' => 25000, 'currency' => 'XOF', 'quota' => self::SEATS,
            ]);

            $password = Hash::make('password');   // un seul hachage pour les 50 comptes
            foreach (range(1, self::FANS) as $n) {
                User::query()->firstOrCreate(
                    ['email' => "fan{$n}@tickethub.test"],
                    ['name' => "Fan {$n}", 'password' => $password, 'role' => UserRole::Customer],
                );
            }

            $this->command?->info("EVENT_ID={$event->id} CATEGORY_ID={$category->id} (".self::SEATS.' places, '.self::FANS.' fans : fan1…fan'.self::FANS.'@tickethub.test / password)');
        });

        CatalogCache::flush();
    }

    private function purgePreviousRun(): void
    {
        $eventIds = Event::query()->where('title', self::TITLE)->pluck('id');
        if ($eventIds->isEmpty()) {
            return;
        }

        $orderIds = DB::table('orders')->whereIn('event_id', $eventIds)->pluck('id');
        DB::table('tickets')->whereIn('order_id', $orderIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();
        DB::table('ticket_categories')->whereIn('event_id', $eventIds)->delete();
        DB::table('events')->whereIn('id', $eventIds)->delete();
    }
}
