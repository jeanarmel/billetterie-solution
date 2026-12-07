<?php

use Illuminate\Support\Facades\Route;

/*
| Toutes les routes de l'API sont versionnées et limitées en débit.
| v1 : dépréciée (en-têtes Deprecation / Sunset), remplacée par la v2.
*/
Route::prefix('v1')->name('v1.')
    ->middleware(['throttle:api', 'api.deprecated:v1'])
    ->group(base_path('routes/api_v1.php'));

Route::prefix('v2')->name('v2.')
    ->middleware('throttle:api')
    ->group(base_path('routes/api_v2.php'));
