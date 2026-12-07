<?php

use function Pest\Laravel\getJson;

it('annonce la dépréciation sur les réponses v1, erreurs comprises', function (string $url, int $status) {
    getJson($url)
        ->assertStatus($status)
        ->assertHeader('Deprecation', '@1801440000')
        ->assertHeader('Sunset', 'Fri, 30 Apr 2027 23:59:59 GMT')
        ->assertHeader('Link', '</api/v2/events>; rel="successor-version"');
})->with([
    'succès' => ['/api/v1/events', 200],
    'erreur de validation' => ['/api/v1/events?sort=password', 422],
]);

it('n\'ajoute pas ces en-têtes en v2', function () {
    getJson('/api/v2/events')->assertOk()->assertHeaderMissing('Deprecation')->assertHeaderMissing('Sunset');
});
