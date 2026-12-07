<?php

use App\Models\Order;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;
use function Pest\Laravel\travelTo;

beforeEach(fn () => travelTo('2026-12-07 12:00:00'));

it('agrège les ventes payées par jour, en SQL', function () {
    Order::factory()->paid()->count(2)->create(['paid_at' => '2026-12-01 10:00:00', 'total' => 10000]);
    Order::factory()->paid()->create(['paid_at' => '2026-12-01 23:30:00', 'total' => 5000]);
    Order::factory()->paid()->create(['paid_at' => '2026-12-03 08:00:00', 'total' => 7000]);
    Order::factory()->cancelled()->create(['paid_at' => '2026-12-01 10:00:00', 'total' => 99999]);
    Order::factory()->paid()->create(['paid_at' => '2026-09-01 10:00:00', 'total' => 1]);   // hors période

    DB::enableQueryLog();
    $response = getJson('/api/v1/lab/reports/daily-sales')->assertOk();

    expect($response->json())->toBe([
        ['day' => '2026-12-01', 'orders' => 3, 'revenue' => 25000],
        ['day' => '2026-12-03', 'orders' => 1, 'revenue' => 7000],
    ])->and(DB::getQueryLog())->toHaveCount(1);
});

it('inclut le jour de fin en entier', function () {
    Order::factory()->paid()->create(['paid_at' => '2026-12-03 18:00:00', 'total' => 7000]);

    getJson('/api/v1/lab/reports/daily-sales?from=2026-12-01&to=2026-12-03')->assertOk()->assertJsonCount(1);
});

it('valide la période', function (string $query) {
    getJson("/api/v1/lab/reports/daily-sales?{$query}")->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json');
})->with([
    'date invalide' => 'from=hier',
    'fin avant début' => 'from=2026-12-07&to=2026-11-01',
    'plus d\'un an' => 'from=2025-01-01&to=2026-12-07',
]);
