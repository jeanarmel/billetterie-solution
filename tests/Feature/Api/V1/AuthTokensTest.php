<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;

function login(string $email, string $password = 'password'): TestResponse
{
    return postJson('/api/v1/auth/tokens', ['email' => $email, 'password' => $password, 'device_name' => 'tests']);
}

it('émet un jeton avec des identifiants valides', function () {
    $user = User::factory()->customer()->create();

    login($user->email)->assertCreated()->assertJsonStructure(['token', 'token_type']);
});

it('refuse des identifiants faux sans dire lequel est faux', function () {
    $user = User::factory()->create();

    $badPassword = login($user->email, 'mauvais')->assertUnauthorized()->assertHeader('Content-Type', 'application/problem+json');
    $unknownEmail = login('inconnu@tickethub.test')->assertUnauthorized();

    expect($badPassword->json('detail'))->toBe($unknownEmail->json('detail'));
});

it('limite les abilities du jeton au rôle', function (string $role, array $abilities) {
    $user = User::factory()->{$role}()->create();
    $plain = login($user->email)->json('token');

    expect(PersonalAccessToken::findToken($plain)->abilities)->toBe($abilities);
})->with([
    'client' => ['customer', []],
    'organisateur' => ['organizer', ['events:write']],
]);

it('révoque le jeton courant', function () {
    $user = User::factory()->create();
    $token = login($user->email)->json('token');

    deleteJson('/api/v1/auth/tokens/current', [], ['Authorization' => "Bearer {$token}"])->assertNoContent();

    app('auth')->forgetGuards();
    deleteJson('/api/v1/auth/tokens/current', [], ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
});

it('limite la connexion à 5 tentatives par minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        login($user->email, 'mauvais')->assertUnauthorized();
    }

    login($user->email)->assertTooManyRequests()->assertHeader('Retry-After');
});

it('authentifie avec le modèle de jeton qui lit sur la source', function () {
    $user = User::factory()->create();
    $plain = $user->createToken('test')->plainTextToken;

    expect(Sanctum::$personalAccessTokenModel)->toBe(App\Models\PersonalAccessToken::class)
        ->and(App\Models\PersonalAccessToken::findToken($plain)?->tokenable->is($user))->toBeTrue()
        ->and(App\Models\PersonalAccessToken::findToken($plain.'x'))->toBeNull();
});
