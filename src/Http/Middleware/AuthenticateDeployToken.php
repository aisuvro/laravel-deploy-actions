<?php

namespace Aisuvro\LaravelDeployActions\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the bearer token.
 *
 * The token is compared in constant time. Every configured candidate is
 * compared before the answer is known, so the time the request takes does
 * not tell an attacker which token matched.
 *
 * The routes are only registered when a token is configured, so the "no
 * token" branch below is the safety net for an application whose routes
 * are cached and whose token was taken away afterwards.
 */
class AuthenticateDeployToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = $this->configuredTokens();

        if ($configured === []) {
            return response()->json([
                'message' => 'Deploy actions are not configured on this server.',
            ], 503);
        }

        $presented = $this->presentedToken($request);

        if ($presented === null || ! $this->matches($presented, $configured)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }

    /**
     * The tokens this application accepts.
     *
     * @return list<string>
     */
    private function configuredTokens(): array
    {
        $tokens = [];

        $single = trim((string) config('deploy-actions.token'));

        if ($single !== '') {
            $tokens[] = $single;
        }

        foreach ((array) config('deploy-actions.tokens', []) as $token) {
            $token = trim((string) $token);

            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * The token the request carries.
     *
     * The Authorization header is the one the deploy panel sends. Some
     * Apache setups do not forward it to PHP-FPM, so the X-Deploy-Token
     * header is accepted as well. A token in the query string is never
     * accepted — it ends up in the access log.
     */
    private function presentedToken(Request $request): ?string
    {
        $token = $request->bearerToken();

        if (is_string($token) && $token !== '') {
            return $token;
        }

        $header = trim((string) $request->header('X-Deploy-Token'));

        return $header === '' ? null : $header;
    }

    /**
     * @param  list<string>  $configured
     */
    private function matches(string $presented, array $configured): bool
    {
        $matched = false;

        foreach ($configured as $candidate) {
            $matched = hash_equals($candidate, $presented) || $matched;
        }

        return $matched;
    }
}
