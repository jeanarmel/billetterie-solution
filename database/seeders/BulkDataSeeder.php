<?php

namespace Database\Seeders;

use Database\Factories\VenueFactory;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Génère un jeu de données réaliste par insertions en masse (sans Eloquent, pour la vitesse).
 * Volume piloté par SEED_SCALE (voir config/seeding.php).
 */
class BulkDataSeeder extends Seeder
{
    private const CHUNK = 2000;

    private Generator $faker;

    /** @var list<string> */
    private array $names = [];

    public function run(): void
    {
        $scaleName = config('seeding.scale');
        $scale = config("seeding.scales.$scaleName") ?? config('seeding.scales.small');
        $this->faker = FakerFactory::create('fr_FR');
        $this->faker->seed(2026);
        mt_srand(2026);
        $this->names = array_map(fn () => $this->faker->name(), range(1, 2000));

        DB::connection()->disableQueryLog();
        $this->command?->info("Jeu de données « $scaleName »");

        [$customerIds, $organizerIds] = $this->seedUsers($scale['users'], $scale['organizers']);
        $venueIds = $this->seedVenues($scale['venues']);
        $events = $this->seedEvents($scale['events'], $organizerIds, $venueIds);
        $categories = $this->seedTicketCategories($events);
        $this->seedOrdersAndTickets($categories, $customerIds, $scale['tickets']);
    }

