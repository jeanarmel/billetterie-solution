<?php

use Illuminate\Support\Facades\Route;

/*
| Toutes les routes de l'API sont versionnées.
| v1 : routes/api_v1.php (une v2 arrivera en séance 3).
*/
Route::prefix('v1')->name('v1.')->group(base_path('routes/api_v1.php'));
