<?php

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\json;

it('renvoie une 404 problem+json sur une route inconnue', function () {
    getJson('/api/v1/nope')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 404);
});

it('renvoie une 405 problem+json sur une méthode non acceptée', function () {
    json('DELETE', '/api/v1/events')
        ->assertStatus(405)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'https://api.tickethub.test/errors/method-not-allowed');
});

it('détaille les champs fautifs dans errors pour une 422', function () {
    getJson('/api/v1/events?per_page=500')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'errors' => ['per_page']]);
});

it('ne divulgue rien dans une 500 quand APP_DEBUG=false', function () {
    config(['app.debug' => false]);
    Route::get('/api/v1/boom', fn () => throw new RuntimeException('mot de passe SQL : secret'));

    $response = getJson('/api/v1/boom')
        ->assertStatus(500)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJson([
            'type' => 'https://api.tickethub.test/errors/internal-error',
            'title' => 'Erreur interne',
            'status' => 500,
            'detail' => 'Une erreur interne est survenue.',
        ]);

    expect($response->getContent())->not->toContain('secret')->not->toContain('trace');
});
