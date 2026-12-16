<?php

namespace App\Http\Controllers\SuperAdmin\Crm\CrmSetting;

use App\Http\Controllers\Controller;
use App\Models\CrmDesignation;
use App\Models\CrmUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DesignationController extends Controller
{
    /**
     * Auto-ensure table exists in PostgreSQL database
     */
    private function ensureTableExists()
    {
        try {
            DB::connection('pgsql_crm')->statement("
                CREATE TABLE IF NOT EXISTS crm_designations (
                    id BIGSERIAL PRIMARY KEY,
                    name VARCHAR(255) NOT NULL,
                    department VARCHAR(255) NULL,
                    employee_count INT DEFAULT 0,
                    description TEXT NULL,
                    status VARCHAR(50) DEFAULT 'active',
                    created_at TIMESTAMP NULL,
                    updated_at TIMESTAMP NULL
                );
            ");

        } catch (\Throwable $e) {
            // Ignore if already handled
        }
    }

    /**
     * Display Designation listing.
     */
    public function index(Request $request)
    {
        $this->ensureTableExists();

        $query = CrmDesignation::query();

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('department', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        $employeeQuery = CrmUser::query();
        if (Schema::connection('pgsql_crm')->hasColumn('crm_users', 'status')) {
            $employeeQuery->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereIn('status', ['active', 'Active', '1', 1]);
            });
        }

        $employeeCounts = (clone $employeeQuery)
            ->whereNotNull('role')
            ->whereRaw("TRIM(role) <> ''")
            ->selectRaw('LOWER(TRIM(role)) as role_key, COUNT(*) as employee_count')
            ->groupBy('role_key')
            ->pluck('employee_count', 'role_key');

        $setEmployeeCount = static function (CrmDesignation $designation) use ($employeeCounts) {
            $roleKey = strtolower(trim((string) $designation->name));
            $designation->setAttribute('employee_count', (int) ($employeeCounts[$roleKey] ?? 0));
        };

        $allDesignations = CrmDesignation::query()->get(['id', 'name', 'department']);
        $allDesignations->each($setEmployeeCount);

        $designations = $query->orderByDesc('id')->get();
        $designations->each($setEmployeeCount);

        $totalDesignations = $allDesignations->count();
        $totalEmployees = (clone $employeeQuery)->count();

        $mostCommon = $allDesignations->sortByDesc('employee_count')->first();
        $mostCommonDesignation = $mostCommon ? $mostCommon->name : '—';

        $managementRoleKeys = $allDesignations
            ->filter(fn ($designation) => stripos((string) $designation->department, 'Management') !== false)
            ->map(fn ($designation) => strtolower(trim((string) $designation->name)))
            ->unique()
            ->values();
        $managementDesignations = $managementRoleKeys->sum(
            fn ($roleKey) => (int) ($employeeCounts[$roleKey] ?? 0)
        );

        $data = compact(
            'designations',
            'totalDesignations',
            'totalEmployees',
            'mostCommonDesignation',
            'managementDesignations'
        );
        $data['pageTitle'] = 'Designation';

        return view('superadmin.crm.crmsetting.designation.index', $data);
    }

    /**
     * Show create Designation form.
     */
    public function create()
    {
        $data['pageTitle'] = 'Add Designation';
        return view('superadmin.crm.crmsetting.designation.create', $data);
    }

    /**
     * Store Designation.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]);

        $designation = new CrmDesignation();
        $designation->name = $request->name;
        $designation->department = $request->department ?? 'General';
        $designation->description = $request->description;
        $designation->status = 'active';
        $designation->save();

        return redirect()
            ->route('crm.designation.index')
            ->with('success', 'Designation added successfully');
    }

    /**
     * Show edit Designation form.
     */
    public function edit($id)
    {
        $data['pageTitle'] = 'Edit Designation';
        $data['designation'] = CrmDesignation::findOrFail($id);

        return view('superadmin.crm.crmsetting.designation.edit', $data);
    }

    /**
     * Update Designation.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]);

        $designation = CrmDesignation::findOrFail($id);
        $designation->name = $request->name;
        $designation->department = $request->department ?? $designation->department;
        $designation->description = $request->description;
        $designation->save();

        return redirect()
            ->route('crm.designation.index')
            ->with('success', 'Designation updated successfully');
    }

    /**
     * Delete Designation.
     */
    public function destroy($id)
    {
        $designation = CrmDesignation::findOrFail($id);
        $designation->delete();

        return redirect()
            ->route('crm.designation.index')
            ->with('success', 'Designation deleted successfully');
    }
}
