<?php

use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

it('trouve un billet par nom de famille, sans exposer le modèle brut', function () {
    $gautier = Ticket::factory()->create(['holder_name' => 'Laure Gautier']);
    Ticket::factory()->create(['holder_name' => 'Franck Blin']);

    getJson('/api/v1/lab/tickets/search?holder=gauti')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', $gautier->code)
        ->assertJsonStructure(['data' => [['id', 'code', 'holder_name', 'category', 'event' => ['id', 'title', 'starts_at']]]])
        ->assertJsonMissingPath('data.0.order_id')
        ->assertJsonMissingPath('data.0.ticket_category');
});

it('exige tous les mots saisis et renvoie les billets les plus récents d\'abord', function () {
    $ancien = Ticket::factory()->create(['holder_name' => 'Awa Koné']);
    Ticket::factory()->create(['holder_name' => 'Awa Traoré']);
    $recent = Ticket::factory()->create(['holder_name' => 'Awa Koné']);

    $ids = collect(getJson('/api/v1/lab/tickets/search?holder=awa+kon')->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toBe([$recent->id, $ancien->id]);
});

it('cherche en un nombre constant de requêtes', function () {
    Ticket::factory()->count(20)->create(['holder_name' => 'Marie Dupont']);

    DB::enableQueryLog();
    getJson('/api/v1/lab/tickets/search?holder=dupont')->assertOk()->assertJsonCount(20, 'data');

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(4);   // billets, catégories, événements
});

it('neutralise les opérateurs FULLTEXT et refuse les saisies trop courtes', function () {
    getJson('/api/v1/lab/tickets/search?holder='.urlencode('-gautier +"x'))->assertOk();
    getJson('/api/v1/lab/tickets/search?holder=ab')->assertUnprocessable();
    getJson('/api/v1/lab/tickets/search')->assertUnprocessable();
});
