<?php

use App\Http\Controllers\Api\V1\EventController;
use Illuminate\Support\Facades\Route;

/*
| API v1 — préfixe /api/v1, noms de routes « v1. ».
*/
Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
