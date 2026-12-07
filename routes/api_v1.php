<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\Lab\PerfLabController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrganizerEventController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

/*
| API v1 — préfixe /api/v1, noms de routes « v1. ».
*/

// Catalogue public
Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');

// Authentification
Route::post('auth/tokens', [TokenController::class, 'store'])->middleware('throttle:login')->name('auth.tokens.store');
Route::delete('auth/tokens/current', [TokenController::class, 'destroy'])->middleware('auth:sanctum')->name('auth.tokens.destroy');

// Organisateurs
Route::middleware(['auth:sanctum', 'abilities:events:write'])->group(function () {
    Route::post('events', [OrganizerEventController::class, 'store'])->name('events.store');
    Route::patch('events/{event}', [OrganizerEventController::class, 'update'])->whereNumber('event')->name('events.update');
    Route::post('events/{event}/publish', [OrganizerEventController::class, 'publish'])->whereNumber('event')->name('events.publish');
    Route::post('events/{event}/cancel', [OrganizerEventController::class, 'cancel'])->whereNumber('event')->name('events.cancel');
    Route::get('events/{event}/cancellation', [OrganizerEventController::class, 'cancellation'])->whereNumber('event')->name('events.cancellation');
});

// Achats (clients)
Route::post('orders', [OrderController::class, 'store'])->middleware('auth:sanctum')->name('orders.store');

// Laboratoire de performance (séance 6)
Route::prefix('lab')->name('lab.')->group(function () {
    Route::get('organizers/{user}/dashboard', [PerfLabController::class, 'dashboard'])->name('dashboard');
    Route::get('reports/daily-sales', [PerfLabController::class, 'dailySales'])->name('daily-sales');
    Route::get('tickets/search', [PerfLabController::class, 'searchTickets'])->name('tickets.search');
});
