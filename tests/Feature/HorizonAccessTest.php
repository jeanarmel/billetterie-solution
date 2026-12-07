<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('réserve le tableau de bord Horizon aux administrateurs', function () {
    expect(Gate::forUser(User::factory()->admin()->create())->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(User::factory()->organizer()->create())->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();
});
