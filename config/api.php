<?php

return [
    /*
    | Cycle de vie des versions de l'API (en-têtes Deprecation / Sunset).
    | Dates à adapter au calendrier réel.
    */
    'versions' => [
        'v1' => [
            'deprecated_at' => env('API_V1_DEPRECATED_AT', '2027-02-01 00:00:00'),
            'sunset_at' => env('API_V1_SUNSET_AT', '2027-04-30 23:59:59'),
            'successor' => 'v2',
        ],
    ],

    // Requêtes par minute et par utilisateur (ou IP). À relever pour les tests de charge.
    'rate_limit' => (int) env('API_RATE_LIMIT', 60),

    // Devise par défaut des montants agrégés (price_from)
    'currency' => env('API_CURRENCY', 'XOF'),
];
