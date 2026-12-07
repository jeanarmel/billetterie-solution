<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Émet un jeton Sanctum limité aux abilities du rôle.
 */
class IssueApiToken
{
    /** Abilities accordées par rôle : le jeton ne porte que le nécessaire. */
    private const ABILITIES = [
        'customer' => [],
        'organizer' => ['events:write'],
        'admin' => ['events:write'],
    ];

    public function handle(string $email, string $password, string $deviceName): string
    {
        $user = User::query()->where('email', $email)->first();

        // Même réponse que l'e-mail existe ou non : on ne révèle pas les comptes
        if (! $user || ! Hash::check($password, $user->password)) {
            throw new HttpException(401, 'Identifiants invalides.');
        }

        return $user->createToken($deviceName, self::abilitiesFor($user->role))->plainTextToken;
    }

    /**
     * @return list<string>
     */
    public static function abilitiesFor(UserRole $role): array
    {
        return self::ABILITIES[$role->value];
    }
}
