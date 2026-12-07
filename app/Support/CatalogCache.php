<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache du catalogue public, regroupé sous un tag pour être invalidé d'un coup.
 *
 * On met en cache la représentation JSON (des tableaux), jamais des objets : Laravel 13
 * refuse par défaut de désérialiser des classes venant du cache (config cache.serializable_classes).
 */
final class CatalogCache
{
    public const TAG = 'catalog';

    /** Liste : fraîche 5 min, servie périmée jusqu'à 10 min pendant son recalcul en arrière-plan. */
    public const LIST_TTL = [300, 600];

    /** Détail : 30 s maximum, les places restantes ne doivent pas rester figées. */
    public const DETAIL_TTL = 30;

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public static function list(string $version, string $key, Closure $callback): array
    {
        return Cache::tags(self::TAG)->flexible("catalog:{$version}:list:{$key}", self::LIST_TTL, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public static function detail(string $version, int $eventId, Closure $callback): array
    {
        return Cache::tags(self::TAG)->remember("catalog:{$version}:event:{$eventId}", self::DETAIL_TTL, $callback);
    }

    public static function flush(): void
    {
        Cache::tags(self::TAG)->flush();
    }
}
