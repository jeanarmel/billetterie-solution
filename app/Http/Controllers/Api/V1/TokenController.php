<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\IssueApiToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateTokenRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TokenController extends Controller
{
    /**
     * Obtenir un jeton d'accès.
     *
     * Limité à 5 tentatives par minute et par couple e-mail/IP.
     *
     * @unauthenticated
     */
    public function store(CreateTokenRequest $request, IssueApiToken $action): JsonResponse
    {
        $token = $action->handle(
            $request->string('email')->value(),
            $request->string('password')->value(),
            $request->string('device_name')->value(),
        );

        return response()->json(['token' => $token, 'token_type' => 'Bearer'], 201);
    }

    /**
     * Révoquer le jeton utilisé pour cet appel.
     */
    public function destroy(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
