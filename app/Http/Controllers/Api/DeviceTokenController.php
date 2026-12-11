<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Services\FirebasePushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DeviceTokenController extends Controller
{
    /**
     * Register / refresh FCM token.
     * POST /api/v1/notifications/device-token
     * No `login required — send partner_id in body.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'partner_id' => 'required|integer|min:1',
            'device_id' => 'required|string|max:191',
            'fcm_token' => 'required|string|min:10',
            'platform' => 'required|string|in:android,ios,web',
            'device_name' => 'nullable|string|max:120',
        ]);

        $partnerId = (int) $data['partner_id'];
        $deviceId = trim($data['device_id']);
        $fcmToken = trim($data['fcm_token']);
        $platform = strtolower(trim($data['platform']));
        $deviceName = $data['device_name'] ?? null;

        try {
            $hasDeviceId = Schema::connection('pgsql_auth')->hasColumn('device_tokens', 'device_id');

            $values = [
                'partner_id' => $partnerId,
                'fcm_token' => $fcmToken,
                'platform' => $platform,
                'device_name' => $deviceName ?: $deviceId,
                'is_active' => true,
                'last_used_at' => now(),
            ];
            if ($hasDeviceId) {
                $values['device_id'] = $deviceId;
            }

            // Match existing row by fcm_token OR device_id (table has unique on partner_id+fcm_token)
            $row = DeviceToken::query()
                ->where('partner_id', $partnerId)
                ->where(function ($q) use ($fcmToken, $deviceId, $hasDeviceId) {
                    $q->where('fcm_token', $fcmToken);
                    if ($hasDeviceId) {
                        $q->orWhere('device_id', $deviceId);
                    }
                })
                ->orderByDesc('id')
                ->first();

            if ($row) {
                $row->fill($values)->save();
            } else {
                $row = DeviceToken::query()->create($values);
            }

            return response()->json([
                'success' => true,
                'message' => 'Device token saved.',
                'data' => [
                    'id' => $row->id,
                    'partner_id' => $row->partner_id,
                    'device_id' => $hasDeviceId ? $row->device_id : $deviceId,
                    'platform' => $row->platform,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('device_token_save_failed', [
                'partner_id' => $partnerId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save device token.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'partner_id' => 'required|integer|min:1',
            'device_id' => 'nullable|string|max:191',
            'fcm_token' => 'nullable|string|min:10',
        ]);

        $query = DeviceToken::query()->where('partner_id', (int) $data['partner_id']);
        $hasDeviceId = Schema::connection('pgsql_auth')->hasColumn('device_tokens', 'device_id');

        if ($hasDeviceId && !empty($data['device_id'])) {
            $query->where('device_id', trim($data['device_id']));
        } elseif (!empty($data['fcm_token'])) {
            $query->where('fcm_token', trim($data['fcm_token']));
        } elseif (!empty($data['device_id'])) {
            $query->where('device_name', trim($data['device_id']));
        } else {
            return response()->json([
                'success' => false,
                'message' => 'device_id or fcm_token is required.',
            ], 422);
        }

        $updated = $query->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => $updated ? 'Device token removed.' : 'Token not found.',
            'data' => ['updated' => (int) $updated],
        ]);
    }

    public function testPush(Request $request, FirebasePushService $push): JsonResponse
    {
        $data = $request->validate([
            'partner_id' => 'required|integer|min:1',
            'title' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:500',
        ]);

        $partnerId = (int) $data['partner_id'];
        $tokenCount = DeviceToken::query()
            ->where('partner_id', $partnerId)
            ->where('is_active', true)
            ->count();

        $credentialsPath = (string) config('services.firebase.credentials', '');
        $projectId = (string) config('services.firebase.project_id', '');
        $credentialsOk = $credentialsPath !== '' && is_file($credentialsPath);

        $fcmError = null;
        try {
            $sent = $push->sendToPartner(
                $partnerId,
                trim((string) ($data['title'] ?? 'Tizzy')) ?: 'Tizzy',
                trim((string) ($data['body'] ?? 'Push notifications are working.')) ?: 'Test',
                ['type' => 'test_push']
            );
            $fcmError = $push->getLastError();
        } catch (\Throwable $e) {
            Log::warning('device_token_test_push_failed', [
                'partner_id' => $partnerId,
                'error' => $e->getMessage(),
            ]);
            $sent = 0;
            $fcmError = $e->getMessage();
        }

        $saProjectId = $push->credentialsProjectId();
        $reason = null;
        if ($sent <= 0) {
            if ($tokenCount === 0) {
                $reason = 'No active device token for this partner_id. Call /notifications/device-token first.';
            } elseif ($projectId === '') {
                $reason = 'FIREBASE_PROJECT_ID missing in .env';
            } elseif (!$credentialsOk) {
                $reason = 'Firebase service-account.json missing at FIREBASE_CREDENTIALS path.';
            } else {
                $reason = $fcmError ?: 'Tokens found but FCM send failed.';
            }
        }

        return response()->json([
            'success' => $sent > 0,
            'message' => $sent > 0 ? 'Test push sent.' : ($reason ?? 'No tokens sent.'),
            'data' => [
                'sent_count' => $sent,
                'token_count' => $tokenCount,
                'firebase_project_id' => $projectId,
                'service_account_project_id' => $saProjectId,
                'credentials_ok' => $credentialsOk,
                'fcm_error' => $fcmError,
            ],
        ], $sent > 0 ? 200 : 422);
    }
}
