<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Jeton Sanctum toujours cherché sur la source (lab de réplication, S5).
 *
 * Sans cela, un jeton tout juste émis n'existe pas encore sur le réplica : le client
 * reçoit 401 pendant toute la durée du retard. L'authentification ne tolère pas de retard.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * @param  string  $token
     */
    public static function findToken($token): ?static
    {
        if (! str_contains($token, '|')) {
            return static::onWriteConnection()->where('token', hash('sha256', $token))->first();
        }

        [$id, $plain] = explode('|', $token, 2);
        $instance = static::onWriteConnection()->find($id);

        return $instance !== null && hash_equals($instance->token, hash('sha256', $plain)) ? $instance : null;
    }
}
