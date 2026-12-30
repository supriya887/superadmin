<?php

namespace App\Services;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging (HTTP v1) sender.
 *
 * Requires a Firebase *service account* JSON (not google-services.json)
 * at FIREBASE_CREDENTIALS, plus FIREBASE_PROJECT_ID.
 */
class FirebasePushService
{
    /** config/services.php key — subclasses can point at another Firebase project. */
    protected string $configKey = 'firebase';

    private ?string $accessToken = null;
    private ?int $accessTokenExpiresAt = null;
    private ?string $lastError = null;

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function credentialsProjectId(): ?string
    {
        $json = $this->loadCredentialsJson();
        if ($json === null) {
            return null;
        }

        return (string) ($json['project_id'] ?? $json['project_info']['project_id'] ?? '') ?: null;
    }

    public function sendToPartner(
        int $partnerId,
        string $title,
        string $body,
        array $data = []
    ): int {
        $this->lastError = null;

        if ($partnerId <= 0) {
            return 0;
        }

        $tokens = DeviceToken::query()
            ->where('partner_id', $partnerId)
            ->where('is_active', true)
            ->pluck('fcm_token')
            ->filter(fn ($t) => is_string($t) && trim($t) !== '')
            ->unique()
            ->values();

        if ($tokens->isEmpty()) {
            $this->lastError = 'No active device tokens';
            Log::info('FCM skipped: no device tokens', ['partner_id' => $partnerId]);

            return 0;
        }

        $sent = 0;
        foreach ($tokens as $token) {
            if ($this->sendToToken((string) $token, $title, $body, $data)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function sendToToken(string $fcmToken, string $title, string $body, array $data = []): bool
    {
        $projectId = trim((string) config('services.' . $this->configKey . '.project_id', ''));
        if ($projectId === '') {
            $this->lastError = 'Firebase project id missing in .env';
            Log::warning('FCM skipped: Firebase project id missing', ['config' => $this->configKey]);

            return false;
        }

        $accessToken = $this->getAccessToken();
        if ($accessToken === null) {
            $this->lastError = $this->lastError ?: 'Failed to get Firebase OAuth access token';

            return false;
        }

        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value);
        }

        $clickLink = (string) ($data['link'] ?? config('services.' . $this->configKey . '.web_click_link', ''));
        // Web push needs an absolute https link.
        if ($clickLink !== '' && str_starts_with($clickLink, '/')) {
            $clickLink = rtrim((string) config('app.url'), '/') . $clickLink;
        }
        if (!str_starts_with($clickLink, 'https://')) {
            $clickLink = '';
        }

        $payload = [
            'message' => [
                'token' => $fcmToken,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => $stringData,
                'android' => [
                    'priority' => 'high',
                    'notification' => [
                        'channel_id' => (string) config('services.' . $this->configKey . '.android_channel_id', 'high_importance'),
                        'sound' => 'default',
                    ],
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                            'badge' => 1,
                        ],
                    ],
                ],
                'webpush' => [
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                        'icon' => (string) config('services.' . $this->configKey . '.web_icon', ''),
                    ],
                    'fcm_options' => array_filter([
                        'link' => $clickLink !== '' ? $clickLink : null,
                    ]),
                ],
            ],
        ];

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(20)
                ->post(
                    "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                    $payload
                );

            if ($response->successful()) {
                $this->markTokenUsed($fcmToken);

                return true;
            }

            $bodyJson = $response->json();
            $errorCode = (string) data_get($bodyJson, 'error.status', '');
            $errorMessage = (string) data_get($bodyJson, 'error.message', $response->body());
            $this->lastError = trim($errorCode . ': ' . $errorMessage, ': ');

            $isSenderMismatch = str_contains(strtolower($errorMessage), 'senderid')
                || str_contains(strtolower($errorMessage), 'sender id');

            if (
                !$isSenderMismatch
                && (
                    $response->status() === 404
                    || str_contains($errorMessage, 'Registered token')
                    || str_contains($errorMessage, 'NOT_FOUND')
                    || $errorCode === 'NOT_FOUND'
                )
            ) {
                $this->markTokenInactive($fcmToken);
            }

            Log::warning('FCM send failed', [
                'status' => $response->status(),
                'error' => $errorMessage,
                'project_id' => $projectId,
                'token_suffix' => substr($fcmToken, -12),
            ]);

            return false;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            Log::warning('FCM send exception', [
                'error' => $e->getMessage(),
                'token_suffix' => substr($fcmToken, -12),
            ]);

            return false;
        }
    }

    protected function markTokenUsed(string $fcmToken): void
    {
        DeviceToken::query()
            ->where('fcm_token', $fcmToken)
            ->update(['last_used_at' => now()]);
    }

    protected function markTokenInactive(string $fcmToken): void
    {
        DeviceToken::query()
            ->where('fcm_token', $fcmToken)
            ->update(['is_active' => false]);
    }

    private function loadCredentialsJson(): ?array
    {
        $credentialsPath = (string) config('services.' . $this->configKey . '.credentials', '');
        if ($credentialsPath === '' || !is_file($credentialsPath)) {
            $this->lastError = 'service-account.json missing at FIREBASE_CREDENTIALS path';

            return null;
        }

        $json = json_decode((string) file_get_contents($credentialsPath), true);
        if (!is_array($json)) {
            $this->lastError = 'service-account.json is not valid JSON';

            return null;
        }

        return $json;
    }

    private function getAccessToken(): ?string
    {
        if ($this->accessToken !== null && $this->accessTokenExpiresAt !== null && time() < ($this->accessTokenExpiresAt - 60)) {
            return $this->accessToken;
        }

        $json = $this->loadCredentialsJson();
        if ($json === null) {
            Log::warning('FCM skipped: service account file missing or invalid JSON');

            return null;
        }

        // Detect Android google-services.json mistakenly uploaded as service-account.json
        if (isset($json['project_info']) || isset($json['client']) || empty($json['private_key']) || empty($json['client_email'])) {
            $this->lastError = 'Wrong file: google-services.json (app client config) was used. Upload Firebase Service Account private key JSON instead (must contain client_email + private_key).';
            Log::warning('FCM skipped: invalid service account JSON', [
                'hint' => 'file looks like google-services.json, not a service account key',
                'has_client_email' => !empty($json['client_email']),
                'has_private_key' => !empty($json['private_key']),
            ]);

            return null;
        }

        $now = time();
        $jwtHeader = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $jwtClaim = $this->base64UrlEncode(json_encode([
            'iss' => $json['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $unsigned = $jwtHeader . '.' . $jwtClaim;
        $privateKey = openssl_pkey_get_private($json['private_key']);
        if ($privateKey === false) {
            $this->lastError = 'Cannot parse private_key from service-account.json';
            Log::warning('FCM skipped: cannot parse private key');

            return null;
        }

        $signature = '';
        $ok = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            $this->lastError = 'openssl_sign failed for service account key';
            Log::warning('FCM skipped: openssl_sign failed');

            return null;
        }

        $assertion = $unsigned . '.' . $this->base64UrlEncode($signature);

        try {
            $response = Http::asForm()
                ->timeout(20)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            if (!$response->successful()) {
                $this->lastError = 'Firebase OAuth failed: ' . $response->body();
                Log::warning('FCM OAuth token failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $this->accessToken = (string) $response->json('access_token');
            $expiresIn = (int) ($response->json('expires_in') ?? 3600);
            $this->accessTokenExpiresAt = time() + max(60, $expiresIn);

            return $this->accessToken !== '' ? $this->accessToken : null;
        } catch (\Throwable $e) {
            $this->lastError = 'Firebase OAuth exception: ' . $e->getMessage();
            Log::warning('FCM OAuth exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
