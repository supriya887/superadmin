<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\EmployeeController as WebEmployeeController;
use App\Models\CrmDesignation;
use App\Models\CrmEmployeePermission;
use App\Models\CrmUser;
use App\Support\CrmPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class EmployeeController extends WebEmployeeController
{
    public function index(Request $request)
    {
        $query = CrmUser::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('mobile', 'ilike', "%{$search}%")
                    ->orWhere('role', 'ilike', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->whereRaw('LOWER(status) = ?', [strtolower((string) $request->status)]);
        }

        if ($request->filled('role')) {
            $query->whereRaw('LOWER(role) = ?', [strtolower((string) $request->role)]);
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->to);
        }

        // Filter by employee id (= crm_users.id)
        $employeeId = $request->input('employee_id', $request->input('id'));
        if ($employeeId !== null && $employeeId !== '') {
            $query->where('id', (int) $employeeId);
        }

        $total = (clone $query)->count();
        // Default: all rows (your DB has ~25). Optional: ?per_page=10&page=2
        $perPage = $request->filled('per_page') ? (int) $request->input('per_page') : $total;
        if ($perPage <= 0) {
            $perPage = max($total, 1);
        }
        $perPage = min($perPage, 500);

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $admins = [];
        $employees = [];
        foreach ($paginator->items() as $emp) {
            if ($this->isRestrictedPermissionRole($emp->role ?? null)) {
                $admins[] = $this->adminPayload($emp);
            } else {
                $employees[] = $this->employeeListPayload($emp);
            }
        }

        $leadsAssigned = 0;
        $pendingTasks = 0;
        try {
            $leadsAssigned = (int) \Illuminate\Support\Facades\DB::connection('pgsql_crm')
                ->table('leads')->whereNotNull('assigned_to')->count();
            $pendingTasks = (int) \Illuminate\Support\Facades\DB::connection('pgsql_crm')
                ->table('leads')->whereIn('status', ['new', 'in_progress', 'pending'])->count();
        } catch (\Throwable $e) {
            // ignore
        }

        $employeeIdsForHrs = CrmUser::query()
            ->get(['id', 'role'])
            ->filter(fn ($u) => !$this->isRestrictedPermissionRole($u->role ?? null))
            ->pluck('id')
            ->all();
        $workHrs = \App\Models\CrmAttendanceSession::totalWorkingHrs($employeeIdsForHrs);

        return response()->json([
            'success' => true,
            'message' => 'Employees fetched successfully.',
            'data' => [
                'employees' => $employees,
                'admins' => $admins,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'cards' => [
                    'total' => CrmUser::count(),
                    'active' => CrmUser::whereRaw("LOWER(COALESCE(status,'')) = 'active'")->count(),
                    'leads_assigned' => $leadsAssigned,
                    'pending_tasks' => $pendingTasks,
                    'total_working_hrs' => $workHrs['total_working_hrs'],
                    'total_working_hrs_label' => $workHrs['total_working_hrs_label'],
                ],
                'options' => $this->employeeFormOptions(),
            ],
        ]);
    }

    public function show($id)
    {
        // employee_id = crm_users.id (path /employees/31 or ?employee_id=31)
        $request = request();
        $employeeId = (int) ($request->input('employee_id') ?: $request->input('id') ?: $id);
        if ($employeeId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'employee_id is required.',
                'data' => null,
            ], 422);
        }

        $employee = CrmUser::find($employeeId);
        if (!$employee) {
            return response()->json([
                'success' => false,
                'message' => 'Employee not found.',
                'data' => null,
            ], 404);
        }

        $employeeLeads = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
        $totalLeads = 0;
        $totalCalls = 0;
        $totalDeals = 0;
        try {
            $employeeLeads = \App\Models\Lead::query()->forEmployee($employee)->latest()->paginate(10);
            $totalLeads = $employeeLeads->total();
            $totalCalls = \App\Models\Lead::query()->forEmployee($employee)->whereNotNull('follow_up_date')->count();
            $leadIds = \App\Models\Lead::query()->forEmployee($employee)->pluck('id');
            $totalDeals = \App\Models\Quotation::query()
                ->where(function ($q) use ($employee, $leadIds) {
                    $q->whereIn('assigned_to', \App\Models\Lead::assigneeKeys($employee));
                    if ($leadIds->isNotEmpty()) {
                        $q->orWhereIn('lead_id', $leadIds);
                    }
                })
                ->count();
        } catch (\Throwable $e) {
            // ignore
        }

        $conversionRate = $totalLeads > 0
            ? rtrim(rtrim(number_format(($totalDeals / $totalLeads) * 100, 1, '.', ''), '0'), '.') . '%'
            : '0%';

        $empName = trim((string) ($employee->name ?? ''));
        $assignedTo = $empName !== '' ? $empName : (string) $employeeId;

        $activities = [];
        if (!empty($employee->created_at)) {
            $activities[] = [
                'title' => 'Employee Account Active',
                'time' => $employee->created_at->diffForHumans(),
            ];
        }
        if (!empty($employee->last_login_at)) {
            $activities[] = [
                'title' => 'Last login',
                'time' => $employee->last_login_at->diffForHumans(),
            ];
        }

        $options = $this->employeeFormOptions();
        $empPayload = $this->employeePayload($employee);
        if ($empPayload) {
            $empPayload['designation_id'] = $this->matchEmployeeDesignationId(
                $options['designation'] ?? [],
                $employee->role ?? null
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Employee fetched successfully.',
            'data' => [
                'employee' => $empPayload,
                'leads' => $employeeLeads->items(),
                'pagination' => $this->pages($employeeLeads),
                'total_leads' => $totalLeads,
                'total_calls' => $totalCalls,
                'total_deals' => $totalDeals,
                'conversion_rate' => $conversionRate,
                'quick_links' => [
                    ['label' => 'View Leads', 'api' => '/api/crm/leads', 'assigned_to' => $assignedTo],
                    ['label' => 'View Follow-up', 'api' => '/api/crm/followups', 'assigned_to' => $assignedTo],
                    ['label' => 'View Quotations', 'api' => '/api/crm/quotations', 'assigned_to' => $assignedTo],
                ],
                'activities' => $activities,
                'options' => $options,
                'crm_settings' => [
                    'designation' => $options['designation'] ?? [],
                ],
            ],
        ]);
    }

    /** Empty create form + dropdown options (roles, sales managers, etc.). */
    public function createForm()
    {
        $options = $this->employeeFormOptions();

        return response()->json([
            'success' => true,
            'message' => 'Employee create form fetched successfully.',
            'data' => [
                'employee' => [
                    'name' => '',
                    'email' => '',
                    'mobile' => '',
                    'role' => '',
                    'manager' => '',
                    'max_quot_discount' => '',
                    'revenue_target' => '',
                    'shift_start' => '09:30',
                    'shift_end' => '18:30',
                    'status' => 'active',
                    'jd_lead_assign' => 'no',
                    'password' => '',
                ],
                'options' => $options,
            ],
        ]);
    }

    public function store(Request $request)
    {
        // Normalize common mobile / jd / manager payloads from app
        if ($request->filled('jd_lead_assign')) {
            $jd = strtolower(trim((string) $request->input('jd_lead_assign')));
            $request->merge([
                'jd_lead_assign' => in_array($jd, ['1', 'true', 'yes', 'on'], true) ? 'yes' : 'no',
            ]);
        }
        if ($request->filled('manager') && is_numeric($request->input('manager'))) {
            $mgr = CrmUser::find((int) $request->input('manager'));
            if ($mgr) {
                $request->merge(['manager' => $mgr->name]);
            }
        }

        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|email|unique:pgsql_crm.crm_users,email',
                'mobile' => 'nullable|string|max:20',
                'role' => 'nullable|string|max:100',
                'status' => 'nullable|string|max:50',
                'password' => 'required|string|min:6',
                'manager' => 'nullable|string|max:255',
                'max_quot_discount' => 'nullable|string|max:100',
                'revenue_target' => 'nullable|string|max:100',
                'shift_start' => 'nullable|date_format:H:i,H:i:s',
                'shift_end' => 'nullable|date_format:H:i,H:i:s',
                'jd_lead_assign' => 'nullable|in:yes,no',
                'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
                'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        if ($request->hasFile('avatar') || $request->hasFile('profile_image')) {
            $avatarFile = $request->file('avatar') ?? $request->file('profile_image');
            if ($avatarFile && $avatarFile->isValid()) {
                $filename = 'emp_' . time() . '_' . uniqid() . '.' . $avatarFile->getClientOriginalExtension();
                $avatarFile->storeAs('crm/employees', $filename, 'public');
                $validated['avatar'] = 'crm/employees/' . $filename;
                $validated['profile_image'] = 'crm/employees/' . $filename;
            }
        }

        $this->ensureCrmUserColumn('revenue_target', 'varchar(100) NULL');
        $validated['role'] = $this->resolveRoleValue($request->input('role'));
        if (($validated['role'] ?? '') === '') {
            $validated['role'] = 'user';
        }
        $rawStatus = strtolower(trim((string) $request->input('status', 'active')));
        $validated['status'] = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
        $validated['jd_lead_assign'] = strtolower((string) ($validated['jd_lead_assign'] ?? 'no')) === 'yes' ? 'yes' : 'no';
        $validated['max_quot_discount'] = (string) ($validated['max_quot_discount'] ?? '0');
        $validated['revenue_target'] = $this->normalizeRevenueTarget($request->input('revenue_target'));
        $validated['shift_start'] = $validated['shift_start'] ?? \App\Models\CrmAttendanceSession::DUTY_START;
        $validated['shift_end'] = $validated['shift_end'] ?? \App\Models\CrmAttendanceSession::DUTY_END;
        $validated['password'] = \Illuminate\Support\Facades\Hash::make($validated['password']);
        $this->ensureCrmUsersRoleFlexible();

        try {
            $employee = CrmUser::create($validated);
        } catch (\Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'role') || str_contains($msg, 'check constraint')) {
                try {
                    $this->ensureCrmUsersRoleFlexible();
                    $employee = CrmUser::create($validated);
                } catch (\Throwable $e2) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Could not create employee: ' . $e2->getMessage(),
                        'data' => null,
                    ], 500);
                }
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not create employee: ' . $e->getMessage(),
                    'data' => null,
                ], 500);
            }
        }

        $options = [];
        try {
            $options = $this->employeeFormOptions();
        } catch (\Throwable $e) {
            $options = [];
        }

        return response()->json([
            'success' => true,
            'message' => 'Employee created successfully.',
            'data' => [
                'employee' => $this->employeePayload($employee),
                'options' => $options,
            ],
        ], 201);
    }

    public function update(Request $request, $id)
    {
        if ($request->filled('jd_lead_assign')) {
            $jd = strtolower(trim((string) $request->input('jd_lead_assign')));
            $request->merge([
                'jd_lead_assign' => in_array($jd, ['1', 'true', 'yes', 'on'], true) ? 'yes' : 'no',
            ]);
        }
        if ($request->filled('manager') && is_numeric($request->input('manager'))) {
            $mgr = CrmUser::find((int) $request->input('manager'));
            if ($mgr) {
                $request->merge(['manager' => $mgr->name]);
            }
        }

        try {
            parent::update($request, $id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not update employee: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Employee updated successfully.',
            'data' => [
                'employee' => $this->employeePayload(CrmUser::find($id)),
            ],
        ]);
    }

    /**
     * One API to set employee status.
     * Body: { "status": "active" } or { "status": "inactive" }
     */
    public function toggleStatusApi(Request $request, $id)
    {
        $employee = CrmUser::find((int) $id);
        if (!$employee) {
            return response()->json([
                'success' => false,
                'message' => 'Employee not found.',
                'data' => null,
            ], 404);
        }

        $status = strtolower(trim((string) $request->input('status', '')));
        if (!in_array($status, ['active', 'inactive'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Pass status as active or inactive.',
                'data' => null,
            ], 422);
        }

        $employee->update(['status' => $status]);

        return response()->json([
            'success' => true,
            'message' => $status === 'active' ? 'Account activated.' : 'Account deactivated.',
            'data' => [
                'employee' => $this->employeePayload($employee->fresh()),
                'status' => $status,
                'status_label' => $status === 'active' ? 'Active' : 'Inactive',
            ],
        ]);
    }

    public function destroy($id)
    {
        parent::destroy($id);

        return response()->json([
            'success' => true,
            'message' => 'Employee deleted successfully. Lead / quotation assignments were cleared.',
        ]);
    }

    /**
     * One permissions API (role + employee). Same query/body keys; only `type` differs.
     * GET|POST /api/crm/employees/permissions
     */
    public function permissions(Request $request)
    {
        // Accept employee_id (= crm_users.id)
        $empId = $request->input('employee_id', $request->query('employee_id'));
        if ($empId !== null && $empId !== '') {
            $request->query->set('employee_id', (int) $empId);
            $request->merge(['employee_id' => (int) $empId]);
        }

        // Keep role on query so parent can filter employees by role
        $roleParam = trim((string) $request->input('role', $request->query('role', '')));
        if ($roleParam !== '') {
            $request->query->set('role', $roleParam);
            $request->merge(['role' => $roleParam]);
        }

        $type = $this->permissionType($request);

        if ($type === 'role') {
            $request->query->remove('employee_id');
            $request->request->remove('employee_id');
        } elseif ($type === 'employee' && $request->filled('employee_id')) {
            // parent resolves role from employee when role query empty
        }

        $data = parent::permissions($request)->getData();

        // Rebuild roles for API — never expose Admin / Super Admin
        $roles = collect($data['roles'] ?? [])
            ->map(function ($role) {
                if (is_array($role)) {
                    return trim((string) ($role['name'] ?? $role['id'] ?? ''));
                }
                if (is_object($role)) {
                    return trim((string) ($role->name ?? $role->id ?? ''));
                }

                return trim((string) $role);
            })
            ->filter(fn ($role) => $role !== '' && !$this->isRestrictedPermissionRole($role))
            ->unique(fn ($role) => strtolower($role))
            ->sort()
            ->values()
            ->all();

        $selectedRole = is_string($data['selectedRole'] ?? null)
            ? trim((string) $data['selectedRole'])
            : null;
        if ($selectedRole === '' || $this->isRestrictedPermissionRole($selectedRole)) {
            $selectedRole = $roles[0] ?? null;
        } else {
            // Prefer canonical casing from filtered list
            $matched = collect($roles)->first(
                fn ($role) => strcasecmp((string) $role, (string) $selectedRole) === 0
            );
            $selectedRole = $matched ?: ($roles[0] ?? null);
        }

        $employees = collect($data['employees'] ?? [])
            ->filter(function ($emp) use ($selectedRole) {
                $role = is_object($emp) ? ($emp->role ?? null) : ($emp['role'] ?? null);
                if ($this->isRestrictedPermissionRole($role)) {
                    return false;
                }
                if ($selectedRole === null || $selectedRole === '') {
                    return true;
                }

                return strcasecmp(trim((string) $role), trim((string) $selectedRole)) === 0;
            })
            ->map(fn ($emp) => $this->employeePayload($emp))
            ->values();

        $selectedEmployee = $this->employeePayload($data['selectedEmployee'] ?? null);
        if ($selectedEmployee && $this->isRestrictedPermissionRole($selectedEmployee['role'] ?? null)) {
            $selectedEmployee = null;
        }
        if ($selectedEmployee && $selectedRole
            && strcasecmp(trim((string) ($selectedEmployee['role'] ?? '')), trim((string) $selectedRole)) !== 0) {
            $selectedEmployee = null;
        }

        $employeeId = $type === 'employee'
            ? (int) ($selectedEmployee['id'] ?? $request->query('employee_id', 0) ?: 0) ?: null
            : null;

        // Shape roles for mobile/web CRM dropdowns
        $roleOptions = collect($roles)->map(fn ($role) => [
            'id' => (string) $role,
            'name' => (string) $role,
        ])->values()->all();

        $modules = $this->permissionModules();
        $permissions = is_array($data['permissions'] ?? null)
            ? $data['permissions']
            : $this->permissionMatrix([], true);

        return response()->json([
            'success' => true,
            'message' => 'Employee permissions fetched successfully.',
            'data' => [
                'type' => $type,
                'role' => $selectedRole,
                'employee_id' => $employeeId,
                'roles' => $roles,
                'role_options' => $roleOptions,
                'employees' => $employees,
                'selected_role' => $selectedRole,
                'selected_employee' => $type === 'employee' ? $selectedEmployee : null,
                'has_employee_override' => (bool) ($data['hasEmployeeOverride'] ?? false),
                'modules' => $modules,
                'permissions' => $permissions,
            ],
        ]);
    }

    public function savePermissions(Request $request)
    {
        if ($request->filled('employee_id')) {
            $request->merge(['employee_id' => (int) $request->input('employee_id')]);
        }

        $validated = $request->validate([
            'type' => 'nullable|in:role,employee',
            'role' => 'required_without:employee_id|nullable|string|max:100',
            'employee_id' => 'nullable|integer|exists:pgsql_crm.crm_users,id',
            'permissions' => 'nullable|array',
            'reset_employee_override' => 'nullable|in:1',
        ]);

        $type = $this->permissionType($request);
        $employee = ($type === 'employee' && !empty($validated['employee_id']))
            ? CrmUser::findOrFail($validated['employee_id'])
            : null;
        $role = $employee?->role ?? $this->resolveRoleValue($validated['role'] ?? '');

        if ($this->isRestrictedPermissionRole($role)) {
            return response()->json([
                'success' => false,
                'message' => 'Admin / Super Admin permissions cannot be edited here.',
                'data' => null,
            ], 422);
        }

        if ($employee && $this->isRestrictedPermissionRole($employee->role ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Admin / Super Admin employees cannot have permission overrides.',
                'data' => null,
            ], 422);
        }

        $permissionRecord = CrmPermissions::firstOrNewForRole($role);
        $storedPermissions = is_array($permissionRecord->permissions) ? $permissionRecord->permissions : [];

        $fromForm = $this->permissionMatrix($validated['permissions'] ?? [], false);
        $protectedDiscountApproval = null;
        if (!$this->canManageDiscountApprovalPermission()) {
            $currentMatrix = $employee
                ? CrmPermissions::resolve($role, $employee->id, $storedPermissions)
                : CrmPermissions::roleMatrix($role, $storedPermissions);
            $protectedDiscountApproval = $this->currentDiscountApprovalFlags($currentMatrix);
            $fromForm['quotations']['discount_approval'] = $protectedDiscountApproval;
        }

        if ($type === 'employee' && $employee) {
            $employeeKey = (string) $employee->id;
            if ($request->boolean('reset_employee_override')) {
                unset($storedPermissions['_employee_overrides'][$employeeKey]);
                if (empty($storedPermissions['_employee_overrides'])) {
                    unset($storedPermissions['_employee_overrides']);
                }
                $message = 'Employee now uses role default permissions.';
            } else {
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
                    $message = 'Employee override saved.';
                }
            }
        } else {
            $overrides = CrmPermissions::rebuildOverridesForRoleChange($role, $storedPermissions, $fromForm);
            $storedPermissions = $fromForm;
            if ($overrides !== []) {
                $storedPermissions['_employee_overrides'] = $overrides;
            }
            $message = 'Role permissions saved for all users of this role.';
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

        $request->merge([
            'type' => $type,
            'role' => $role,
            'employee_id' => $employee?->id,
        ]);
        if ($employee) {
            $request->query->set('employee_id', $employee->id);
            $request->query->set('type', 'employee');
        } else {
            $request->query->set('role', $role);
            $request->query->set('type', 'role');
            $request->query->remove('employee_id');
        }

        $payload = $this->permissions($request)->getData(true);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $payload['data'] ?? null,
        ]);
    }

    protected function permissionType(Request $request): string
    {
        $type = strtolower(trim((string) $request->input('type', $request->query('type', ''))));
        if (in_array($type, ['role', 'employee'], true)) {
            return $type;
        }

        return $request->filled('employee_id') || $request->filled('id') ? 'employee' : 'role';
    }

    /**
     * Full Attendance Overview — same as web /crm/employee/att (list + filters + summary).
     * Admin query: page, search, role, employee_id, status, from, to.
     * Non-admin users are restricted to their own records and receive no employee/search filters.
     */
    public function attendance(Request $request)
    {
        if ($this->attendanceCsvRequested($request)) {
            return parent::attendanceExport($request);
        }

        if ($request->filled('page_no') && !$request->filled('page')) {
            $request->merge(['page' => max(1, (int) $request->input('page_no'))]);
        }

        $data = parent::attindex($request)->getData();
        $employees = $data['employees'];
        $filters = $data['filters'] ?? [];
        $day = $filters['to'] ?? $filters['from'] ?? now()->toDateString();
        $month = \Carbon\Carbon::parse($day);
        $selfOnlyId = !empty($data['attendanceSelfOnly'])
            ? (int) ($filters['employee_id'] ?? 0) ?: $this->attendanceSelfOnlyUserId()
            : null;
        if ($selfOnlyId) {
            unset($filters['search'], $filters['role'], $filters['employee_id']);
        }

        // Day KPIs (org-wide for admin; self-only for employee)
        $dayKpis = \App\Models\CrmAttendanceSession::attendanceKpis($day, $day, $selfOnlyId);
        $dayWorkHrs = \App\Models\CrmAttendanceSession::totalWorkingHrs(
            $selfOnlyId ? [$selfOnlyId] : [],
            $day,
            $day
        );

        return response()->json([
            'success' => true,
            'message' => 'Attendance fetched successfully.',
            'data' => [
                'title' => 'Attendance Overview',
                'date' => $day,
                'showing' => [
                    'from' => $employees->firstItem(),
                    'to' => $employees->lastItem(),
                    'total' => $employees->total(),
                ],
                'employees' => collect($employees->items())->map(function ($item) use ($data, $month) {
                    $usesSessions = !empty($data['attendanceUsesSessions']);
                    $emp = $usesSessions ? ($item->user ?? null) : $item;
                    $loginAt = $usesSessions ? ($item->login_at ?? null) : ($item->last_login_at ?? null);
                    $logoutAt = $usesSessions ? ($item->logout_at ?? null) : null;
                    $sessionOpen = $usesSessions && $item->isOpen();
                    $missedCheckOut = $usesSessions && $item->missedCheckOut();
                    $status = $usesSessions
                        ? ($sessionOpen ? 'active' : ($missedCheckOut ? 'missed_checkout' : 'logged_out'))
                        : strtolower((string) ($item->status ?? 'inactive'));
                    $statusLabel = $usesSessions
                        ? ($sessionOpen ? 'Checked In' : ($missedCheckOut ? 'Missed Check Out' : 'Checked Out'))
                        : ucfirst($status);

                    $employeeId = (int) ($emp->id ?? $item->user_id ?? $item->id ?? 0);
                    $name = (string) ($emp->name ?? $item->name ?? 'Employee');
                    $role = (string) ($emp->role ?? $item->role ?? 'user');

                    $device = \App\Models\CrmAttendanceSession::deviceMeta(
                        $usesSessions ? ($item->source ?? null) : 'web',
                        $usesSessions ? ($item->user_agent ?? null) : null
                    );

                    $dutySecs = $usesSessions
                        ? \App\Models\CrmAttendanceSession::dutySeconds(
                            $loginAt,
                            $logoutAt,
                            $item->scheduled_start_at ?? null,
                            $item->scheduled_end_at ?? null
                        )
                        : 0.0;
                    $dutyHrs = round($dutySecs / 3600, 1);

                    $monthly = $employeeId > 0
                        ? \App\Models\CrmAttendanceSession::monthlyStatsForUser($employeeId, $month)
                        : [];

                    return [
                        'session_id' => $usesSessions ? (int) ($item->id ?? 0) : null,
                        'employee_id' => $employeeId > 0 ? $employeeId : null,
                        'name' => $name,
                        'role' => $role,
                        'role_label' => ucwords(str_replace('_', ' ', $role)),
                        'avatar_url' => $emp instanceof CrmUser ? $emp->avatar_url : null,
                        'login_date' => $usesSessions && $item->scheduled_start_at
                            ? $item->scheduled_start_at->format('d M Y')
                            : ($loginAt ? $loginAt->format('d M Y') : null),
                        'check_in' => $loginAt ? $loginAt->format('h:i A') : null,
                        'check_out' => $logoutAt ? $logoutAt->format('h:i A') : null,
                        'scheduled_start_at' => $usesSessions ? $item->scheduled_start_at?->toIso8601String() : null,
                        'scheduled_end_at' => $usesSessions ? $item->scheduled_end_at?->toIso8601String() : null,
                        'working_hrs' => $dutyHrs,
                        'working_hrs_label' => number_format($dutyHrs, 1) . ' hrs',
                        'ip_address' => $usesSessions
                            ? ($item->ip_address ?: null)
                            : ($item->ip_address ?: null),
                        'device' => $device['device'],
                        'device_label' => $device['device_label'],
                        'status' => $status,
                        'status_label' => $statusLabel,
                        'session_open' => $usesSessions ? $sessionOpen : null,
                        'missed_check_out' => $missedCheckOut,
                        'detail_url' => $employeeId > 0
                            ? url('/api/crm/employees/attendance/' . $employeeId)
                            : null,
                        // Month-wise for this employee
                        'month' => (string) ($monthly['month'] ?? $month->format('Y-m')),
                        'present_days' => (float) ($monthly['present_days'] ?? 0),
                        'absent_days' => (float) ($monthly['absent_days'] ?? 0),
                        'full_days' => (int) ($monthly['full_days'] ?? 0),
                        'half_days' => (int) ($monthly['half_days'] ?? 0),
                        'total_working_hrs' => (float) ($monthly['working_hrs'] ?? 0),
                        'total_working_hrs_label' => (string) ($monthly['working_hrs_label'] ?? '0.0 hrs'),
                    ];
                })->values(),
                'pagination' => $this->pages($employees),
                'filters' => $filters,
                'filter_options' => [
                    'roles' => $selfOnlyId ? [] : collect($data['roles'] ?? [])->values()->all(),
                    'employees' => $selfOnlyId ? [] : collect($data['employeeOptions'] ?? [])->map(fn ($e) => [
                        'id' => (int) ($e->id ?? $e['id'] ?? 0),
                        'name' => (string) ($e->name ?? $e['name'] ?? ''),
                    ])->values()->all(),
                    'statuses' => [
                        ['id' => 'active', 'name' => 'Checked In'],
                        ['id' => 'logged_out', 'name' => 'Checked Out'],
                        ['id' => 'missed_checkout', 'name' => 'Missed Check Out'],
                    ],
                ],
                'capabilities' => [
                    'can_search_employees' => !$selfOnlyId,
                    'can_filter_employees' => !$selfOnlyId,
                ],
                // Day cards (admin = all; employee = self only)
                'cards' => [
                    'date' => $day,
                    'self_only' => (bool) $selfOnlyId,
                    'total_employees' => (int) ($dayKpis['total'] ?? 0),
                    'present' => (int) ($dayKpis['present'] ?? 0),
                    'absent' => (int) ($dayKpis['absent'] ?? 0),
                    'late' => (int) ($dayKpis['late'] ?? 0),
                    'half_day' => (int) ($dayKpis['half_day'] ?? 0),
                    'working_hrs' => (float) ($dayWorkHrs['total_working_hrs'] ?? 0),
                    'working_hrs_label' => (string) ($dayWorkHrs['total_working_hrs_label'] ?? '0.0 hrs'),
                    'total_working_hrs' => (float) ($dayWorkHrs['total_working_hrs'] ?? 0),
                    'total_working_hrs_label' => (string) ($dayWorkHrs['total_working_hrs_label'] ?? '0.0 hrs'),
                    'duty_time' => (string) ($dayKpis['duty_time'] ?? '9:30 AM - 6:30 PM'),
                ],
            ],
        ]);
    }

    /**
     * One employee's full attendance history — same as web /crm/employee/att/{id}.
     * Query: page, status, from, to, export=csv
     * No from/to → all sessions (not today-only like the web page default).
     */
    public function attendanceShow(Request $request, int $id)
    {
        $selfOnlyId = $this->attendanceSelfOnlyUserId();
        if ($selfOnlyId && (int) $id !== $selfOnlyId) {
            return response()->json([
                'success' => false,
                'message' => 'You can only view your own attendance.',
                'data' => null,
            ], 403);
        }

        if ($this->attendanceCsvRequested($request)) {
            return parent::attendanceExportEmployee($request, $id);
        }

        if ($request->filled('page_no') && !$request->filled('page')) {
            $request->merge(['page' => max(1, (int) $request->input('page_no'))]);
        }

        // API detail: omit dates → full history (web page still defaults to today)
        if (!$request->filled('from') && !$request->filled('to')
            && !$request->filled('date') && !$request->filled('date_from') && !$request->filled('date_to')) {
            $request->attributes->set('attendance_all_dates', true);
        }

        $data = parent::attShow($request, $id)->getData();
        $employee = $data['employee'];
        $sessions = $data['sessions'];
        $summary = $data['summary'] ?? [];
        $filters = $data['filters'] ?? [];
        $empRow = $this->employeePayload($employee) ?? [];
        $monthRef = !empty($filters['to'])
            ? \Carbon\Carbon::parse($filters['to'])
            : now();
        $monthly = \App\Models\CrmAttendanceSession::monthlyStatsForUser((int) $employee->id, $monthRef);

        return response()->json([
            'success' => true,
            'message' => 'Attendance detail fetched successfully.',
            'data' => [
                'title' => 'Attendance Detail',
                'employee' => array_merge($empRow, [
                    'role_label' => ucwords(str_replace('_', ' ', (string) ($employee->role ?: 'user'))),
                    'month' => (string) ($monthly['month'] ?? $monthRef->format('Y-m')),
                    'present_days' => (float) ($monthly['present_days'] ?? 0),
                    'absent_days' => (float) ($monthly['absent_days'] ?? 0),
                    'full_days' => (int) ($monthly['full_days'] ?? 0),
                    'half_days' => (int) ($monthly['half_days'] ?? 0),
                    'total_working_hrs' => (float) ($monthly['working_hrs'] ?? 0),
                    'total_working_hrs_label' => (string) ($monthly['working_hrs_label'] ?? '0.0 hrs'),
                ]),
                'summary' => [
                    'month' => (string) ($monthly['month'] ?? $monthRef->format('Y-m')),
                    'present_days' => (float) ($monthly['present_days'] ?? 0),
                    'absent_days' => (float) ($monthly['absent_days'] ?? 0),
                    'total_working_hrs' => (float) ($monthly['working_hrs'] ?? 0),
                    'total_working_hrs_label' => (string) ($monthly['working_hrs_label'] ?? '0.0 hrs'),
                    'total_sessions' => (int) ($summary['total_sessions'] ?? 0),
                    'today' => (int) ($summary['today'] ?? 0),
                    'open' => (int) ($summary['open'] ?? 0),
                ],
                'showing' => [
                    'from' => $sessions->firstItem(),
                    'to' => $sessions->lastItem(),
                    'total' => $sessions->total(),
                ],
                'sessions' => collect($sessions->items())->map(function ($session) {
                    $loginAt = $session->login_at ?? null;
                    $logoutAt = $session->logout_at ?? null;
                    $open = $session->isOpen();
                    $missedCheckOut = $session->missedCheckOut();
                    $durationMinutes = null;
                    if ($loginAt && $logoutAt) {
                        $durationMinutes = round($loginAt->diffInMinutes($logoutAt));
                    } elseif ($loginAt && $open) {
                        $durationMinutes = round($loginAt->diffInMinutes(now()));
                    }

                    $device = \App\Models\CrmAttendanceSession::deviceMeta($session->source ?? null, $session->user_agent ?? null);

                    return [
                        'id' => (int) $session->id,
                        'login_date' => ($session->scheduled_start_at ?: $loginAt)?->format('d M Y'),
                        'check_in' => $loginAt ? $loginAt->format('h:i A') : null,
                        'check_out' => $logoutAt ? $logoutAt->format('h:i A') : null,
                        'login_at' => $loginAt ? $loginAt->toIso8601String() : null,
                        'logout_at' => $logoutAt ? $logoutAt->toIso8601String() : null,
                        'scheduled_start_at' => $session->scheduled_start_at?->toIso8601String(),
                        'scheduled_end_at' => $session->scheduled_end_at?->toIso8601String(),
                        'duration_minutes' => $durationMinutes,
                        'ip_address' => $session->ip_address ?: null,
                        'location_label' => $device['location_label'],
                        'device' => $device['device'],
                        'device_icon' => $device['device_icon'],
                        'device_label' => $device['device_label'],
                        'source' => $session->source ?: null,
                        'session_open' => $open,
                        'missed_check_out' => $missedCheckOut,
                        'status' => $open ? 'active' : ($missedCheckOut ? 'missed_checkout' : 'logged_out'),
                        'status_label' => $open
                            ? 'Checked In'
                            : ($missedCheckOut ? 'Missed Check Out' : 'Checked Out'),
                    ];
                })->values(),
                'pagination' => $this->pages($sessions),
                'filters' => $filters,
                'filter_options' => [
                    'statuses' => [
                        ['id' => 'active', 'name' => 'Checked In'],
                        ['id' => 'logged_out', 'name' => 'Checked Out'],
                        ['id' => 'missed_checkout', 'name' => 'Missed Check Out'],
                    ],
                ],
            ],
        ]);
    }

    protected function attendanceCsvRequested(Request $request): bool
    {
        return strtolower((string) $request->query('export')) === 'csv'
            || strtolower((string) $request->query('format')) === 'csv';
    }

    /**
     * Static + CRM Settings options for employee forms.
     *
     * @return array<string, mixed>
     */
    protected function employeeFormOptions(): array
    {
        // Roles = Admin + CRM Settings designations (same as web create/edit)
        $designations = [];
        try {
            $query = CrmDesignation::query()->orderBy('name');
            if (Schema::connection('pgsql_crm')->hasColumn('crm_designations', 'status')) {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereIn('status', ['active', 'Active', '1', 1]);
                });
            }
            $designations = $query->get(['id', 'name', 'status'])
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'status' => $row->status ?? 'active',
                ])
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $designations = [];
        }

        $roles = collect($this->designationRoleOptions())
            ->map(function ($label, $value) use ($designations) {
                $id = is_numeric($value) ? (string) $label : (string) $value;
                $name = $this->roleLabel($id);
                $designationId = null;
                foreach ($designations as $row) {
                    if (strcasecmp((string) ($row['name'] ?? ''), $id) === 0
                        || strcasecmp((string) ($row['name'] ?? ''), (string) $label) === 0) {
                        $designationId = (int) $row['id'];
                        break;
                    }
                }

                return [
                    'id' => $id,
                    'name' => $name === '—' ? (string) $label : $name,
                    'designation_id' => $designationId,
                ];
            })
            ->values()
            ->all();

        // Keep Admin first in API dropdown
        usort($roles, function ($a, $b) {
            $aAdmin = strcasecmp((string) ($a['id'] ?? ''), 'admin') === 0 ? 0 : 1;
            $bAdmin = strcasecmp((string) ($b['id'] ?? ''), 'admin') === 0 ? 0 : 1;
            if ($aAdmin !== $bAdmin) {
                return $aAdmin <=> $bAdmin;
            }

            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        // Same list as web create: Sales Manager users only
        $managerNames = $this->salesManagerNames();
        $managers = CrmUser::query()
            ->whereIn('name', $managerNames)
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'role' => $u->role,
            ])
            ->values()
            ->all();

        // Keep order / include names even if id lookup missed
        if (count($managers) === 0 && count($managerNames) > 0) {
            $managers = collect($managerNames)->map(fn ($name, $i) => [
                'id' => $i + 1,
                'name' => (string) $name,
                'role' => 'Sales Manager',
            ])->values()->all();
        }

        $statuses = [
            ['id' => 'active', 'name' => 'Active'],
            ['id' => 'inactive', 'name' => 'Inactive'],
        ];

        return [
            'roles' => $roles,
            'designation' => $designations,
            'managers' => $managers,
            'status' => $statuses,
            'jd_lead_assign' => [
                ['id' => 'yes', 'name' => 'Yes'],
                ['id' => 'no', 'name' => 'No'],
            ],
        ];
    }

    protected function matchEmployeeDesignationId(array $options, $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        foreach ($options as $opt) {
            if (strcasecmp((string) ($opt['name'] ?? ''), $name) === 0) {
                return isset($opt['id']) ? (int) $opt['id'] : null;
            }
        }

        return null;
    }

    /** Lean admin object (no attendance / card clutter). */
    protected function adminPayload($employee): ?array
    {
        if (!$employee) {
            return null;
        }

        $id = (int) ($employee->id ?? 0);

        return [
            'id' => $id,
            'name' => (string) ($employee->name ?? ''),
            'email' => (string) ($employee->email ?? ''),
            'mobile' => (string) ($employee->mobile ?? ''),
            'role' => (string) ($employee->role ?? 'admin'),
            'role_label' => ucwords(str_replace('_', ' ', (string) ($employee->role ?? 'admin'))),
            'status' => strtolower((string) ($employee->status ?? 'active')),
            'shift_start' => substr((string) ($employee->shift_start ?? \App\Models\CrmAttendanceSession::DUTY_START), 0, 5),
            'shift_end' => substr((string) ($employee->shift_end ?? \App\Models\CrmAttendanceSession::DUTY_END), 0, 5),
            'avatar_url' => $employee instanceof CrmUser ? $employee->avatar_url : null,
            'is_admin' => true,
        ];
    }

    /** Employee list row: profile + monthly attendance only. */
    protected function employeeListPayload($employee): ?array
    {
        if (!$employee) {
            return null;
        }

        $id = (int) ($employee->id ?? 0);
        $stats = $id > 0
            ? \App\Models\CrmAttendanceSession::monthlyStatsForUser($id)
            : [];

        return [
            'id' => $id,
            'name' => (string) ($employee->name ?? ''),
            'email' => (string) ($employee->email ?? ''),
            'mobile' => (string) ($employee->mobile ?? ''),
            'role' => (string) ($employee->role ?? ''),
            'role_label' => ucwords(str_replace('_', ' ', (string) ($employee->role ?? ''))),
            'status' => strtolower((string) ($employee->status ?? '')),
            'manager' => (string) ($employee->manager ?? ''),
            'shift_start' => substr((string) ($employee->shift_start ?? \App\Models\CrmAttendanceSession::DUTY_START), 0, 5),
            'shift_end' => substr((string) ($employee->shift_end ?? \App\Models\CrmAttendanceSession::DUTY_END), 0, 5),
            'avatar_url' => $employee instanceof CrmUser ? $employee->avatar_url : null,
            'present_days' => (float) ($stats['present_days'] ?? 0),
            'absent_days' => (float) ($stats['absent_days'] ?? 0),
            'full_days' => (int) ($stats['full_days'] ?? 0),
            'half_days' => (int) ($stats['half_days'] ?? 0),
            'working_hrs' => (float) ($stats['working_hrs'] ?? 0),
            'working_hrs_label' => (string) ($stats['working_hrs_label'] ?? '0.0 hrs'),
            'is_admin' => false,
        ];
    }

    protected function employeePayload($employee): ?array
    {
        if (!$employee) {
            return null;
        }

        if ($this->isRestrictedPermissionRole($employee->role ?? null)) {
            return $this->adminPayload($employee);
        }

        $row = $employee instanceof CrmUser
            ? $employee->toArray()
            : (array) $employee;

        unset($row['password'], $row['remember_token'], $row['user_id'], $row['employee_id']);

        if ($employee instanceof CrmUser) {
            $row['avatar_url'] = $employee->avatar_url;
            $row['profile_image_url'] = $employee->profile_image_url;
        }

        $row['shift_start'] = substr(
            (string) ($row['shift_start'] ?? $employee->shift_start ?? \App\Models\CrmAttendanceSession::DUTY_START),
            0,
            5
        );
        $row['shift_end'] = substr(
            (string) ($row['shift_end'] ?? $employee->shift_end ?? \App\Models\CrmAttendanceSession::DUTY_END),
            0,
            5
        );

        $userId = (int) ($row['id'] ?? 0);
        if ($userId > 0 && !isset($row['present_days'])) {
            $stats = \App\Models\CrmAttendanceSession::monthlyStatsForUser($userId);
            $row['present_days'] = (float) ($stats['present_days'] ?? 0);
            $row['full_days'] = (int) ($stats['full_days'] ?? 0);
            $row['half_days'] = (int) ($stats['half_days'] ?? 0);
            $row['absent_days'] = (float) ($stats['absent_days'] ?? 0);
            $row['working_hrs'] = (float) ($stats['working_hrs'] ?? 0);
            $row['working_hrs_label'] = (string) ($stats['working_hrs_label'] ?? '0.0 hrs');
        }

        $row['is_admin'] = false;

        return $row;
    }

    protected function pages($paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
