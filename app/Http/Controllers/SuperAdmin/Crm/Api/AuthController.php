<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdmin\Crm\ChatController as CrmChatController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController;
use App\Models\CrmPersonalAccessToken;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Support\CrmPermissions;
use App\Traits\ScopesCrmOwnData;
use Carbon\Carbon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

class AuthController extends Controller
{
    use ScopesCrmOwnData;

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
            // Frontend: web | app (also accepts platform / device)
            'source' => 'nullable|string|in:web,app',
            'platform' => 'nullable|string|in:web,app',
            'device' => 'nullable|string|in:web,app',
        ]);

        $email = strtolower(trim($request->email));

        $user = CrmUser::whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (!$user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is ' . $user->status . '.',
            ], 403);
        }

        $user->update([
            'last_login_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        // Create CRM token in pgsql_crm.
        $token = $this->createCrmToken($user);

        $role = trim((string) ($user->role ?? ''));
        $roleLabel = $role !== ''
            ? ucwords(str_replace('_', ' ', $role))
            : null;

        if ($role !== '') {
            CrmPermissions::ensureRoleDefaults([$role]);
        }

        $companyLogoUrl = $this->companyLogoPayload()['url'] ?? null;

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'number' => $user->mobile,
                    'role' => $role !== '' ? $role : null,
                    'role_label' => $roleLabel,
                    'status' => $user->status,
                    'shift_start' => substr((string) ($user->shift_start ?? \App\Models\CrmAttendanceSession::DUTY_START), 0, 5),
                    'shift_end' => substr((string) ($user->shift_end ?? \App\Models\CrmAttendanceSession::DUTY_END), 0, 5),
                ],
                // Auth user's role with permissions (CRM header / menu)
                'role' => $role !== '' ? $role : null,
                'role_label' => $roleLabel,
                'permissions' => $this->loginPermissionsForUser($user),
                // Quick flags for React menus
                // Tab under Quotations
                // Quotations → Discount Status tab (employees)
                'can_discount_status' => CrmPermissions::canViewDiscountStatus($user),
                // Sidebar Discount Approval (Admin only)
                'can_discount_approval' => CrmPermissions::canApproveDiscount($user),
                'can_send_invoice' => CrmPermissions::canSendInvoice($user),
                'can_crm_deals' => CrmPermissions::allows($user, 'crm_deals', 'view'),
                'company_logo' => $companyLogoUrl,
                'company_logo_url' => $companyLogoUrl,
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                // Pusher bootstrap for chat (no separate realtime-config API)
                'chat_realtime' => app(CrmChatController::class)->realtimeConfig(),
            ],
        ]);
    }

    protected function loginCanDiscountApproval(CrmUser $user): bool
    {
        // Sidebar only — not the Quotations tab
        return CrmPermissions::allows($user, 'discount_approval', 'view')
            || CrmPermissions::canApproveDiscount($user);
    }

    /**
     * Partner-style permission rows for the logged-in CRM employee
     * (role defaults + employee override when set).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loginPermissionsForUser(CrmUser $user): array
    {
        return CrmPermissions::loginRows($user);
    }

    protected function crmPermissionCatalog(): array
    {
        return CrmPermissions::catalog();
    }

    protected function crmPermissionMatrix(array $values = [], bool $default = true): array
    {
        return CrmPermissions::matrix($values, $default);
    }

    protected function crmResolvePermissions(array $saved, $employeeId = null, ?string $role = null): array
    {
        return CrmPermissions::resolve($role, $employeeId, $saved);
    }

    /**
     * Create CRM Sanctum token using pgsql_crm.
     */
    private function createCrmToken(CrmUser $user): NewAccessToken
    {
        $plainTextToken = Str::random(40);

        $accessToken = new CrmPersonalAccessToken();

        $accessToken->forceFill([
            'tokenable_type' => CrmUser::class,
            'tokenable_id' => $user->getKey(),
            'name' => 'crm-auth-token',
            'token' => hash('sha256', $plainTextToken),
            'abilities' => ['*'],
        ]);

        $accessToken->save();

        return new NewAccessToken(
            $accessToken,
            $accessToken->getKey() . '|' . $plainTextToken
        );
    }

    /** Stop push on logout: only this device if device_id / fcm_token is sent, else all of the user's devices. */
    protected function deactivatePushTokens(?int $userId, Request $request): void
    {
        if (!$userId) {
            return;
        }

        try {
            \App\Models\CrmDeviceToken::ensureTable();
            $query = \App\Models\CrmDeviceToken::query()->where('crm_user_id', $userId)->where('user_type', 'crm');
            if ($request->filled('device_id')) {
                $query->where('device_id', trim((string) $request->input('device_id')));
            } elseif ($request->filled('fcm_token')) {
                $query->where('fcm_token', trim((string) $request->input('fcm_token')));
            }
            $query->update(['is_active' => false]);
        } catch (\Throwable $e) {
            Log::warning('CRM logout: could not deactivate push tokens', ['error' => $e->getMessage()]);
        }
    }

    public function logout(Request $request)
    {
        try {
            $user = $request->user();
            $accessToken = CrmPersonalAccessToken::findFromRequest($request);

            if (!$accessToken && $user && method_exists($user, 'currentAccessToken')) {
                $current = $user->currentAccessToken();
                if ($current instanceof CrmPersonalAccessToken) {
                    $accessToken = $current;
                }
            }

            $userId = $accessToken
                ? (int) $accessToken->tokenable_id
                : ($user ? (int) $user->getKey() : null);
            $logoutAt = now();

            if ($accessToken) {
                $accessToken->delete();
            }

            $this->deactivatePushTokens($userId, $request);

            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully.',
                'data' => [
                    'user_id' => $userId,
                    'logout_at' => $logoutAt ? $logoutAt->toIso8601String() : now()->toIso8601String(),
                    'logout_time' => ($logoutAt ?: now())->format('h:i A'),
                    'logout_date' => ($logoutAt ?: now())->format('d M Y'),
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('CRM Logout Error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    public function forgotPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email|exists:pgsql_crm.crm_users,email',
            ], [
                'email.exists' => 'No account found with this email address.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                    'data' => null,
                ], 422);
            }

            $user = CrmUser::where('email', $request->email)->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'No account found with this email address.',
                    'data' => null,
                ], 404);
            }

            if (!$user->isActive()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account is ' . $user->status . '. Please contact administrator.',
                    'data' => null,
                ], 403);
            }

            $status = Password::broker('crm_users')->sendResetLink([
                'email' => $request->email,
            ]);

            if ($status === Password::RESET_LINK_SENT) {
                return response()->json([
                    'success' => true,
                    'message' => 'Password reset link sent to your email.',
                    'data' => null,
                ], 200);
            }

            Log::warning('CRM Forgot Password Failed', [
                'email' => $request->email,
                'status' => $status,
            ]);

            return response()->json([
                'success' => false,
                'message' => __($status),
                'data' => null,
            ], 400);

        } catch (\Exception $e) {
            Log::error('CRM Forgot Password Error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    public function resetPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email|exists:pgsql_crm.crm_users,email',
                'token' => 'required|string',
                'password' => 'required|string|min:8|confirmed',
            ], [
                'email.exists' => 'No account found with this email address.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                    'data' => null,
                ], 422);
            }

            $user = CrmUser::where('email', $request->email)->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'No account found with this email address.',
                    'data' => null,
                ], 404);
            }

            $status = Password::broker('crm_users')->reset(
                [
                    'email' => $request->email,
                    'password' => $request->password,
                    'password_confirmation' => $request->password_confirmation,
                    'token' => $request->token,
                ],
                function ($user, $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                    ])->save();

                    event(new PasswordReset($user));
                }
            );

            if ($status === Password::PASSWORD_RESET) {
                return response()->json([
                    'success' => true,
                    'message' => 'Password reset successfully. You can now login with your new password.',
                    'data' => null,
                ], 200);
            }

            Log::warning('CRM Password Reset Failed', [
                'email' => $request->email,
                'status' => $status,
            ]);

            return response()->json([
                'success' => false,
                'message' => __($status),
                'data' => null,
            ], 400);

        } catch (\Exception $e) {
            Log::error('CRM Reset Password Error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    public function profile(Request $request)
    {
        try {
            $user = $request->user('crm');

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'data' => null,
                ], 401);
            }

            $logo = $this->companyLogoPayload();
            $companyProfile = $this->companyProfileSummary();

            $profile = $this->profilePayload($user);

            return response()->json([
                'success' => true,
                'message' => 'Profile retrieved successfully.',
                'data' => [
                    'profile' => $profile,
                    'followups_count' => (int) ($profile['followups_count'] ?? 0),
                    'followups' => $profile['followups'] ?? [
                        'overdue' => 0,
                        'today' => 0,
                        'total' => 0,
                        'all' => 0,
                    ],
                    'company_logo' => $logo['url'] ?? null,
                    'company_logo_url' => $logo['url'] ?? null,
                    'logo' => $logo,
                    'company_profile' => $companyProfile,
                    'request' => $this->profileUpdateRequestSchema(),
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('CRM Profile Error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user('crm');
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ], 401);
        }

        // If client posts password fields to profile/update, treat as change-password
        // (avoids "name field is required" when only changing password).
        if ($this->requestLooksLikePasswordChange($request)
            && !$request->filled('name')
            && !$request->hasFile('avatar')
            && !$request->hasFile('profile_image')) {
            return $this->changePassword($request);
        }

        // Email / number are read-only (display only) — ignore if sent
        $request->request->remove('email');
        $request->request->remove('mail');
        $request->request->remove('mobile');
        $request->request->remove('number');
        $request->request->remove('phone');

        $validated = $request->validate([
            'name' => 'sometimes|nullable|string|max:255',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
        ]);

        $payload = [];

        if (array_key_exists('name', $validated) && trim((string) $validated['name']) !== '') {
            $payload['name'] = trim($validated['name']);
        }

        if ($request->hasFile('avatar') || $request->hasFile('profile_image')) {
            $file = $request->file('avatar') ?? $request->file('profile_image');
            if ($file && $file->isValid()) {
                $filename = 'emp_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->storeAs('crm/employees', $filename, 'public');
                try {
                    $destDir = public_path('storage/crm/employees');
                    if (!file_exists($destDir)) {
                        @mkdir($destDir, 0777, true);
                    }
                    if (!file_exists($destDir . '/' . $filename)) {
                        @copy($file->getRealPath(), $destDir . '/' . $filename);
                    }
                } catch (\Throwable $e) {
                    // ignore copy errors
                }
                $payload['avatar'] = 'crm/employees/' . $filename;
                $payload['profile_image'] = 'crm/employees/' . $filename;
            }
        }

        if ($payload === []) {
            return response()->json([
                'success' => false,
                'message' => 'Nothing to update. Send name or avatar. Email and number cannot be changed.',
                'data' => [
                    'profile' => $this->profilePayload($user),
                    'request' => $this->profileUpdateRequestSchema(),
                ],
            ], 422);
        }

        $user->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => [
                'profile' => $this->profilePayload($user->fresh()),
                'company_profile' => $this->companyProfileSummary(),
                'request' => $this->profileUpdateRequestSchema(),
            ],
        ]);
    }

    public function account(Request $request)
    {
        $user = $request->user('crm');
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ], 401);
        }

        return response()->json([
            'success' => true,
            'message' => 'Account settings fetched successfully.',
            'data' => [
                'account' => $this->accountPayload($user),
            ],
        ]);
    }

    public function updateAccount(Request $request)
    {
        $user = $request->user('crm');
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ], 401);
        }

        // Email and number are read-only — use change-password for password updates
        if ($this->requestLooksLikePasswordChange($request)) {
            return $this->changePassword($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Email and number cannot be updated. Use change-password to update password.',
            'data' => [
                'account' => $this->accountPayload($user),
            ],
        ], 422);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user('crm');
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ], 401);
        }

        // Normalize aliases from mobile / web forms
        if (!$request->filled('current_password')) {
            $request->merge([
                'current_password' => $request->input('old_password')
                    ?? $request->input('currentPassword')
                    ?? $request->input('oldPassword'),
            ]);
        }
        if (!$request->filled('password')) {
            $request->merge([
                'password' => $request->input('new_password')
                    ?? $request->input('newPassword'),
            ]);
        }
        if (!$request->filled('password_confirmation')) {
            $request->merge([
                'password_confirmation' => $request->input('new_password_confirmation')
                    ?? $request->input('confirm_password')
                    ?? $request->input('newPasswordConfirmation'),
            ]);
        }

        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect.',
                'data' => null,
            ], 422);
        }

        $user->update([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
            'data' => null,
        ]);
    }

    protected function requestLooksLikePasswordChange(Request $request): bool
    {
        return $request->filled('current_password')
            || $request->filled('old_password')
            || $request->filled('currentPassword')
            || $request->filled('oldPassword')
            || $request->filled('new_password')
            || $request->filled('newPassword')
            || ($request->filled('password') && $request->filled('password_confirmation'));
    }

    protected function profilePayload(CrmUser $user): array
    {
        $role = trim((string) ($user->role ?? ''));
        $logo = $this->companyLogoPayload();
        $followups = $this->followupsCountForUser($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'number' => $user->mobile,
            'role' => $role !== '' ? $role : null,
            'role_label' => $role !== '' ? ucwords(str_replace('_', ' ', $role)) : null,
            'status' => $user->status,
            'manager' => $user->manager,
            'max_quot_discount' => $user->max_quot_discount,
            'shift_start' => substr((string) ($user->shift_start ?? \App\Models\CrmAttendanceSession::DUTY_START), 0, 5),
            'shift_end' => substr((string) ($user->shift_end ?? \App\Models\CrmAttendanceSession::DUTY_END), 0, 5),
            'jd_lead_assign' => $user->jd_lead_assign,
            'permissions' => $this->loginPermissionsForUser($user),
            'can_discount_status' => CrmPermissions::canViewDiscountStatus($user),
            'can_discount_approval' => CrmPermissions::canApproveDiscount($user),
            'can_send_invoice' => CrmPermissions::canSendInvoice($user),
            'can_crm_deals' => CrmPermissions::allows($user, 'crm_deals', 'view'),
            // Sidebar-style badge: overdue + today (scoped to own / team)
            'followups_count' => $followups['total'],
            'followups' => $followups,
            'avatar' => $user->avatar ?: $user->profile_image,
            'avatar_url' => $user->avatar_url,
            'company_logo' => $logo['url'] ?? null,
            'company_logo_url' => $logo['url'] ?? null,
            'logo' => $logo,
            'company_profile' => $this->companyProfileSummary(),
            'last_login_at' => $user->last_login_at,
            'ip_address' => $user->ip_address,
            'created_at' => $user->created_at,
        ];
    }

    /** Company logo + PDF summary for profile responses. */
    protected function companyProfileSummary(): array
    {
        $logo = $this->companyLogoPayload();

        return [
            'logo' => [
                'exists' => (bool) ($logo['exists'] ?? false),
                'is_custom' => (bool) ($logo['is_custom'] ?? false),
                'name' => $logo['name'] ?? null,
                'url' => $logo['url'] ?? null,
                'updated_at' => $logo['updated_at'] ?? null,
                'source' => $logo['source'] ?? null,
            ],
            'pdf' => [
                'exists' => (bool) CompanyProfileController::absolutePath(),
                'name' => CompanyProfileController::downloadName(),
                'url' => CompanyProfileController::publicUrl(),
                'download_name' => CompanyProfileController::downloadName(),
                'extension' => 'pdf',
                'mime' => 'application/pdf',
                'public_url' => CompanyProfileController::publicUrl(),
            ],
            'manage_url' => url('/api/crm/settings/company-profile'),
        ];
    }

    /** Multipart / JSON keys for POST /api/crm/profile/update. */
    protected function profileUpdateRequestSchema(): array
    {
        return [
            'method' => 'POST',
            'url' => url('/api/crm/profile/update'),
            'content_type' => 'multipart/form-data (or JSON if no file)',
            'fields' => [
                [
                    'key' => 'name',
                    'type' => 'text',
                    'required' => false,
                    'max' => 255,
                ],
                [
                    'key' => 'avatar',
                    'type' => 'file',
                    'required' => false,
                    'aliases' => ['profile_image'],
                    'mimes' => ['jpeg', 'png', 'jpg', 'gif', 'webp', 'svg'],
                    'max_mb' => 5,
                ],
            ],
            'readonly' => ['email', 'mobile', 'number'],
            'notes' => 'Email and number cannot be changed. Send name and/or avatar.',
        ];
    }

    /**
     * Follow-up badge counts for profile (same scope as CRM follow-ups list).
     *
     * @return array{overdue:int,today:int,total:int,all:int}
     */
    protected function followupsCountForUser(CrmUser $user): array
    {
        try {
            $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
            $todayStart = Carbon::now($tz)->startOfDay();
            $todayEnd = Carbon::now($tz)->endOfDay();

            $query = Lead::query()->whereNotNull('follow_up_date');
            if ($this->crmSeesAll($user)) {
                // all records
            } elseif ($this->crmSeesTeam($user)) {
                $query->forTeam($user);
            } else {
                $query->forEmployee($user);
            }

            $overdue = (clone $query)->where('follow_up_date', '<', $todayStart)->count();
            $today = (clone $query)->whereBetween('follow_up_date', [$todayStart, $todayEnd])->count();
            $all = (clone $query)->count();

            return [
                'overdue' => $overdue,
                'today' => $today,
                'total' => $overdue + $today,
                'all' => $all,
            ];
        } catch (\Throwable $e) {
            Log::warning('CRM profile followups count failed', ['error' => $e->getMessage()]);

            return [
                'overdue' => 0,
                'today' => 0,
                'total' => 0,
                'all' => 0,
            ];
        }
    }

    /** CRM company branding logo (settings upload or default). */
    protected function companyLogoPayload(): array
    {
        try {
            return CompanyProfileController::logoPayload();
        } catch (\Throwable $e) {
            return [
                'exists' => false,
                'is_custom' => false,
                'url' => CompanyProfileController::logoPublicUrl(),
                'name' => null,
                'updated_at' => null,
                'source' => null,
            ];
        }
    }

    protected function accountPayload(CrmUser $user): array
    {
        $role = trim((string) ($user->role ?? ''));

        return [
            'id' => $user->id,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'number' => $user->mobile,
            'role' => $role !== '' ? $role : null,
            'role_label' => $role !== '' ? ucwords(str_replace('_', ' ', $role)) : null,
            'status' => $user->status,
            'last_login_at' => $user->last_login_at,
            'ip_address' => $user->ip_address,
        ];
    }
}