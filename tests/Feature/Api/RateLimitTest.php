<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\getJson;

it('renvoie une 429 problem+json avec Retry-After au-delà de la limite', function () {
    RateLimiter::for('api', fn () => Limit::perMinute(2));

    getJson('/api/v1/events')->assertOk();
    getJson('/api/v1/events')->assertOk();

    getJson('/api/v1/events')
        ->assertTooManyRequests()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Retry-After')
        ->assertJsonPath('type', 'https://api.tickethub.test/errors/too-many-requests');
});
