<?php

use App\Http\Controllers\Api\V2\EventController;
use Illuminate\Support\Facades\Route;

/*
| API v2 — même logique métier que la v1, seule la présentation change (prix en unités mineures).
*/
Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
