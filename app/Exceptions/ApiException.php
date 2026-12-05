<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur métier rendue telle quelle au format Problem Details (RFC 9457).
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra  membres supplémentaires du problème
     */
    public function __construct(
        public readonly int $status,
        public readonly string $title,
        string $detail,
        public readonly array $extra = [],
    ) {
        parent::__construct($detail);
    }
}
