<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\AdminUserCreation;
use App\Models\CrmUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function profile()
    {
        $user = $this->resolveProfileUser();

        return view('superadmin.crm.profile.index', compact('user'));
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'user_name' => 'required|string|max:255',
        ]);

        $name = trim($data['user_name']);
        $admin = AdminUserCreation::find(session('userId'));
        $crm = $this->findCrmUserForSession($admin);

        if ($crm) {
            $crm->update(['name' => $name]);
        }

        if ($admin) {
            $admin->update(['user_name' => $name]);
            session(['userName' => $admin->user_name]);
        } else {
            session(['userName' => $name]);
        }

        return back()->with('success', 'Profile updated.');
    }

    public function settings()
    {
        return view('superadmin.crm.profile.settings');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required',
            'password' => 'required|min:6|confirmed',
        ]);

        $admin = AdminUserCreation::find(session('userId'));
        $crm = $this->findCrmUserForSession($admin);

        if ($crm) {
            if (!Hash::check($data['current_password'], $crm->password)
                && (string) $crm->password !== (string) $data['current_password']) {
                return back()->withErrors(['current_password' => 'Wrong current password.']);
            }
            $crm->update(['password' => Hash::make($data['password'])]);
        } elseif ($admin) {
            if ((string) $admin->password !== (string) $data['current_password']) {
                return back()->withErrors(['current_password' => 'Wrong current password.']);
            }
            $admin->update(['password' => $data['password']]);
        } else {
            return back()->withErrors(['current_password' => 'Please login again.']);
        }

        return back()->with('success', 'Password updated.');
    }

    /**
     * Unified profile for the CRM web UI.
     * Prefer crm_users (email / mobile / role) when a matching employee exists;
     * otherwise fall back to the logged-in admin session user.
     */
    protected function resolveProfileUser(): object
    {
        $admin = AdminUserCreation::find(session('userId'));
        $sessionName = trim((string) session('userName', ''));
        $sessionRole = trim((string) session('userRole', ''));
        $crm = $this->findCrmUserForSession($admin);

        if ($crm) {
            $role = trim((string) ($crm->role ?? '')) ?: $sessionRole;

            return (object) [
                'id' => $crm->id,
                'name' => $crm->name,
                'user_name' => $crm->name,
                'email' => $crm->email,
                'mobile' => $crm->mobile,
                'role' => $role !== '' ? $role : 'Admin',
                'source' => 'crm',
            ];
        }

        $name = $admin?->user_name ?: ($sessionName !== '' ? $sessionName : 'Admin');
        // admin_user_creation.role is often a numeric role id — prefer session label
        $role = $sessionRole !== ''
            ? $sessionRole
            : (string) ($admin?->role ?? 'Admin');

        return (object) [
            'id' => $admin?->id,
            'name' => $name,
            'user_name' => $name,
            'email' => data_get($admin, 'email'),
            'mobile' => data_get($admin, 'mobile') ?: data_get($admin, 'phone'),
            'role' => $role,
            'source' => 'admin',
        ];
    }

    protected function findCrmUserForSession(?AdminUserCreation $admin): ?CrmUser
    {
        $email = strtolower(trim((string) data_get($admin, 'email', '')));
        if ($email !== '') {
            $byEmail = CrmUser::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->first();
            if ($byEmail) {
                return $byEmail;
            }
        }

        $names = array_values(array_unique(array_filter([
            trim((string) session('userName', '')),
            trim((string) ($admin?->user_name ?? '')),
        ])));

        foreach ($names as $name) {
            $crm = CrmUser::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($name)])
                ->first();
            if ($crm) {
                return $crm;
            }
        }

        // Same numeric id in both DBs (when used that way)
        if ($admin?->id) {
            $byId = CrmUser::find($admin->id);
            if ($byId) {
                return $byId;
            }
        }

        return null;
    }
}
