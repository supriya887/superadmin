<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmDeviceToken;
use App\Services\CrmPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** FCM device tokens for the CRM mobile app. */
class PushTokenController extends Controller
{
    /**
     * POST /api/crm/device-token
     * Body: device_id, fcm_token, platform=android|ios|web, device_name?
     */
    /** Who is calling: CRM employee (token / crm session) or super admin (web session). */
    protected function owner(Request $request): ?array
    {
        $user = $request->user('crm') ?: auth('crm')->user();
        if ($user) {
            return ['id' => (int) $user->id, 'type' => 'crm'];
        }

        $adminId = (int) session('userId');

        return $adminId > 0 ? ['id' => $adminId, 'type' => 'admin'] : null;
    }

    public function store(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $data = $request->validate([
            'device_id' => 'required|string|max:191',
            'fcm_token' => 'required|string|min:10',
            'platform' => 'required|string|in:android,ios,web',
            'device_name' => 'nullable|string|max:120',
        ]);

        CrmDeviceToken::ensureTable();

        // Same token can only belong to one user (e.g. after logout/login on one phone).
        CrmDeviceToken::query()
            ->where('fcm_token', trim($data['fcm_token']))
            ->where(function ($q) use ($owner) {
                $q->where('crm_user_id', '!=', $owner['id'])->orWhere('user_type', '!=', $owner['type']);
            })
            ->delete();

        $row = CrmDeviceToken::query()
            ->where('crm_user_id', $owner['id'])
            ->where('user_type', $owner['type'])
            ->where(function ($q) use ($data) {
                $q->where('device_id', trim($data['device_id']))
                    ->orWhere('fcm_token', trim($data['fcm_token']));
            })
            ->orderByDesc('id')
            ->first();

        $values = [
            'crm_user_id' => $owner['id'],
            'user_type' => $owner['type'],
            'device_id' => trim($data['device_id']),
            'fcm_token' => trim($data['fcm_token']),
            'platform' => strtolower($data['platform']),
            'device_name' => $data['device_name'] ?? null,
            'is_active' => true,
            'last_used_at' => now(),
        ];

        $row = $row ? tap($row)->update($values) : CrmDeviceToken::query()->create($values);

        return response()->json([
            'success' => true,
            'message' => 'Device token saved.',
            'data' => [
                'id' => (int) $row->id,
                'device_id' => $row->device_id,
                'platform' => $row->platform,
            ],
        ]);
    }

    /**
     * POST /api/crm/device-token/remove
     * Body: device_id or fcm_token
     */
    public function destroy(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $data = $request->validate([
            'device_id' => 'nullable|string|max:191',
            'fcm_token' => 'nullable|string|min:10',
        ]);
        if (empty($data['device_id']) && empty($data['fcm_token'])) {
            return response()->json(['success' => false, 'message' => 'device_id or fcm_token is required.'], 422);
        }

        CrmDeviceToken::ensureTable();
        $query = CrmDeviceToken::query()
            ->where('crm_user_id', $owner['id'])
            ->where('user_type', $owner['type']);
        if (!empty($data['device_id'])) {
            $query->where('device_id', trim($data['device_id']));
        } else {
            $query->where('fcm_token', trim($data['fcm_token']));
        }

        return response()->json([
            'success' => true,
            'message' => 'Device token removed.',
            'data' => ['removed' => $query->update(['is_active' => false])],
        ]);
    }

    /** GET /crm/firebase-messaging-sw.js — service worker for browser push (config from .env). */
    public function serviceWorker()
    {
        $web = (array) config('services.firebase_crm.web', []);
        $config = json_encode([
            'apiKey' => $web['api_key'] ?? '',
            'projectId' => config('services.firebase_crm.project_id'),
            'messagingSenderId' => $web['sender_id'] ?? '',
            'appId' => $web['app_id'] ?? '',
        ]);

        $js = "importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js');\n"
            . "importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js');\n"
            . "firebase.initializeApp({$config});\n"
            . "firebase.messaging();\n";

        return response($js, 200, [
            'Content-Type' => 'application/javascript',
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * POST /api/crm/device-token/test-push
     * Sends a test push to the logged-in user's devices.
     */
    public function test(Request $request, CrmPushService $push): JsonResponse
    {
        $user = $request->user('crm') ?: auth('crm')->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        CrmDeviceToken::ensureTable();
        $tokenCount = CrmDeviceToken::query()
            ->where('crm_user_id', (int) $user->id)
            ->where('user_type', 'crm')
            ->where('is_active', true)
            ->count();

        $sent = $push->sendToCrmUser(
            (int) $user->id,
            trim((string) $request->input('title', 'Tizzy CRM')) ?: 'Tizzy CRM',
            trim((string) $request->input('body', 'Push notifications are working.')) ?: 'Test',
            ['type' => 'test_push']
        );

        $reason = null;
        if ($sent <= 0) {
            $reason = $tokenCount === 0
                ? 'No active device token. Call /api/crm/device-token first.'
                : ($push->getLastError() ?: 'FCM send failed.');
        }

        return response()->json([
            'success' => $sent > 0,
            'message' => $sent > 0 ? 'Test push sent.' : $reason,
            'data' => [
                'sent_count' => $sent,
                'token_count' => $tokenCount,
                'fcm_error' => $push->getLastError(),
            ],
        ], $sent > 0 ? 200 : 422);
    }
}
