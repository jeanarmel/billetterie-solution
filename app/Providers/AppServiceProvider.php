<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\OpenApi\ProblemResponses;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Telescope : outil de diagnostic, jamais chargé hors environnement local (paquet --dev)
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Tout chargement paresseux (source de N+1) est signalé hors production :
        // exception en test (la CI échoue), simple avertissement en local (l'endpoint reste mesurable)
        Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning(
                'Chargement paresseux (N+1 probable)', ['model' => $model::class, 'relation' => $relation]
            ));
        }

        DB::whenQueryingForLongerThan(500, fn (Connection $connection) => Log::warning('Requêtes SQL > 500 ms', [
            'url' => request()->fullUrl(),
            'total_ms' => $connection->totalQueryDuration(),
        ]));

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
