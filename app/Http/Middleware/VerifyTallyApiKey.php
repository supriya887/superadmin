<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTallyApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = trim((string) config('services.tally.api_key', ''));
        if ($configured === '') {
            return response()->json([
                'success' => false,
                'message' => 'Tally API key is not configured on server. Set TALLY_API_KEY in .env.',
            ], 503);
        }

        $provided = $this->extractProvidedKey($request);

        if ($provided === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Missing Tally API key. Send Authorization: Bearer <TALLY_API_KEY> or X-Tally-Api-Key header.',
            ], 401);
        }

        if (!hash_equals($configured, $provided)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Invalid Tally API key. Do not use CRM login token — use the server TALLY_API_KEY.',
            ], 401);
        }

        return $next($request);
    }

    protected function extractProvidedKey(Request $request): string
    {
        $candidates = [];

        $bearer = $request->bearerToken();
        if (is_string($bearer) && $bearer !== '') {
            $candidates[] = $bearer;
        }

        $auth = trim((string) $request->header('Authorization', ''));
        if ($auth !== '') {
            // "Bearer <key>" or raw "<key>"
            if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth, $m)) {
                $candidates[] = trim($m[1], " \t\"'");
            } else {
                $candidates[] = trim($auth, " \t\"'");
            }
        }

        foreach (['X-Tally-Api-Key', 'X-Api-Key', 'Api-Key'] as $header) {
            $value = trim((string) $request->header($header, ''));
            if ($value !== '') {
                // Strip accidental "Bearer " prefix
                if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $value, $m)) {
                    $value = trim($m[1], " \t\"'");
                }
                $candidates[] = trim($value, " \t\"'");
            }
        }

        $fromInput = trim((string) $request->input('api_key', ''));
        if ($fromInput !== '') {
            $candidates[] = trim($fromInput, " \t\"'");
        }

        foreach ($candidates as $key) {
            $key = trim((string) $key);
            if ($key !== '') {
                return $key;
            }
        }

        return '';
    }
}
