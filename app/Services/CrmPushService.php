<?php

namespace App\Services;

use App\Models\CrmDeviceToken;
use App\Models\CrmUser;
use Illuminate\Support\Facades\Log;

/**
 * Push notifications for the CRM mobile app (own Firebase project: services.firebase_crm).
 * Never throws — a failed push must not break CRM actions.
 */
class CrmPushService extends FirebasePushService
{
    protected string $configKey = 'firebase_crm';

    /** @return int number of devices the push was sent to */
    public function sendToCrmUser(int $userId, string $title, string $body, array $data = [], string $userType = 'crm'): int
    {
        if ($userId <= 0 || trim($title) === '') {
            return 0;
        }

        return $this->sendToDevices($title, $body, $data, function ($query) use ($userId, $userType) {
            $query->where('crm_user_id', $userId)->where('user_type', $userType);
        });
    }

    /** Push to every super admin browser (optionally skipping one admin, e.g. the sender). */
    public function sendToAdmins(string $title, string $body, array $data = [], int $exceptAdminId = 0): int
    {
        if (trim($title) === '') {
            return 0;
        }

        return $this->sendToDevices($title, $body, $data, function ($query) use ($exceptAdminId) {
            $query->where('user_type', 'admin');
            if ($exceptAdminId > 0) {
                $query->where('crm_user_id', '!=', $exceptAdminId);
            }
        });
    }

    protected function sendToDevices(string $title, string $body, array $data, \Closure $scope): int
    {
        try {
            CrmDeviceToken::ensureTable();
            $query = CrmDeviceToken::query()->where('is_active', true);
            $scope($query);
            $tokens = $query->pluck('fcm_token')
                ->filter(fn ($t) => is_string($t) && trim($t) !== '')
                ->unique()
                ->values();

            $sent = 0;
            foreach ($tokens as $token) {
                if ($this->sendToToken((string) $token, $title, $body, $data)) {
                    $sent++;
                }
            }

            return $sent;
        } catch (\Throwable $e) {
            Log::warning('CRM push failed', ['error' => $e->getMessage()]);

            return 0;
        }
    }

    /** Push to several CRM users (skips duplicates). */
    public function sendToCrmUsers(array $userIds, string $title, string $body, array $data = []): int
    {
        $sent = 0;
        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $userId) {
            $sent += $this->sendToCrmUser((int) $userId, $title, $body, $data);
        }

        return $sent;
    }

    /** assigned_to can be a user id, name or email. */
    public function userIdFromAssignee($assigned): int
    {
        $raw = trim((string) ($assigned ?? ''));
        if ($raw === '') {
            return 0;
        }
        try {
            if (ctype_digit($raw)) {
                return (int) CrmUser::query()->where('id', (int) $raw)->value('id');
            }

            return (int) CrmUser::query()
                ->where(function ($q) use ($raw) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($raw)])
                        ->orWhereRaw('LOWER(TRIM(email)) = ?', [strtolower($raw)]);
                })
                ->value('id');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    protected function markTokenUsed(string $fcmToken): void
    {
        CrmDeviceToken::query()->where('fcm_token', $fcmToken)->update(['last_used_at' => now()]);
    }

    protected function markTokenInactive(string $fcmToken): void
    {
        CrmDeviceToken::query()->where('fcm_token', $fcmToken)->update(['is_active' => false]);
    }
}
