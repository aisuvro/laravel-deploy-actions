<?php

namespace Aisuvro\LaravelDeployActions\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits how often the API may be called.
 *
 * The counter is kept per token rather than per IP, so one busy deploy
 * panel cannot lock out the operator of another application that shares the
 * same server.
 */
class ThrottleDeployActions
{
    public function handle(Request $request, Closure $next): Response
    {
        $max = (int) config('deploy-actions.rate_limit.max_attempts', 30);
        $decay = (int) config('deploy-actions.rate_limit.decay_seconds', 60);

        $key = 'deploy-actions:'.$this->signature($request);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'message' => "Too many requests. Try again in {$seconds} seconds.",
            ], 429, ['Retry-After' => (string) $seconds]);
        }

        RateLimiter::hit($key, $decay);

        return $next($request);
    }

    /**
     * The token when there is one, the address otherwise.
     */
    private function signature(Request $request): string
    {
        $token = trim((string) $request->bearerToken());

        if ($token !== '') {
            return hash('sha256', $token);
        }

        return $request->ip() ?: 'unknown';
    }
}
