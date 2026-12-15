<?php

namespace App\Http\Middleware;

use App\Services\Platform\ApiTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-E1 — bearer-token authentication for the versioned write API.
 *
 * Sets the resolved token as a request attribute; the controller decides what
 * the token's abilities permit. A missing or unknown token never reaches it.
 */
class ApiTokenMiddleware
{
    public const ATTRIBUTE = 'api_token';

    public function __construct(private readonly ApiTokenService $tokens)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) ($request->bearerToken() ?: $request->header('X-Api-Key', ''));
        $token = $this->tokens->authenticate($plain);

        if (! $token) {
            return response()->json([
                'error' => 'unauthenticated',
                'message' => 'A valid bearer token is required.',
            ], 401);
        }

        $request->attributes->set(self::ATTRIBUTE, $token);

        return $next($request);
    }
}
