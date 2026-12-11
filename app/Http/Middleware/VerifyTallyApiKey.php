<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTallyApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = trim((string) config('services.tally.api_key', env('TALLY_API_KEY', '')));
        if ($configured === '') {
            return response()->json([
                'success' => false,
                'message' => 'Tally API key is not configured on server. Set TALLY_API_KEY in .env.',
            ], 503);
        }

        // Accept: Bearer <key> | Authorization: <key> | X-Tally-Api-Key | api_key
        $provided = trim((string) ($request->bearerToken() ?? ''));
        if ($provided === '') {
            $auth = trim((string) $request->header('Authorization', ''));
            if ($auth !== '' && !str_starts_with(strtolower($auth), 'bearer ')) {
                $provided = $auth;
            }
        }
        if ($provided === '') {
            $provided = trim((string) $request->header('X-Tally-Api-Key', ''));
        }
        if ($provided === '') {
            $provided = trim((string) $request->input('api_key', ''));
        }

        if ($provided === '' || !hash_equals($configured, $provided)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Use Authorization: Bearer <TALLY_API_KEY> or X-Tally-Api-Key.',
            ], 401);
        }

        return $next($request);
    }
}
