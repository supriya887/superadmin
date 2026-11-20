<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmEmployeePermission;
use App\Models\CrmPersonalAccessToken;
use App\Models\CrmUser;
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
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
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
                ],
                // Auth user's role with permissions (CRM header / menu)
                'role' => $role !== '' ? $role : null,
                'role_label' => $roleLabel,
                'permissions' => $this->loginPermissionsForUser($user),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Partner-style permission rows for the logged-in CRM employee
     * (role defaults + employee override when set).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loginPermissionsForUser(CrmUser $user): array
    {
        $role = trim((string) ($user->role ?? ''));
        $saved = [];
        if ($role !== '') {
            $saved = CrmEmployeePermission::query()
                ->where('role', $role)
                ->first()?->permissions ?? [];
        }

        $roleMatrix = $this->crmPermissionMatrix($saved);
        $override = $saved['_employee_overrides'][(string) $user->id] ?? null;
        $matrix = is_array($override)
            ? $this->crmPermissionMatrix(array_replace_recursive($roleMatrix, $override))
            : $roleMatrix;

        $rows = [];
        $moduleId = 1;
        foreach ($this->crmPermissionCatalog() as $groupKey => $group) {
            foreach ($group['items'] as $itemKey => $itemName) {
                $flags = $matrix[$groupKey][$itemKey] ?? [];
                $rows[] = [
                    'module_id' => $moduleId++,
                    'module_key' => (string) $itemKey,
                    'module_name' => (string) $itemName,
                    'group_name' => (string) $group['label'],
                    'role' => $role !== '' ? $role : null,
                    'is_visible_view' => true,
                    'is_visible_add' => true,
                    'is_visible_edit' => true,
                    'is_visible_delete' => true,
                    'can_view' => (bool) ($flags['view'] ?? false),
                    'can_add' => (bool) ($flags['add'] ?? false),
                    'can_edit' => (bool) ($flags['edit'] ?? false),
                    'can_delete' => (bool) ($flags['delete'] ?? false),
                ];
            }
        }

        return $rows;
    }

    /**
     * Same CRM modules as Employee Permissions screen.
     *
     * @return array<string, array{label: string, items: array<string, string>}>
     */
    protected function crmPermissionCatalog(): array
    {
        // Same minimal set as EmployeeController::permissionModules()
        return [
            'dashboard' => ['label' => 'Dashboard', 'items' => [
                'dashboard' => 'Dashboard',
            ]],
            'leads' => ['label' => 'Leads', 'items' => [
                'leads' => 'Leads',
                'jd_leads' => 'JD Leads',
                'exhibition_leads' => 'Exhibition Leads',
                'import_leads' => 'Import Leads',
            ]],
            'follow_up' => ['label' => 'Follow Up', 'items' => [
                'follow_ups' => 'Follow Ups',
            ]],
            'quotations' => ['label' => 'Quotations', 'items' => [
                'quotations' => 'Quotations',
                'discount_approval' => 'Discount Approval',
                'update_status_of_invoice_and_quotation' => 'Update Status of Invoice and Quotation',
            ]],
            'deals' => ['label' => 'CRM Deals', 'items' => [
                'crm_deals' => 'CRM Deals',
            ]],
            'reports' => ['label' => 'Reports', 'items' => [
                'reports' => 'Reports',
            ]],
            'manage' => ['label' => 'Manage', 'items' => [
                'employees' => 'Employees',
                'employee_permissions' => 'Employee Permissions',
                'attendance_overview' => 'Attendance Overview',
                'services_providers' => 'Services & Providers',
                'crm_settings' => 'CRM Settings',
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, array<string, array<string, bool>>>
     */
    protected function crmPermissionMatrix(array $values = []): array
    {
        $permissions = [];
        foreach ($this->crmPermissionCatalog() as $groupKey => $group) {
            foreach ($group['items'] as $itemKey => $itemLabel) {
                foreach (['view', 'add', 'edit', 'delete'] as $action) {
                    $permissions[$groupKey][$itemKey][$action] =
                        (bool) ($values[$groupKey][$itemKey][$action] ?? false);
                }
            }
        }

        return $permissions;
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

    public function logout(Request $request)
    {
        try {
            $accessToken = CrmPersonalAccessToken::findFromRequest($request);

            if ($accessToken) {
                $accessToken->delete();
            }

            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully.',
                'data' => null,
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

            return response()->json([
                'success' => true,
                'message' => 'Profile retrieved successfully.',
                'data' => [
                    'profile' => $this->profilePayload($user),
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
                ],
            ], 422);
        }

        $user->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => [
                'profile' => $this->profilePayload($user->fresh()),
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
            'jd_lead_assign' => $user->jd_lead_assign,
            'avatar' => $user->avatar ?: $user->profile_image,
            'avatar_url' => $user->avatar_url,
            'last_login_at' => $user->last_login_at,
            'ip_address' => $user->ip_address,
            'created_at' => $user->created_at,
        ];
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