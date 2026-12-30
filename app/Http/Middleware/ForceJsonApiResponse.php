<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class ForceJsonApiResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        $publicUserPaths = [
            'api/v1/register',
            'api/v1/login',
            'api/v1/verify-otp',
            'api/v1/resend-otp',
            'api/v1/search-gstin',
            'api/v1/register-validation',
            'api/v1/user-login',
            'api/v1/user-login-verify-otp',
            'api/v1/b2c/register',
            'api/v1/b2c/verify-otp',
            'api/v1/b2c/resend-otp',
            'api/v1/b2c/login',
            'api/v1/b2c/send-otp',
            'api/v1/b2c/providers',
            'api/v1/b2c/providers-plans',
            'api/v1/b2c/providers-variants',
        ];

        $path = $request->path();
        $isB2cPath = str_contains($path, 'api/v1/b2c');
        $isPartnerPath = str_contains($path, 'api/v1/partner');
        // Tally uses a static API key as Bearer — not a Sanctum personal access token
        $isTallyPath = str_starts_with($path, 'api/tally');
        // FCM register/remove must work without single-session login checks
        $isFcmTokenPath = str_contains($path, 'device-token')
            || str_contains($path, 'api/v1/notifications/device-token');

        if (
            $request->bearerToken()
            && !$isPartnerPath
            && !$isTallyPath
            && !$isFcmTokenPath
            && !str_contains($path, 'api/crm')
            && !in_array($path, $publicUserPaths, true)
        ) {
            $accessToken = PersonalAccessToken::findToken($request->bearerToken());
            if (!$accessToken) {
                // B2C APIs must not return the other-device logout error.
                // Public B2C routes continue; protected ones still fail later as Unauthenticated.
                if ($isB2cPath) {
                    return $next($request);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'You have been logged out because your account was logged in from another device.',
                    'data' => null,
                ], 401);
            }

            $tokenType = strtolower(trim((string) ($accessToken->type ?? '')));

            // B2B partner tokens must not trigger the B2C/user single-device logout.
            if ($tokenType === PersonalAccessToken::TYPE_B2B || $accessToken->tokenable instanceof \App\Models\Partner) {
                if ($isB2cPath) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Please login with a B2C account.',
                        'data' => null,
                    ], 401);
                }

                return $next($request);
            }

            if ($isB2cPath && $tokenType !== '' && $tokenType !== PersonalAccessToken::TYPE_B2C) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please login with a B2C account.',
                    'data' => null,
                ], 401);
            }

            if ($isB2cPath || !$accessToken->tokenable instanceof User) {
                return $next($request);
            }

            $user = $accessToken->tokenable;
            $activeToken = (string) ($user->current_session_token ?? '');
            $expectedApiToken = 'api:' . (string) $accessToken->id;

            if ($activeToken !== '' && $activeToken !== $expectedApiToken) {
                return response()->json([
                    'success' => false,
                    'message' => 'You have been logged out because your account was logged in from another device.',
                    'data' => null,
                ], 401);
            }
        }

        return $next($request);
    }
}
