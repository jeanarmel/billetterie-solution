<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Annonce la fin de vie d'une version : Deprecation (RFC 9745), Sunset (RFC 8594), Link successor-version.
 */
class DeprecatedApiVersion
{
    public function handle(Request $request, Closure $next, string $version): Response
    {
        $response = $next($request);

        $config = config("api.versions.{$version}");
        if (! is_array($config)) {
            return $response;
        }

        $successor = '/'.preg_replace("#^api/{$version}#", "api/{$config['successor']}", $request->path());

        $response->headers->set('Deprecation', '@'.Carbon::parse($config['deprecated_at'], 'UTC')->getTimestamp());
        $response->headers->set('Sunset', Carbon::parse($config['sunset_at'], 'UTC')->toRfc7231String());
        $response->headers->set('Link', "<{$successor}>; rel=\"successor-version\"", false);

        return $response;
    }
}
