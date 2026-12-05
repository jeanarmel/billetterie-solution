<?php

namespace App\Http\Problems;

use App\Exceptions\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Transforme n'importe quelle exception en réponse application/problem+json.
 */
final class ProblemResponse
{
    public const TYPE_BASE = 'https://api.tickethub.test/errors/';

    /** @var array<int, array{0: string, 1: string}> statut => [slug, titre] */
    private const KNOWN = [
        400 => ['bad-request', 'Requête invalide'],
        401 => ['unauthenticated', 'Authentification requise'],
        403 => ['forbidden', 'Action non autorisée'],
        404 => ['not-found', 'Ressource introuvable'],
        405 => ['method-not-allowed', 'Méthode non autorisée'],
        409 => ['conflict', 'Conflit'],
        422 => ['validation-failed', 'Données invalides'],
        429 => ['too-many-requests', 'Trop de requêtes'],
        500 => ['internal-error', 'Erreur interne'],
    ];

    public static function fromThrowable(Throwable $e): JsonResponse
    {
        $headers = [];
        $extra = [];

        if ($e instanceof ApiException) {
            return self::make($e->status, $e->getMessage(), $e->extra, title: $e->title);
        }

        if ($e instanceof ValidationException) {
            $status = 422;
            $detail = 'La requête contient des paramètres invalides.';
            $extra['errors'] = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            $detail = 'Un jeton d\'accès valide est requis.';
        } elseif ($e instanceof AuthorizationException) {
            $status = 403;
            $detail = 'Vous n\'avez pas le droit d\'effectuer cette action.';
        } elseif ($e instanceof ModelNotFoundException || $e->getPrevious() instanceof ModelNotFoundException) {
            $status = 404;
            $detail = 'La ressource demandée n\'existe pas.';
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            $detail = match ($status) {
                403 => 'Vous n\'avez pas le droit d\'effectuer cette action.',
                404 => 'La ressource demandée n\'existe pas.',
                405 => 'Cette méthode HTTP n\'est pas acceptée sur cette adresse.',
                429 => 'Limite de requêtes atteinte. Réessayez plus tard.',
                default => $e->getMessage() ?: (self::KNOWN[$status][1] ?? 'Erreur'),
            };
            // Un abort(401|403|…, 'message') garde son message explicite
            if (in_array($status, [401, 403, 409, 422], true) && $e->getMessage() !== '') {
                $detail = $e->getMessage();
            }
        } else {
            $status = 500;
            $detail = 'Une erreur interne est survenue.';
            if (config('app.debug')) {
                $extra['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
            }
        }

        return self::make($status, $detail, $extra, $headers);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    public static function make(int $status, string $detail, array $extra = [], array $headers = [], ?string $title = null): JsonResponse
    {
        [$slug, $defaultTitle] = self::KNOWN[$status] ?? ['error', 'Erreur'];

        return new JsonResponse(
            ['type' => self::TYPE_BASE.$slug, 'title' => $title ?? $defaultTitle, 'status' => $status, 'detail' => $detail] + $extra,
            $status,
            ['Content-Type' => 'application/problem+json'] + $headers,
        );
    }
}
