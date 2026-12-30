<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmAttendanceSession;
use App\Models\CrmDesignation;
use App\Models\CrmUser;
use App\Models\CrmEmployeePermission;
use App\Support\CrmPermissions;
use App\Models\Lead;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class EmployeeController extends Controller
{
    /**
     * Roles from CRM Settings → Designation (name => name).
     *
     * @return array<string, string>
     */
    protected function designationRoleOptions(?string $includeRole = null): array
    {
        $roles = [];
        try {
            $query = CrmDesignation::query()->orderBy('name');
            if (Schema::connection('pgsql_crm')->hasColumn('crm_designations', 'status')) {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereIn('status', ['active', 'Active', '1', 1]);
                });
            }
            foreach ($query->get(['name']) as $row) {
                $name = trim((string) $row->name);
                if ($name !== '') {
                    $roles[$name] = $name;
                }
            }
        } catch (\Throwable $e) {
            $roles = [];
        }

        // Always offer Admin for employee create/edit (system role).
        $hasAdmin = collect($roles)->contains(
            fn ($label, $key) => strcasecmp((string) $key, 'admin') === 0
                || strcasecmp((string) $label, 'admin') === 0
        );
        if (!$hasAdmin) {
            $roles = ['admin' => 'Admin'] + $roles;
        }

        $includeRole = trim((string) $includeRole);
        if ($includeRole !== '' && !isset($roles[$includeRole])) {
            // Keep current employee role visible even if designation was removed
            $roles[$includeRole] = $this->roleLabel($includeRole);
        }

        return $roles;
    }

    /**
     * Drop legacy role CHECK so Admin / CRM designations can be stored.
     */
    protected function ensureCrmUsersRoleFlexible(): void
    {
        try {
            DB::connection('pgsql_crm')->statement(
                'ALTER TABLE crm_users DROP CONSTRAINT IF EXISTS crm_users_role_check'
            );
        } catch (\Throwable $e) {
            // ignore — column may already be unconstrained
        }
    }

    protected function ensureCrmUserColumn(string $column, string $type): void
    {
        try {
            DB::connection('pgsql_crm')->statement(
                'ALTER TABLE crm_users ADD COLUMN IF NOT EXISTS ' . $column . ' ' . $type
            );
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /** Display label for a stored role / designation name. */
    protected function roleLabel(?string $role): string
    {
        $role = trim((string) $role);
        if ($role === '') {
            return '—';
        }
        if (strcasecmp(str_replace(['_', '-'], '', $role), 'admin') === 0) {
            return 'Admin';
        }

        return ucwords(str_replace('_', ' ', $role));
    }

    /**
     * Manager dropdown: active CRM users with Sales Manager (or *Manager) role.
     *
     * @return list<string>
     */
    protected function salesManagerNames(?string $includeName = null): array
    {
        $query = CrmUser::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->where(function ($q) {
                // "Sales Manager", "sales_manager", etc.
                $q->whereRaw("LOWER(REPLACE(TRIM(COALESCE(role, '')), '_', ' ')) LIKE ?", ['%sales manager%'])
                    ->orWhereRaw("LOWER(REPLACE(TRIM(COALESCE(role, '')), '_', ' ')) = ?", ['manager']);
            })
            ->orderBy('name');

        try {
            if (Schema::connection('pgsql_crm')->hasColumn('crm_users', 'status')) {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereIn('status', ['active', 'Active', '1', 1]);
                });
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $names = $query->pluck('name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $includeName = trim((string) $includeName);
        if ($includeName !== '' && !collect($names)->contains(fn ($n) => strcasecmp($n, $includeName) === 0)) {
            array_unshift($names, $includeName);
        }

        return $names;
    }

    /** Normalize submitted role to a CRM designation name when possible. */
    protected function resolveRoleValue(?string $role): string
    {
        $raw = trim((string) $role);
        if ($raw === '') {
            return '';
        }

        // Canonical system Admin role (matches CrmUser::isAdmin()).
        if (strcasecmp(str_replace(['_', '-'], '', $raw), 'admin') === 0) {
            return 'admin';
        }

        $options = $this->designationRoleOptions();
        foreach ($options as $value => $name) {
            $canonical = is_numeric($value) ? (string) $name : (string) $value;
            if (strcasecmp($canonical, $raw) === 0 || strcasecmp((string) $name, $raw) === 0) {
                return $canonical;
            }
            // Allow slug form matching designation name ("sales_executive" → "Sales Executive")
            if (strcasecmp(str_replace(' ', '_', strtolower($canonical)), str_replace(' ', '_', strtolower($raw))) === 0) {
                return $canonical;
            }
        }

        return $raw;
    }

    protected function permissionModules(): array
    {
        return CrmPermissions::catalog();
    }

    /**
     * Build the permission grid.
     * $default = true  → all ON (admin)
     * $default = false → saving form (unchecked boxes = OFF)
     */
    protected function permissionMatrix(array $values = [], bool $default = true): array
    {
        return CrmPermissions::matrix($values, $default);
    }

    /** What this role (and optional employee) can do right now. */
    protected function resolvePermissions(array $saved, $employeeId = null, ?string $role = null): array
    {
        return CrmPermissions::resolve($role, $employeeId, $saved);
    }

    /** True for system roles that must not appear on the permissions page / API. */
    protected function isRestrictedPermissionRole(?string $role): bool
    {
        return CrmPermissions::isAdminRole($role);
    }

    protected function canManageDiscountApprovalPermission(): bool
    {
        $actor = request()->user('crm') ?: auth('crm')->user();

        return $actor instanceof CrmUser
            && CrmPermissions::isAdminRole($actor->role ?? null);
    }

    /**
     * Preserve Discount Approval flags when a non-admin saves other permissions.
     *
     * @return array<string, bool>
     */
    protected function currentDiscountApprovalFlags(array $matrix): array
    {
        $flags = $matrix['quotations']['discount_approval'] ?? [];
        $protected = [];
        foreach (CrmPermissions::ACTIONS as $action) {
            $protected[$action] = (bool) ($flags[$action] ?? false);
        }

        return $protected;
    }

    /**
     * Restore the protected Discount Approval employee override after a reset/save.
     *
     * @param array<string, mixed> $saved
     * @param array<string, bool> $flags
     */
    protected function preserveEmployeeDiscountApproval(
        array &$saved,
        string $role,
        CrmUser $employee,
        array $flags
    ): void {
        $roleFlags = CrmPermissions::roleMatrix($role, $saved)['quotations']['discount_approval'] ?? [];
        $employeeKey = (string) $employee->id;
        $override = $saved['_employee_overrides'][$employeeKey] ?? [];

        foreach (CrmPermissions::ACTIONS as $action) {
            $roleValue = (bool) ($roleFlags[$action] ?? false);
            if ($roleValue === (bool) ($flags[$action] ?? false)) {
                unset($override['quotations']['discount_approval'][$action]);
            } else {
                $override['quotations']['discount_approval'][$action] = (bool) $flags[$action];
            }
        }

        if (empty($override['quotations']['discount_approval'])) {
            unset($override['quotations']['discount_approval']);
        }
        if (empty($override['quotations'])) {
            unset($override['quotations']);
        }
        if ($override === []) {
            unset($saved['_employee_overrides'][$employeeKey]);
        } else {
            $saved['_employee_overrides'][$employeeKey] = $override;
        }
        if (empty($saved['_employee_overrides'])) {
            unset($saved['_employee_overrides']);
        }
    }

    public function permissions(Request $request)
    {
        $allEmployees = CrmUser::query()->orderBy('name')->get([
            'id', 'name', 'email', 'role', 'avatar', 'profile_image',
        ])->filter(fn ($emp) => !$this->isRestrictedPermissionRole($emp->role ?? null))
            ->values();

        $roles = collect($this->designationRoleOptions())
            ->keys()
            ->merge($allEmployees->pluck('role')->filter())
            ->unique()
            ->filter(fn ($role) => !$this->isRestrictedPermissionRole($role))
            ->sortBy(function ($role) {
                // Sales Executive & Sales Manager first in the dropdown
                $family = CrmPermissions::roleFamily($role);
                $order = [
                    'sales_executive' => 0,
                    'sales_manager' => 1,
                    'order_team' => 2,
                    'account_team' => 3,
                ];

                return sprintf('%d-%s', $order[$family] ?? 9, strtolower((string) $role));
            })
            ->values();

        // Prefer explicit role query; employee pick can refine it
        $requestedEmployeeId = (int) $request->query('employee_id');
        $requestedRole = trim((string) $request->query('role', ''));
        $selectedRole = $requestedRole !== '' ? $requestedRole : null;

        if (!$selectedRole || !$roles->contains($selectedRole)) {
            // Case-insensitive match for "Customer Support" vs stored variants
            $matched = $roles->first(function ($role) use ($requestedRole) {
                return $requestedRole !== ''
                    && strcasecmp(trim((string) $role), $requestedRole) === 0;
            });
            $selectedRole = $matched ?: $roles->first();
        }

        // Employee override list = only employees of the selected role
        $employees = $allEmployees
            ->filter(function ($emp) use ($selectedRole) {
                return strcasecmp(trim((string) ($emp->role ?? '')), trim((string) $selectedRole)) === 0;
            })
            ->values();

        $selectedEmployee = $requestedEmployeeId > 0
            ? $employees->firstWhere('id', $requestedEmployeeId)
            : null;

        // If URL had an employee from another role, keep role and clear override
        if ($requestedEmployeeId > 0 && !$selectedEmployee) {
            $fromOtherRole = $allEmployees->firstWhere('id', $requestedEmployeeId);
            if ($fromOtherRole && (!$requestedRole || $requestedRole === '')) {
                $selectedRole = $fromOtherRole->role;
                $employees = $allEmployees
                    ->filter(fn ($emp) => strcasecmp(trim((string) ($emp->role ?? '')), trim((string) $selectedRole)) === 0)
                    ->values();
                $selectedEmployee = $employees->firstWhere('id', $requestedEmployeeId);
            }
        }

        $modules = $this->permissionModules();

        // Seed Sales Executive / Order / Account / Sales Manager defaults when missing
        CrmPermissions::ensureRoleDefaults($roles);

        $savedPermissions = $selectedRole
            ? CrmPermissions::savedForRole($selectedRole)
            : [];

        $hasEmployeeOverride = $selectedEmployee
            ? CrmPermissions::hasEmployeeOverride($savedPermissions, $selectedEmployee->id)
            : false;
        // Always resolve with employee id — override applies only when a diff exists
        $permissions = $this->resolvePermissions(
            $savedPermissions,
            $selectedEmployee?->id,
            $selectedRole
        );

        $roleFamily = CrmPermissions::roleFamily($selectedRole);
        $canApplyRecommended = in_array($roleFamily, [
            'sales_executive',
            'sales_manager',
            'order_team',
            'account_team',
        ], true);
        $canManageDiscountApproval = $this->canManageDiscountApprovalPermission();

        return view('superadmin.crm.employee.permissions', compact(
            'roles',
            'employees',
            'selectedRole',
            'selectedEmployee',
            'hasEmployeeOverride',
            'modules',
            'permissions',
            'roleFamily',
            'canApplyRecommended',
            'canManageDiscountApproval'
        ));
    }

    public function savePermissions(Request $request)
    {
        $validated = $request->validate([
            'role' => 'required_without:employee_id|nullable|string|max:100',
            'employee_id' => 'nullable|integer|exists:pgsql_crm.crm_users,id',
            'permissions' => 'nullable|array',
            'access' => 'nullable|array',
            'apply_recommended' => 'nullable|in:1',
            'reset_employee_override' => 'nullable|in:1',
        ]);

        $employee = !empty($validated['employee_id'])
            ? CrmUser::findOrFail($validated['employee_id'])
            : null;
        $role = $employee?->role ?? $this->resolveRoleValue($validated['role'] ?? '');
        if ($this->isRestrictedPermissionRole($role)) {
            return redirect()->route('crm.employee.permissions')
                ->with('error', 'Admin / Super Admin permissions cannot be edited here.');
        }
        $permissionRecord = CrmPermissions::firstOrNewForRole($role);
        $storedPermissions = is_array($permissionRecord->permissions) ? $permissionRecord->permissions : [];
        $canManageDiscountApproval = $this->canManageDiscountApprovalPermission();
        $protectedDiscountApproval = null;
        if (!$canManageDiscountApproval) {
            $currentMatrix = $employee
                ? CrmPermissions::resolve($role, $employee->id, $storedPermissions)
                : CrmPermissions::roleMatrix($role, $storedPermissions);
            $protectedDiscountApproval = $this->currentDiscountApprovalFlags($currentMatrix);
        }

        if ($request->boolean('apply_recommended')) {
            $fromForm = CrmPermissions::presetForRole($role);
            $message = 'Recommended permissions applied for ' . $this->roleLabel($role) . '.';
        } elseif ($request->has('access')) {
            $fromForm = CrmPermissions::matrixFromAccess($validated['access'] ?? [], $role);
            $message = $employee ? 'Employee override saved.' : 'Role permissions saved for all users.';
        } else {
            $fromForm = $this->permissionMatrix($validated['permissions'] ?? [], false);
            $message = $employee ? 'Employee override saved.' : 'Role permissions saved for all users.';
        }
        if ($protectedDiscountApproval !== null) {
            $fromForm['quotations']['discount_approval'] = $protectedDiscountApproval;
        }

        if ($employee) {
            $employeeKey = (string) $employee->id;
            if ($request->boolean('reset_employee_override')) {
                unset($storedPermissions['_employee_overrides'][$employeeKey]);
                if (empty($storedPermissions['_employee_overrides'])) {
                    unset($storedPermissions['_employee_overrides']);
                }
                $message = 'Employee now uses role defaults.';
            } else {
                // Store only differences vs role — role grants keep applying to everyone else
                $roleMatrix = CrmPermissions::roleMatrix($role, $storedPermissions);
                $diff = CrmPermissions::overrideDiff($roleMatrix, $fromForm);
                if ($diff === []) {
                    unset($storedPermissions['_employee_overrides'][$employeeKey]);
                    if (empty($storedPermissions['_employee_overrides'])) {
                        unset($storedPermissions['_employee_overrides']);
                    }
                    $message = 'Same as role defaults — employee inherits role permissions.';
                } else {
                    $storedPermissions['_employee_overrides'][$employeeKey] = $diff;
                    if (!$request->boolean('apply_recommended')) {
                        $message = 'Employee override saved (role defaults still apply for the rest).';
                    }
                }
            }
        } else {
            // Role save applies to every user of this role; keep only real per-user diffs
            $overrides = CrmPermissions::rebuildOverridesForRoleChange($role, $storedPermissions, $fromForm);
            $storedPermissions = $fromForm;
            if ($overrides !== []) {
                $storedPermissions['_employee_overrides'] = $overrides;
            }
            if (!$request->boolean('apply_recommended')) {
                $message = 'Role permissions saved for all ' . $this->roleLabel($role) . ' users.';
            }
        }

        if ($employee && $protectedDiscountApproval !== null) {
            $this->preserveEmployeeDiscountApproval(
                $storedPermissions,
                $role,
                $employee,
                $protectedDiscountApproval
            );
        }
        if ($protectedDiscountApproval !== null) {
            $message .= ' Discount Approval access can only be changed by an Admin.';
        }

        $permissionRecord->permissions = $storedPermissions;
        $permissionRecord->save();

        $routeParameters = ['role' => $role];
        if ($employee) {
            $routeParameters['employee_id'] = $employee->id;
        }

        return redirect()->route('crm.employee.permissions', $routeParameters)->with('success', $message);
    }

    /**
     * Display a listing of employees.
     */
    public function index(Request $request)
    {
        try {
            $query = CrmUser::query();

            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('mobile', 'ilike', "%{$search}%")
                        ->orWhere('role', 'ilike', "%{$search}%");
                });
            }

            if ($request->filled('status')) {
                $query->whereRaw('LOWER(status) = ?', [strtolower($request->status)]);
            }

            if ($request->filled('role')) {
                $query->whereRaw('LOWER(role) = ?', [strtolower($request->role)]);
            }

            if ($request->filled('from')) {
                $query->whereDate('created_at', '>=', $request->from);
            }

            if ($request->filled('to')) {
                $query->whereDate('created_at', '<=', $request->to);
            }

        $perPage = (int) $request->input('per_page', 10);
        if ($perPage <= 0) {
            $perPage = $query->count();
            $perPage = max($perPage, 1);
        }
        $perPage = min($perPage, 500);

        $employees = $query->latest('id')->paginate($perPage)->withQueryString();

        $employees->getCollection()->transform(function ($emp) {
            try {
                $emp->leads_count = Lead::query()->forEmployee($emp)->count();
            } catch (\Throwable $e) {
                $emp->leads_count = 0;
            }
            return $emp;
        });

        $totalEmployees = CrmUser::count();
        $activeEmployees = CrmUser::whereRaw("LOWER(COALESCE(status,'')) = 'active'")->count();
        } catch (\Exception $e) {
            $employees = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
            $totalEmployees = 0;
            $activeEmployees = 0;
        }

        // Count assigned leads dynamically from leads table
        $totalLeadsAssigned = 0;
        try {
            $totalLeadsAssigned = DB::connection('pgsql_crm')->table('leads')->whereNotNull('assigned_to')->count();
        } catch (\Throwable $e) {
            $totalLeadsAssigned = 0;
        }

        // Count pending tasks / followups dynamically from leads
        $pendingTasks = 0;
        try {
            $pendingTasks = DB::connection('pgsql_crm')->table('leads')->whereIn('status', ['new', 'in_progress', 'pending'])->count();
        } catch (\Throwable $e) {
            $pendingTasks = 0;
        }

        $summaryDate = Carbon::now()->format('d M, Y');
        $roles = $this->designationRoleOptions();
        // Also include roles already used by employees (legacy values)
        foreach (CrmUser::query()->whereNotNull('role')->distinct()->pluck('role') as $existingRole) {
            $existingRole = trim((string) $existingRole);
            if ($existingRole !== '' && !isset($roles[$existingRole])) {
                $roles[$existingRole] = $this->roleLabel($existingRole);
            }
        }

        return view('superadmin.crm.employee.index', compact(
            'employees',
            'totalEmployees',
            'activeEmployees',
            'totalLeadsAssigned',
            'pendingTasks',
            'summaryDate',
            'roles'
        ));
    }

    /**
     * Show the form for creating a new employee.
     */
    public function create()
    {
        $roles = $this->designationRoleOptions();
        $managers = $this->salesManagerNames();

        return view('superadmin.crm.employee.create', compact('roles', 'managers'));
    }

    /**
     * Store a newly created employee in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:pgsql_crm.crm_users,email',
            'mobile' => 'nullable|string|max:20',
            'role' => 'nullable|string|max:100',
            'status' => 'nullable|string',
            'password' => 'required|string|min:6',
            'manager' => 'nullable|string|max:255',
            'max_quot_discount' => 'nullable|string|max:100',
            'revenue_target' => 'nullable|string|max:100',
            'shift_start' => 'required|date_format:H:i',
            'shift_end' => 'required|date_format:H:i',
            'jd_lead_assign' => 'nullable|in:yes,no',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
        ]);

        if ($request->hasFile('avatar') || $request->hasFile('profile_image')) {
            $avatarFile = $request->file('avatar') ?? $request->file('profile_image');
            if ($avatarFile && $avatarFile->isValid()) {
                $filename = 'emp_' . time() . '_' . uniqid() . '.' . $avatarFile->getClientOriginalExtension();
                $avatarFile->storeAs('crm/employees', $filename, 'public');
                try {
                    $destDir = public_path('storage/crm/employees');
                    if (!file_exists($destDir)) {
                        @mkdir($destDir, 0777, true);
                    }
                    if (!file_exists($destDir . '/' . $filename)) {
                        @copy($avatarFile->getRealPath(), $destDir . '/' . $filename);
                    }
                } catch (\Throwable $e) {
                    // Ignore
                }
                $validated['avatar'] = 'crm/employees/' . $filename;
                $validated['profile_image'] = 'crm/employees/' . $filename;
            }
        }

        $validated['max_quot_discount'] = trim((string) ($validated['max_quot_discount'] ?? ''));
        $this->ensureCrmUserColumn('revenue_target', 'varchar(100) NULL');
        $validated['revenue_target'] = $this->normalizeRevenueTarget($request->input('revenue_target'));
        $validated['role'] = $this->resolveRoleValue($request->input('role'));
        if ($validated['role'] === '') {
            $validated['role'] = 'user';
        }

        $rawStatus = strtolower(trim($request->input('status', 'active')));
        $validated['status'] = in_array($rawStatus, ['active', 'inactive', 'suspended']) ? $rawStatus : 'active';
        $validated['jd_lead_assign'] = strtolower((string) ($validated['jd_lead_assign'] ?? 'no')) === 'yes' ? 'yes' : 'no';

        $validated['password'] = Hash::make($validated['password']);
        $this->ensureCrmUsersRoleFlexible();

        try {
            CrmUser::create($validated);
        } catch (\Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'role') || str_contains($msg, 'check constraint')) {
                try {
                    $this->ensureCrmUsersRoleFlexible();
                    CrmUser::create($validated);
                } catch (\Throwable $e2) {
                    return redirect()->back()
                        ->withInput()
                        ->with('error', 'Could not create employee: ' . $e2->getMessage());
                }
            } else {
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Could not create employee: ' . $e->getMessage());
            }
        }

        return redirect()->route('crm.employees')->with('success', 'Employee created successfully.');
    }

    /**
     * Display the specified employee.
     */
    public function show($id)
    {
        $this->ensureCrmUserColumn('revenue_target', 'varchar(100) NULL');
        $employee = CrmUser::findOrFail($id);

        $employeeLeads = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
        $totalLeads = 0;
        $totalCalls = 0;
        $totalDeals = 0;

        try {
            $employeeLeads = Lead::query()->forEmployee($employee)->latest()->paginate(10);
            $totalLeads = $employeeLeads->total();
            $totalCalls = Lead::query()->forEmployee($employee)->whereNotNull('follow_up_date')->count();

            $leadIds = Lead::query()->forEmployee($employee)->pluck('id');
            $totalDeals = Quotation::query()
                ->where(function ($q) use ($employee, $leadIds) {
                    $q->whereIn('assigned_to', Lead::assigneeKeys($employee));
                    if ($leadIds->isNotEmpty()) {
                        $q->orWhereIn('lead_id', $leadIds);
                    }
                })
                ->count();
        } catch (\Throwable $e) {
            // ignore
        }

        $roleLabel = $this->roleLabel($employee->role);

        return view('superadmin.crm.employee.view', compact(
            'employee',
            'employeeLeads',
            'totalLeads',
            'totalCalls',
            'totalDeals',
            'roleLabel'
        ));
    }

    /**
     * Show the form for editing the specified employee.
     */
    public function edit($id = null)
    {
        $employee = null;

        if ($id && $id !== 'edit') {
            $cleanId = is_numeric($id) ? (int) $id : (int) preg_replace('/\D/', '', (string) $id);
            if ($cleanId > 0) {
                $employee = CrmUser::find($cleanId);
            }
        }

        if (!$employee) {
            $employee = CrmUser::first();
        }

        if (!$employee) {
            return redirect()->route('crm.employee.create');
        }

        $roles = $this->designationRoleOptions($employee->role);
        $managers = $this->salesManagerNames($employee->manager ?? null);

        return view('superadmin.crm.employee.create', compact('employee', 'roles', 'managers'));
    }

    /**
     * Update the specified employee in storage.
     */
    public function update(Request $request, $id)
    {
        $employee = CrmUser::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:pgsql_crm.crm_users,email,' . $id,
            'mobile' => 'nullable|string|max:20',
            'role' => 'nullable|string|max:100',
            'status' => 'nullable|string',
            'manager' => 'nullable|string|max:255',
            'max_quot_discount' => 'nullable|string|max:100',
            'revenue_target' => 'nullable|string|max:100',
            'shift_start' => 'nullable|date_format:H:i,H:i:s',
            'shift_end' => 'nullable|date_format:H:i,H:i:s',
            'jd_lead_assign' => 'nullable|in:yes,no',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
        ]);

        if ($request->hasFile('avatar') || $request->hasFile('profile_image')) {
            $avatarFile = $request->file('avatar') ?? $request->file('profile_image');
            if ($avatarFile && $avatarFile->isValid()) {
                $filename = 'emp_' . time() . '_' . uniqid() . '.' . $avatarFile->getClientOriginalExtension();
                $avatarFile->storeAs('crm/employees', $filename, 'public');
                try {
                    $destDir = public_path('storage/crm/employees');
                    if (!file_exists($destDir)) {
                        @mkdir($destDir, 0777, true);
                    }
                    if (!file_exists($destDir . '/' . $filename)) {
                        @copy($avatarFile->getRealPath(), $destDir . '/' . $filename);
                    }
                } catch (\Throwable $e) {
                    // Ignore
                }
                $validated['avatar'] = 'crm/employees/' . $filename;
                $validated['profile_image'] = 'crm/employees/' . $filename;
            }
        }

        $validated['max_quot_discount'] = trim((string) ($validated['max_quot_discount'] ?? ''));
        $this->ensureCrmUserColumn('revenue_target', 'varchar(100) NULL');
        $validated['revenue_target'] = $this->normalizeRevenueTarget($request->input('revenue_target'));
        $validated['shift_start'] = $request->filled('shift_start')
            ? $request->input('shift_start')
            : ($employee->shift_start ?: CrmAttendanceSession::DUTY_START);
        $validated['shift_end'] = $request->filled('shift_end')
            ? $request->input('shift_end')
            : ($employee->shift_end ?: CrmAttendanceSession::DUTY_END);
        $validated['role'] = $this->resolveRoleValue($request->input('role', $employee->role));

        $rawStatus = strtolower(trim($request->input('status', $employee->status ?? 'active')));
        $validated['status'] = in_array($rawStatus, ['active', 'inactive', 'suspended']) ? $rawStatus : 'active';
        $validated['jd_lead_assign'] = strtolower((string) ($validated['jd_lead_assign'] ?? 'no')) === 'yes' ? 'yes' : 'no';

        if ($request->filled('password')) {
            $validated['password'] = Hash::make($request->password);
        }

        $this->ensureCrmUsersRoleFlexible();

        try {
            $employee->update($validated);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'crm_users_role_check') || str_contains(strtolower($e->getMessage()), 'check constraint')) {
                $this->ensureCrmUsersRoleFlexible();
                $employee->update($validated);
            } else {
                throw $e;
            }
        }

        return redirect()->route('crm.employees')->with('success', 'Employee updated successfully.');
    }

    /**
     * Remove the specified employee from storage.
     * Also clears lead / quotation assignments so a recreated employee
     * with the same name does not inherit the old person's leads.
     */
    public function destroy($id)
    {
        $employee = CrmUser::findOrFail($id);
        $this->clearEmployeeAssignments($employee);
        $employee->delete();

        return redirect()->route('crm.employees')->with('success', 'Employee deleted successfully. Their lead assignments were cleared.');
    }

    public function toggleStatus($id)
    {
        $employee = CrmUser::findOrFail($id);
        $current = strtolower(trim((string) ($employee->status ?? 'active')));
        $next = $current === 'active' ? 'inactive' : 'active';
        $employee->update(['status' => $next]);

        $label = $next === 'active' ? 'activated' : 'deactivated';

        return redirect()
            ->route('crm.employee.view', $employee->id)
            ->with('success', 'Account ' . $label . ' successfully.');
    }

    public function resetPassword($id)
    {
        $employee = CrmUser::findOrFail($id);
        $plain = 'Emp@' . random_int(100000, 999999);
        $employee->update(['password' => Hash::make($plain)]);

        return redirect()
            ->route('crm.employee.view', $employee->id)
            ->with('success', 'Password reset. New password: ' . $plain);
    }

    protected function normalizeRevenueTarget($value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9.]/', '', $raw);
        if ($digits === '' || $digits === null) {
            return $raw;
        }

        return (string) $digits;
    }

    /**
     * Unassign leads & quotations tied to this employee (by id or name).
     */
    protected function clearEmployeeAssignments(CrmUser $employee): void
    {
        $keys = Lead::assigneeKeys($employee);
        if ($keys === []) {
            return;
        }

        $lowerKeys = array_map(fn ($k) => strtolower(trim((string) $k)), $keys);

        try {
            Lead::query()
                ->where(function ($q) use ($keys, $lowerKeys) {
                    foreach ($keys as $key) {
                        $q->orWhere('assigned_to', $key);
                    }
                    foreach ($lowerKeys as $key) {
                        $q->orWhereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [$key]);
                    }
                })
                ->update(['assigned_to' => null]);
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            Quotation::query()
                ->where(function ($q) use ($keys, $lowerKeys) {
                    foreach ($keys as $key) {
                        $q->orWhere('assigned_to', $key);
                    }
                    foreach ($lowerKeys as $key) {
                        $q->orWhereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [$key]);
                    }
                })
                ->update(['assigned_to' => null]);
        } catch (\Throwable $e) {
            // ignore
        }

        // Drop per-employee permission overrides for this user id
        try {
            $perm = CrmEmployeePermission::query()
                ->where('role', $employee->role)
                ->first();
            if ($perm && is_array($perm->permissions)) {
                $stored = $perm->permissions;
                unset($stored['_employee_overrides'][(string) $employee->id]);
                if (empty($stored['_employee_overrides'])) {
                    unset($stored['_employee_overrides']);
                }
                $perm->permissions = $stored;
                $perm->save();
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
    public function attindex(Request $request)
    {
        $hasSessions = Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions');
        $today = now()->toDateString();
        // Check-in Date defaults to today
        if (!$request->filled('from')) {
            $request->merge(['from' => $today]);
        }
        if (!$request->filled('to')) {
            $request->merge(['to' => $today]);
        }

        // Non-admin employees may only see their own attendance
        $selfOnlyId = $this->attendanceSelfOnlyUserId();
        if ($selfOnlyId) {
            $request->merge(['employee_id' => $selfOnlyId]);
        }

        if ($hasSessions) {
            // One row per employee = latest session only (full day history on View).
            $latestQuery = DB::connection('pgsql_crm')
                ->table('crm_attendance_sessions as s')
                ->selectRaw('DISTINCT ON (s.user_id) s.id')
                ->whereRaw('COALESCE(s.scheduled_start_at::date, s.login_at::date) >= ?::date', [$request->input('from')])
                ->whereRaw('COALESCE(s.scheduled_start_at::date, s.login_at::date) <= ?::date', [$request->input('to')]);
            if ($selfOnlyId) {
                $latestQuery->where('s.user_id', $selfOnlyId);
            }
            $latestSessionIds = $latestQuery
                ->orderBy('s.user_id')
                ->orderByDesc('s.login_at')
                ->orderByDesc('s.id')
                ->pluck('id');

            $query = CrmAttendanceSession::query()
                ->with('user')
                ->select('crm_attendance_sessions.*')
                ->join('crm_users', 'crm_users.id', '=', 'crm_attendance_sessions.user_id')
                ->whereIn('crm_attendance_sessions.id', $latestSessionIds->all() ?: [0]);

            if ($selfOnlyId) {
                $query->where('crm_attendance_sessions.user_id', $selfOnlyId);
            }

            if (!$selfOnlyId && $request->filled('search')) {
                $search = trim($request->input('search'));
                $query->where(function ($builder) use ($search) {
                    $builder->where('crm_users.name', 'ilike', "%{$search}%")
                        ->orWhere('crm_users.email', 'ilike', "%{$search}%")
                        ->orWhere('crm_users.role', 'ilike', "%{$search}%")
                        ->orWhere('crm_attendance_sessions.ip_address', 'ilike', "%{$search}%");
                });
            }

            if (!$selfOnlyId && $request->filled('role')) {
                $query->where('crm_users.role', $request->input('role'));
            }
            if ($request->filled('employee_id')) {
                $query->where('crm_attendance_sessions.user_id', $request->input('employee_id'));
            }
            if ($request->filled('status')) {
                $status = strtolower((string) $request->input('status'));
                if ($status === 'active') {
                    $query->whereNull('crm_attendance_sessions.logout_at')
                        ->where(function ($builder) use ($today) {
                            $builder->where('crm_attendance_sessions.scheduled_end_at', '>', now())
                                ->orWhere(function ($legacy) use ($today) {
                                    $legacy->whereNull('crm_attendance_sessions.scheduled_end_at')
                                        ->whereDate('crm_attendance_sessions.login_at', $today);
                                });
                        });
                } elseif ($status === 'missed_checkout') {
                    $query->whereNull('crm_attendance_sessions.logout_at')
                        ->where(function ($builder) use ($today) {
                            $builder->where('crm_attendance_sessions.scheduled_end_at', '<=', now())
                                ->orWhere(function ($legacy) use ($today) {
                                    $legacy->whereNull('crm_attendance_sessions.scheduled_end_at')
                                        ->whereDate('crm_attendance_sessions.login_at', '<', $today);
                                });
                        });
                } elseif (in_array($status, ['inactive', 'logged_out', 'completed'], true)) {
                    $query->where(function ($builder) use ($today) {
                        $builder->whereNotNull('crm_attendance_sessions.logout_at')
                            ->orWhere(function ($openSession) use ($today) {
                                $openSession->whereNull('crm_attendance_sessions.logout_at')
                                    ->where(function ($ended) use ($today) {
                                        $ended->where('crm_attendance_sessions.scheduled_end_at', '<=', now())
                                            ->orWhere(function ($legacy) use ($today) {
                                                $legacy->whereNull('crm_attendance_sessions.scheduled_end_at')
                                                    ->whereDate('crm_attendance_sessions.login_at', '<', $today);
                                            });
                                    });
                            });
                    });
                } else {
                    $query->where('crm_users.status', $request->input('status'));
                }
            }

            $employees = $query
                ->orderByDesc('crm_attendance_sessions.login_at')
                ->paginate(10)
                ->withQueryString();

            $loggedInTodayQuery = CrmAttendanceSession::query()
                ->whereNull('logout_at')
                ->where(function ($builder) use ($today) {
                    $builder->where('scheduled_end_at', '>', now())
                        ->orWhere(function ($legacy) use ($today) {
                            $legacy->whereNull('scheduled_end_at')
                                ->whereDate('login_at', $today);
                        });
                });
            if ($selfOnlyId) {
                $loggedInTodayQuery->where('user_id', $selfOnlyId);
            }
            $loggedInToday = (int) $loggedInTodayQuery
                ->selectRaw('COUNT(DISTINCT user_id) as aggregate')
                ->value('aggregate');
        } else {
            // Fallback until migration is run
            $query = CrmUser::query();
            if ($selfOnlyId) {
                $query->whereKey($selfOnlyId);
            }

            if (!$selfOnlyId && $request->filled('search')) {
                $search = trim($request->input('search'));
                $query->where(function ($builder) use ($search) {
                    $builder->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('role', 'ilike', "%{$search}%")
                        ->orWhere('ip_address', 'ilike', "%{$search}%");
                });
            }

            if (!$selfOnlyId && $request->filled('role')) {
                $query->where('role', $request->input('role'));
            }
            if ($request->filled('employee_id')) {
                $query->whereKey($request->input('employee_id'));
            }
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('from')) {
                $query->whereDate('last_login_at', '>=', $request->input('from'));
            }
            if ($request->filled('to')) {
                $query->whereDate('last_login_at', '<=', $request->input('to'));
            }

            $employees = $query
                ->orderByRaw('last_login_at DESC NULLS LAST')
                ->orderBy('name')
                ->paginate(10)
                ->withQueryString();

            $loggedInToday = CrmUser::whereDate('last_login_at', now()->toDateString())->count();
        }

        $roles = $selfOnlyId
            ? collect()
            : CrmUser::query()->whereNotNull('role')->distinct()->orderBy('role')->pluck('role');
        $employeeOptions = $selfOnlyId
            ? CrmUser::query()->whereKey($selfOnlyId)->get(['id', 'name'])
            : CrmUser::query()->orderBy('name')->get(['id', 'name']);
        $attendanceUser = $this->crmAttendanceUser();
        $shiftWindow = $hasSessions && $attendanceUser
            ? CrmAttendanceSession::shiftWindow($attendanceUser)
            : null;
        $todaySession = $hasSessions && $attendanceUser
            ? CrmAttendanceSession::query()
                ->where('user_id', $attendanceUser->id)
                ->where('scheduled_start_at', $shiftWindow['start'])
                ->orderByDesc('login_at')
                ->first()
            : null;
        $previousSession = $hasSessions && $attendanceUser
            ? CrmAttendanceSession::query()
                ->where('user_id', $attendanceUser->id)
                ->where('scheduled_start_at', '<', $shiftWindow['start'])
                ->orderByDesc('scheduled_start_at')
                ->first()
            : null;
        $missedSession = $previousSession && $previousSession->missedCheckOut()
            ? $previousSession
            : null;

        $from = $request->input('from', $today);
        $to = $request->input('to', $today);
        $kpis = $hasSessions
            ? CrmAttendanceSession::attendanceKpis($from, $to, $selfOnlyId)
            : [
                'total' => $selfOnlyId ? 1 : (int) CrmUser::query()->whereRaw("LOWER(COALESCE(status,'')) = 'active'")->count(),
                'present' => (int) $loggedInToday,
                'half_day' => 0,
                'absent' => 0,
                'late' => 0,
            ];
        if (!$hasSessions) {
            $kpis['absent'] = max(0, $kpis['total'] - $kpis['present']);
        }

        return view('superadmin.crm.employee.att', [
            'employees' => $employees,
            'attendanceUsesSessions' => $hasSessions,
            'attendanceSelfOnly' => (bool) $selfOnlyId,
            'attendanceCanCheckIn' => $hasSessions
                && $attendanceUser
                && $shiftWindow['active']
                && (!$todaySession || !$todaySession->isOpen()),
            'attendanceCanCheckOut' => $todaySession && $todaySession->isOpen(),
            'attendanceCheckedInAt' => $todaySession?->login_at,
            'attendanceCheckedOutAt' => $todaySession?->logout_at,
            'missedCheckOutDate' => $missedSession
                ? ($missedSession->scheduled_start_at ?: $missedSession->login_at)->format('d M Y')
                : null,
            'attendanceNextShiftAt' => $shiftWindow
                ? ($shiftWindow['active'] ? $shiftWindow['start']->copy()->addDay() : $shiftWindow['start'])
                : null,
            'attendanceShiftWindow' => $shiftWindow,
            'attendanceRefreshAt' => $shiftWindow
                ? ($shiftWindow['active'] ? $shiftWindow['end'] : $shiftWindow['start'])->timestamp
                : null,
            'roles' => $roles,
            'employeeOptions' => $employeeOptions,
            'filters' => [
                'search' => $selfOnlyId ? '' : $request->input('search', ''),
                'role' => $selfOnlyId ? '' : $request->input('role', ''),
                'employee_id' => $selfOnlyId ? (string) $selfOnlyId : $request->input('employee_id', ''),
                'status' => $request->input('status', ''),
                'from' => $from,
                'to' => $to,
            ],
            'totalEmployees' => $selfOnlyId ? 1 : CrmUser::count(),
            'activeEmployees' => $selfOnlyId
                ? 1
                : CrmUser::where('status', 'active')->count(),
            'loggedInToday' => $loggedInToday,
            'neverLoggedIn' => $selfOnlyId
                ? 0
                : CrmUser::whereNull('last_login_at')->count(),
            'kpiPresent' => (int) ($kpis['present'] ?? 0),
            'kpiHalfDay' => (int) ($kpis['half_day'] ?? 0),
            'kpiAbsent' => (int) ($kpis['absent'] ?? 0),
            'kpiLate' => (int) ($kpis['late'] ?? 0),
            'kpiTotal' => (int) ($kpis['total'] ?? 0),
            'summaryDate' => Carbon::parse($to)->format('d M, Y'),
        ]);
    }

    public function attendanceCheckIn(Request $request)
    {
        $user = $this->crmAttendanceUser();
        abort_unless($user, 403, 'You must be logged in to check in.');

        $result = CrmAttendanceSession::recordCheckIn($user, $request, null, 'web');
        if (!$result['created']) {
            return redirect()->route('crm.employee.att')
                ->with('error', $result['error'] ?? 'There is already an open check-in for this shift.');
        }

        return redirect()->route('crm.employee.att')
            ->with('success', 'Checked in successfully.');
    }

    public function attendanceCheckOut()
    {
        $user = $this->crmAttendanceUser();
        abort_unless($user, 403, 'You must be logged in to check out.');

        $session = CrmAttendanceSession::recordCheckOut($user);
        if (!$session) {
            return redirect()->route('crm.employee.att')
                ->with('error', 'No active check-in was found for the current shift.');
        }

        return redirect()->route('crm.employee.att')
            ->with('success', 'Checked out successfully.');
    }

    /**
     * Full attendance history for one employee.
     */
    public function attShow(Request $request, int $id)
    {
        $this->assertCanViewAttendance($id);
        $employee = CrmUser::query()->findOrFail($id);
        $hasSessions = Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions');

        // Aliases
        if (!$request->filled('from') && $request->filled('date_from')) {
            $request->merge(['from' => $request->input('date_from')]);
        }
        if (!$request->filled('to') && $request->filled('date_to')) {
            $request->merge(['to' => $request->input('date_to')]);
        }
        if (!$request->filled('from') && !$request->filled('to') && $request->filled('date')) {
            $request->merge([
                'from' => $request->input('date'),
                'to' => $request->input('date'),
            ]);
        }

        // Web defaults to today. API sets attendance_all_dates (or ?all=1) → full history.
        $allDates = (bool) $request->attributes->get('attendance_all_dates')
            || $request->boolean('all');
        $hasDateFilter = $request->filled('from') || $request->filled('to');
        if (!$hasDateFilter && !$allDates) {
            $today = now()->toDateString();
            $request->merge(['from' => $today, 'to' => $today]);
            $hasDateFilter = true;
        }

        $filters = [
            'status' => $request->input('status', ''),
            'from' => $request->input('from') ?: null,
            'to' => $request->input('to') ?: null,
            'all_dates' => !$hasDateFilter,
        ];

        if ($hasSessions) {
            $query = CrmAttendanceSession::query()
                ->where('user_id', $employee->id);

            if ($request->filled('status')) {
                $status = strtolower((string) $request->input('status'));
                if ($status === 'active') {
                    $query->whereNull('logout_at')
                        ->where(function ($builder) {
                            $builder->where('scheduled_end_at', '>', now())
                                ->orWhere(function ($legacy) {
                                    $legacy->whereNull('scheduled_end_at')
                                        ->whereDate('login_at', now()->toDateString());
                                });
                        });
                } elseif ($status === 'missed_checkout') {
                    $query->whereNull('logout_at')
                        ->where(function ($builder) {
                            $builder->where('scheduled_end_at', '<=', now())
                                ->orWhere(function ($legacy) {
                                    $legacy->whereNull('scheduled_end_at')
                                        ->whereDate('login_at', '<', now()->toDateString());
                                });
                        });
                } elseif (in_array($status, ['inactive', 'logged_out', 'completed'], true)) {
                    $query->where(function ($builder) {
                        $builder->whereNotNull('logout_at')
                            ->orWhere(function ($openSession) {
                                $openSession->whereNull('logout_at')
                                    ->where(function ($ended) {
                                        $ended->where('scheduled_end_at', '<=', now())
                                            ->orWhere(function ($legacy) {
                                                $legacy->whereNull('scheduled_end_at')
                                                    ->whereDate('login_at', '<', now()->toDateString());
                                            });
                                    });
                            });
                    });
                }
            }
            if ($request->filled('from')) {
                $query->whereRaw('COALESCE(scheduled_start_at::date, login_at::date) >= ?::date', [$request->input('from')]);
            }
            if ($request->filled('to')) {
                $query->whereRaw('COALESCE(scheduled_start_at::date, login_at::date) <= ?::date', [$request->input('to')]);
            }

            $sessions = $query
                ->orderByDesc('login_at')
                ->paginate(15)
                ->withQueryString();

            $todayCount = (int) CrmAttendanceSession::query()
                ->where('user_id', $employee->id)
                ->whereRaw('COALESCE(scheduled_start_at::date, login_at::date) = ?::date', [now()->toDateString()])
                ->count();

            $openCount = (int) CrmAttendanceSession::query()
                ->where('user_id', $employee->id)
                ->whereNull('logout_at')
                ->where('scheduled_end_at', '>', now())
                ->count();

            $totalSessions = (int) CrmAttendanceSession::query()
                ->where('user_id', $employee->id)
                ->count();
        } else {
            $sessions = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
            $todayCount = $employee->last_login_at && $employee->last_login_at->isToday() ? 1 : 0;
            $openCount = 0;
            $totalSessions = $employee->last_login_at ? 1 : 0;
        }

        return view('superadmin.crm.employee.att-detail', [
            'employee' => $employee,
            'sessions' => $sessions,
            'attendanceUsesSessions' => $hasSessions,
            'filters' => $filters,
            'summary' => [
                'total_sessions' => $totalSessions,
                'today' => $todayCount,
                'open' => $openCount,
            ],
        ]);
    }

    public function attendanceExport(Request $request)
    {
        return $this->downloadAttendanceCsv($request);
    }

    public function attendanceExportEmployee(Request $request, int $id)
    {
        $this->assertCanViewAttendance($id);

        return $this->downloadAttendanceCsv($request, $id);
    }

    protected function downloadAttendanceCsv(Request $request, ?int $employeeId = null)
    {
        $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'search' => 'nullable|string|max:255',
            'role' => 'nullable|string|max:100',
            'employee_id' => 'nullable|integer|min:1',
            'status' => 'nullable|string|max:100',
        ]);

        $from = $request->input('from') ?: now()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();
        $selfOnlyId = $this->attendanceSelfOnlyUserId();
        $routeEmployeeId = $employeeId;
        $employeeId = $selfOnlyId ?: $employeeId;
        if ($employeeId === null && $request->filled('employee_id')) {
            $employeeId = (int) $request->input('employee_id');
        }

        $employee = $employeeId ? CrmUser::query()->findOrFail($employeeId) : null;
        $filename = $employee
            ? 'attendance-employee-' . $employee->id . '-' . now()->format('Ymd-His') . '.csv'
            : 'attendance-all-' . now()->format('Ymd-His') . '.csv';
        $columns = [
            'Employee ID',
            'Employee Name',
            'Role',
            'Email',
            'Attendance Date',
            'Check In',
            'Check Out',
            'Scheduled Start',
            'Scheduled End',
            'Working Hours',
            'Status',
            'IP Address',
            'Device',
            'Source',
        ];

        if (!Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            $query = CrmUser::query();
            if ($employeeId) {
                $query->whereKey($employeeId);
            }
            if (!$selfOnlyId && !$routeEmployeeId && $request->filled('search')) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($builder) use ($search) {
                    $builder->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('role', 'ilike', "%{$search}%")
                        ->orWhere('ip_address', 'ilike', "%{$search}%");
                });
            }
            if (!$selfOnlyId && !$routeEmployeeId && $request->filled('role')) {
                $query->where('role', $request->input('role'));
            }
            if (!$routeEmployeeId && $request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
            $query->whereDate('last_login_at', '>=', $from)
                ->whereDate('last_login_at', '<=', $to)
                ->orderBy('id');

            return response()->streamDownload(function () use ($query, $columns) {
                $out = fopen('php://output', 'w');
                fwrite($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
                fputcsv($out, $columns);
                $query->chunkById(500, function ($employees) use ($out) {
                    foreach ($employees as $employee) {
                        $loginAt = $employee->last_login_at;
                        fputcsv($out, [
                            $employee->id,
                            $this->attendanceCsvText($employee->name),
                            $this->attendanceCsvText($employee->role),
                            $this->attendanceCsvText($employee->email),
                            $loginAt?->format('Y-m-d'),
                            $loginAt?->format('H:i:s'),
                            '',
                            '',
                            '',
                            '',
                            $this->attendanceCsvText(ucfirst(strtolower((string) ($employee->status ?? 'inactive')))),
                            $this->attendanceCsvText($employee->ip_address),
                            'Web',
                            'web',
                        ]);
                    }
                });
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $query = CrmAttendanceSession::query()
            ->with('user')
            ->whereRaw(
                'COALESCE(scheduled_start_at::date, login_at::date) >= ?::date',
                [$from]
            )
            ->whereRaw(
                'COALESCE(scheduled_start_at::date, login_at::date) <= ?::date',
                [$to]
            );

        if ($employeeId) {
            $query->where('user_id', $employeeId);
        }
        if (!$selfOnlyId && !$routeEmployeeId && $request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($builder) use ($search) {
                $builder->whereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('role', 'ilike', "%{$search}%");
                })->orWhere('ip_address', 'ilike', "%{$search}%");
            });
        }
        if (!$selfOnlyId && !$routeEmployeeId && $request->filled('role')) {
            $query->whereHas('user', fn ($userQuery) => $userQuery->where('role', $request->input('role')));
        }
        if ($request->filled('status')) {
            $this->applyAttendanceExportStatus($query, strtolower((string) $request->input('status')));
        }
        $query->orderBy('id');

        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, $columns);
            $query->chunkById(500, function ($sessions) use ($out) {
                foreach ($sessions as $session) {
                    $loginAt = $session->login_at;
                    $logoutAt = $session->logout_at;
                    $scheduledStart = $session->scheduled_start_at;
                    $scheduledEnd = $session->scheduled_end_at;
                    $device = CrmAttendanceSession::deviceMeta($session->source, $session->user_agent);
                    $workingHours = CrmAttendanceSession::dutySeconds(
                        $loginAt,
                        $logoutAt,
                        $scheduledStart,
                        $scheduledEnd
                    ) / 3600;

                    fputcsv($out, [
                        $session->user_id,
                        $this->attendanceCsvText($session->user?->name),
                        $this->attendanceCsvText($session->user?->role),
                        $this->attendanceCsvText($session->user?->email),
                        ($scheduledStart ?: $loginAt)?->format('Y-m-d'),
                        $loginAt?->format('H:i:s'),
                        $logoutAt?->format('H:i:s'),
                        $scheduledStart?->format('Y-m-d H:i:s'),
                        $scheduledEnd?->format('Y-m-d H:i:s'),
                        number_format($workingHours, 1, '.', ''),
                        $session->isOpen()
                            ? 'Checked In'
                            : ($session->missedCheckOut() ? 'Missed Check Out' : 'Checked Out'),
                        $this->attendanceCsvText($session->ip_address),
                        $this->attendanceCsvText($device['device_label']),
                        $this->attendanceCsvText($session->source),
                    ]);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function applyAttendanceExportStatus($query, string $status): void
    {
        $today = now()->toDateString();

        if ($status === 'active') {
            $query->whereNull('logout_at')
                ->where(function ($builder) use ($today) {
                    $builder->where('scheduled_end_at', '>', now())
                        ->orWhere(function ($legacy) use ($today) {
                            $legacy->whereNull('scheduled_end_at')
                                ->whereDate('login_at', $today);
                        });
                });
        } elseif ($status === 'missed_checkout') {
            $query->whereNull('logout_at')
                ->where(function ($builder) use ($today) {
                    $builder->where('scheduled_end_at', '<=', now())
                        ->orWhere(function ($legacy) use ($today) {
                            $legacy->whereNull('scheduled_end_at')
                                ->whereDate('login_at', '<', $today);
                        });
                });
        } elseif (in_array($status, ['inactive', 'logged_out', 'completed'], true)) {
            $query->where(function ($builder) use ($today) {
                $builder->whereNotNull('logout_at')
                    ->orWhere(function ($openSession) use ($today) {
                        $openSession->whereNull('logout_at')
                            ->where(function ($ended) use ($today) {
                                $ended->where('scheduled_end_at', '<=', now())
                                    ->orWhere(function ($legacy) use ($today) {
                                        $legacy->whereNull('scheduled_end_at')
                                            ->whereDate('login_at', '<', $today);
                                    });
                            });
                    });
            });
        } else {
            $query->whereHas('user', fn ($userQuery) => $userQuery->where('status', $status));
        }
    }

    protected function attendanceCsvText($value): string
    {
        $value = (string) $value;

        return preg_match('/^[\t\r ]*[=+\-@]/', $value) ? "'" . $value : $value;
    }

    /**
     * @return array{device: string, device_icon: string, device_label: string, location_label: string}
     */
    protected function attendanceDeviceMeta(?string $source = null, ?string $userAgent = null): array
    {
        return CrmAttendanceSession::deviceMeta($source, $userAgent);
    }

    /** Current CRM user (web session or API token). */
    protected function crmAttendanceUser(): ?CrmUser
    {
        $user = request()->user('crm') ?: auth('crm')->user();

        return $user instanceof CrmUser ? $user : null;
    }

    /**
     * Only Admins can view everyone's attendance; all other CRM users are self-scoped.
     * Returns their user id, or null for Admin / Super Admin.
     */
    protected function attendanceSelfOnlyUserId(): ?int
    {
        $user = $this->crmAttendanceUser();
        if (!$user) {
            return null;
        }
        if (CrmPermissions::isAdminRole($user->role ?? null)) {
            return null;
        }

        return (int) $user->id;
    }

    /** Block viewing another employee's attendance detail. */
    protected function assertCanViewAttendance(int $employeeId): void
    {
        $selfOnlyId = $this->attendanceSelfOnlyUserId();
        if ($selfOnlyId && (int) $employeeId !== $selfOnlyId) {
            abort(403, 'You can only view your own attendance.');
        }
    }
}
