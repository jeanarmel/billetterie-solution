<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\OpenApi\ProblemResponses;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // API_RATE_LIMIT requêtes/min (60 par défaut) par utilisateur authentifié, sinon par IP
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config()->integer('api.rate_limit'))
            ->by($request->user()?->id ?: $request->ip()));

        // Anti-force brute : 5 tentatives/min par couple e-mail + IP
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        Scramble::configure()
            ->withOperationTransformers(ProblemResponses::class)
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->info->description = 'API publique de TicketHub. Erreurs au format Problem Details (RFC 9457, `application/problem+json`).';
            });
    }
}
