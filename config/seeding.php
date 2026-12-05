<?php

return [
    /*
    | Volume du jeu de données généré par `php artisan db:seed`.
    | small : quelques centaines d'événements, ~5 000 billets (quelques secondes).
    | full  : ~200 000 utilisateurs, 20 000 événements, ~500 000 billets (plusieurs minutes).
    */
    'scale' => env('SEED_SCALE', 'small'),

    'scales' => [
        'small' => ['users' => 500, 'organizers' => 20, 'venues' => 30, 'events' => 200, 'tickets' => 5_000],
        'full' => ['users' => 200_000, 'organizers' => 500, 'venues' => 500, 'events' => 20_000, 'tickets' => 500_000],
    ],
];
