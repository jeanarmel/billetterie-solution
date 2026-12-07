<?php

namespace App\Exceptions;

/**
 * Plus assez de places dans la catégorie demandée : rendue en 409.
 */
class NotEnoughSeatsException extends ApiException
{
    public function __construct(public readonly int $remaining)
    {
        parent::__construct(
            409,
            'Places insuffisantes',
            $remaining === 0
                ? 'Cette catégorie est complète.'
                : "Il ne reste que {$remaining} place(s) dans cette catégorie.",
            ['remaining' => $remaining],
        );
    }
}
