<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\DeprecatedApiVersion;
use App\Http\Problems\ProblemResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'api.deprecated' => DeprecatedApiVersion::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Les erreurs métier (409 places insuffisantes…) sont des réponses normales, pas des incidents
        $exceptions->dontReport(ApiException::class);

        // Toutes les erreurs de l'API au format Problem Details (RFC 9457)
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*')
            ? ProblemResponse::fromThrowable($e)
            : null);
    })->create();
