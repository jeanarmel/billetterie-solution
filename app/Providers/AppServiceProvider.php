<?php

namespace App\Providers;

use App\OpenApi\ProblemResponses;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Scramble::configure()
            ->withOperationTransformers(ProblemResponses::class)
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->info->description = 'API publique de TicketHub. Erreurs au format Problem Details (RFC 9457, `application/problem+json`).';
            });
    }
}
