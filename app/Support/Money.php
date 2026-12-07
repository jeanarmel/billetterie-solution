<?php

namespace App\Support;

/**
 * Montants en plus petite unité de la devise (ISO 4217) : centimes pour EUR, francs pour XOF.
 */
final class Money
{
    /** Nombre de décimales par devise ; 2 par défaut. */
    private const MINOR_UNITS = ['XOF' => 0, 'XAF' => 0, 'JPY' => 0, 'GNF' => 0];

    public static function decimals(string $currency): int
    {
        return self::MINOR_UNITS[strtoupper($currency)] ?? 2;
    }

    /**
     * @return array{amount: int, currency: string}
     */
    public static function toMinor(string|int|float $amount, string $currency): array
    {
        // round() corrige l'erreur des flottants (19.99 * 100 = 1998.9999…)
        $minor = (int) round((float) $amount * (10 ** self::decimals($currency)));

        return ['amount' => $minor, 'currency' => strtoupper($currency)];
    }
}
