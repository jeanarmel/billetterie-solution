<?php

use function Pest\Laravel\getJson;

it('refuse les paramètres invalides', function (string $query, string $field) {
    getJson("/api/v1/events?{$query}")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors($field);
})->with([
    'tri interdit' => ['sort=password', 'sort'],
    'tri injecté' => ['sort=id;DROP TABLE users', 'sort'],
    'catégorie inconnue' => ['filter[category]=cinema', 'filter.category'],
    'filtre inconnu' => ['filter[organizer_id]=1', 'filter'],
    'date invalide' => ['filter[starts_after]=demain', 'filter.starts_after'],
    'plage inversée' => ['filter[starts_after]=2027-06-01&filter[starts_before]=2027-01-01', 'filter.starts_before'],
    'budget négatif' => ['filter[price_max]=-5', 'filter.price_max'],
    'disponibilité non booléenne' => ['filter[available]=peut-etre', 'filter.available'],
    'recherche trop courte' => ['q=ab', 'q'],
]);