    /**
     * @return array{0: list<int>, 1: list<int>} identifiants des clients, puis des organisateurs
     */
    private function seedUsers(int $count, int $organizers): array
    {
        $start = (int) DB::table('users')->max('id') + 1;
        $password = Hash::make('password');
        $now = now()->toDateTimeString();
        /** @var list<int> $organizerIds */
        $organizerIds = DB::table('users')->where('role', 'organizer')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        /** @var list<int> $customerIds */
        $customerIds = DB::table('users')->where('role', 'customer')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $this->insertInChunks('users', $count, function (int $i) use ($start, $organizers, $password, $now, &$organizerIds, &$customerIds) {
            $id = $start + $i;
            $role = $i < $organizers ? 'organizer' : 'customer';
            $role === 'organizer' ? $organizerIds[] = $id : $customerIds[] = $id;

            return [
                'id' => $id,
                'name' => $this->names[$i % count($this->names)],
                'email' => "user$id@tickethub.test",
                'role' => $role,
                'email_verified_at' => $now,
                'password' => $password,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        });

        return [$customerIds, $organizerIds];
    }

    /** @return list<int> */
    private function seedVenues(int $count): array
    {
        $start = (int) DB::table('venues')->max('id') + 1;
        $now = now()->toDateTimeString();
        $prefixes = ['Palais', 'Stade', 'Espace', 'Salle', 'Centre', 'Théâtre', 'Arena'];

        $this->insertInChunks('venues', $count, fn (int $i) => [
            'id' => $start + $i,
            'name' => $prefixes[$i % count($prefixes)].' '.$this->faker->lastName(),
            'city' => VenueFactory::CITIES[mt_rand(0, count(VenueFactory::CITIES) - 1)],
            'address' => $this->faker->streetAddress(),
            'capacity' => [300, 800, 1500, 5000, 20000][mt_rand(0, 4)],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return range($start, $start + $count - 1);
    }

    /**
     * @param  list<int>  $organizerIds
     * @param  list<int>  $venueIds
     * @return array<int, string> id => statut
     */
    private function seedEvents(int $count, array $organizerIds, array $venueIds): array
    {
        $start = (int) DB::table('events')->max('id') + 1;
        $categories = ['concert', 'sport', 'conference', 'theatre', 'festival'];
        $words = ['Concert', 'Festival', 'Gala', 'Match', 'Conférence', 'Nuit', 'Tournée', 'Soirée', 'Forum', 'Spectacle'];
        $events = [];

        $this->insertInChunks('events', $count, function (int $i) use ($start, $organizerIds, $venueIds, $categories, $words, &$events) {
            $id = $start + $i;
            $roll = mt_rand(1, 100);
            $status = $roll <= 80 ? 'published' : ($roll <= 95 ? 'draft' : 'cancelled');
            $startsAt = Carbon::now()->addMinutes(mt_rand(-180 * 24 * 60, 180 * 24 * 60))->startOfHour();
            $events[$id] = $status;
            $created = $startsAt->copy()->subDays(mt_rand(30, 120))->toDateTimeString();

            return [
                'id' => $id,
                'organizer_id' => $organizerIds[mt_rand(0, count($organizerIds) - 1)],
                'venue_id' => $venueIds[mt_rand(0, count($venueIds) - 1)],
                'title' => $words[mt_rand(0, count($words) - 1)].' '.$this->faker->words(2, true),
                'description' => $this->faker->sentence(18),
                'category' => $categories[mt_rand(0, 4)],
                'status' => $status,
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $startsAt->copy()->addHours(3)->toDateTimeString(),
                'created_at' => $created,
                'updated_at' => $created,
            ];
        });

        return $events;
    }

    /**
     * @param  array<int, string>  $events
     * @return list<array{id:int, event_id:int, price:int, quota:int, sellable:bool}>
     */
    private function seedTicketCategories(array $events): array
    {
        $start = (int) DB::table('ticket_categories')->max('id') + 1;
        $now = now()->toDateTimeString();
        $tiers = [['Standard', 5000], ['VIP', 25000], ['Tribune', 10000], ['Carré Or', 50000]];
        $rows = [];

        foreach ($events as $eventId => $status) {
            $n = mt_rand(1, 4);
            for ($k = 0; $k < $n; $k++) {
                $rows[] = [
                    'id' => $start + count($rows),
                    'event_id' => $eventId,
                    'name' => $tiers[$k][0],
                    'price' => $tiers[$k][1] * mt_rand(1, 3),
                    'currency' => 'XOF',
                    'quota' => mt_rand(20, 300) * ($k === 0 ? 2 : 1),
                    'created_at' => $now,
                    'updated_at' => $now,
                    'sellable' => $status !== 'draft',
                ];
            }
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('ticket_categories')->insert(array_map(fn ($r) => array_diff_key($r, ['sellable' => 1]), $chunk));
        }
        $this->command?->line('  ticket_categories : '.count($rows));

        return array_map(fn ($r) => [
            'id' => $r['id'], 'event_id' => $r['event_id'], 'price' => $r['price'],
            'quota' => $r['quota'], 'sellable' => $r['sellable'],
        ], $rows);
    }

    /**
     * @param  list<array{id:int, event_id:int, price:int, quota:int, sellable:bool}>  $categories
     * @param  list<int>  $customerIds
     */
    private function seedOrdersAndTickets(array $categories, array $customerIds, int $targetTickets): void
    {
        $sellable = array_values(array_filter($categories, fn ($c) => $c['sellable']));
        $totalQuota = array_sum(array_column($sellable, 'quota')) ?: 1;
        // Les quotas plafonnent certaines ventes : on vise un peu au-dessus de la cible.
        $ratio = min(1.0, $targetTickets * 1.12 / $totalQuota);

        $orderId = (int) DB::table('orders')->max('id') + 1;
        $nowTs = now()->getTimestamp();
        $orders = $tickets = [];
        $orderCount = $ticketCount = 0;

        foreach ($sellable as $cat) {
            $sold = min($cat['quota'], (int) round($cat['quota'] * $ratio * mt_rand(40, 160) / 100));
            while ($sold > 0) {
                $qty = min($sold, mt_rand(1, 4));
                $sold -= $qty;
                $paid = mt_rand(1, 100) <= 92;
                // Commandes réparties sur les 180 derniers jours
                $placedAt = date('Y-m-d H:i:s', $nowTs - mt_rand(0, 180 * 24 * 3600));
                $orders[] = [
                    'id' => $orderId,
                    'user_id' => $customerIds[mt_rand(0, count($customerIds) - 1)],
                    'event_id' => $cat['event_id'],
                    'status' => $paid ? 'paid' : 'cancelled',
                    'total' => $cat['price'] * $qty,
                    'currency' => 'XOF',
                    'paid_at' => $paid ? $placedAt : null,
                    'created_at' => $placedAt,
                    'updated_at' => $placedAt,
                ];
                if ($paid) {
                    for ($q = 0; $q < $qty; $q++) {
                        $tickets[] = [
                            'order_id' => $orderId,
                            'ticket_category_id' => $cat['id'],
                            'code' => (string) Str::uuid(),
                            'holder_name' => $this->names[mt_rand(0, count($this->names) - 1)],
                            'scanned_at' => null,
                            'created_at' => $placedAt,
                            'updated_at' => $placedAt,
                        ];
                    }
                }
                $orderId++;

                // Les commandes sont toujours insérées avant leurs billets (clé étrangère).
                if (count($orders) >= self::CHUNK || count($tickets) >= self::CHUNK) {
                    DB::table('orders')->insert($orders);
                    $orderCount += count($orders);
                    $orders = [];
                }
                if (count($tickets) >= self::CHUNK) {
                    DB::table('tickets')->insert($tickets);
                    $ticketCount += count($tickets);
                    $tickets = [];
                }
            }
        }

        if ($orders) {
            DB::table('orders')->insert($orders);
            $orderCount += count($orders);
        }
        if ($tickets) {
            DB::table('tickets')->insert($tickets);
            $ticketCount += count($tickets);
        }

        $this->command?->line("  orders : $orderCount");
        $this->command?->line("  tickets : $ticketCount");
    }

    /** @param callable(int): array<string, mixed> $row */
    private function insertInChunks(string $table, int $count, callable $row): void
    {
        $buffer = [];
        for ($i = 0; $i < $count; $i++) {
            $buffer[] = $row($i);
            if (count($buffer) === self::CHUNK) {
                DB::table($table)->insert($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table($table)->insert($buffer);
        }
        $this->command?->line("  $table : $count");
    }
}
