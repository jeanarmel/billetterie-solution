<?php

namespace App\OpenApi;

use App\Http\Problems\ProblemResponse;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Remplace les réponses d'erreur déduites par Scramble par notre format Problem Details.
 */
class ProblemResponses
{
    /** Composants d'erreur générés par Scramble, à remplacer. */
    private const SCRAMBLE_ERRORS = ['ValidationException', 'AuthenticationException', 'AuthorizationException', 'ModelNotFoundException', 'NotFoundHttpException'];

    public function __invoke(Operation $operation, RouteInfo $routeInfo): void
    {
        $operation->responses = array_values(array_filter(
            $operation->responses ?? [],
            fn ($response) => ! ($response instanceof Reference && in_array($response->fullName, self::SCRAMBLE_ERRORS, true))
                && ! ($response instanceof Response && in_array((int) $response->code, [401, 403, 404, 422], true)),
        ));

        $middleware = $routeInfo->route->gatherMiddleware();
        $hasParameters = $routeInfo->route->parameterNames() !== [];
        $acceptsInput = in_array($routeInfo->method, ['post', 'put', 'patch'], true)
            || collect($operation->parameters)->contains(fn ($parameter) => ($parameter->in ?? null) === 'query');

        if (collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth'))) {
            $operation->addResponse(self::problem(401, 'Jeton absent, invalide ou révoqué'));
            $operation->addResponse(self::problem(403, 'Droits insuffisants pour cette action'));
        }
        if ($hasParameters) {
            $operation->addResponse(self::problem(404, 'Ressource introuvable'));
        }
        if ($acceptsInput) {
            $operation->addResponse(self::problem(422, 'Paramètres invalides : le détail par champ est dans `errors`', withErrors: true));
        }
    }

    private static function problem(int $status, string $description, bool $withErrors = false): Response
    {
        $type = (new ObjectType)
            ->addProperty('type', (new StringType)->format('uri')->setDescription('Identifiant du type d\'erreur, sous '.ProblemResponse::TYPE_BASE))
            ->addProperty('title', (new StringType)->setDescription('Résumé lisible du type d\'erreur'))
            ->addProperty('status', (new IntegerType)->enum([$status]))
            ->addProperty('detail', (new StringType)->setDescription('Explication propre à cette occurrence'))
            ->setRequired(['type', 'title', 'status', 'detail']);

        if ($withErrors) {
            $type->addProperty('errors', (new ObjectType)
                ->additionalProperties((new ArrayType)->setItems(new StringType))
                ->setDescription('Messages par champ, ex. {"filter.category": ["…"]}'));
            $type->addRequired(['errors']);
        }

        return Response::make($status)
            ->setDescription($description)
            ->setContent('application/problem+json', Schema::fromType($type));
    }
}
