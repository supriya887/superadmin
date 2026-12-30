<?php

namespace App\Support;

use App\Models\CrmEmployeePermission;
use App\Models\CrmUser;

/**
 * CRM menu / action permissions.
 * Admin & Super Admin → everything.
 * Other roles → preset defaults, then saved role row, then per-employee override.
 */
class CrmPermissions
{
    public const ACTIONS = ['view', 'add', 'edit', 'delete'];

    /** Modules shown on Employee Permissions + login API. */
    public static function catalog(): array
    {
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
                // Tab under Quotations (track request status)
                'discount_status' => 'Discount Status (Quotations tab)',
                // Sidebar menu + approve / reject inbox
                'discount_approval' => 'Discount Approval (Sidebar)',
                'send_invoice' => 'Send Invoice',
                'update_status_of_invoice_and_quotation' => 'Update Status of Invoice and Quotation',
                'quotation_validity' => 'Change Quotation Validity',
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

    public static function normalizeRole(?string $role): string
    {
        $role = strtolower(trim((string) $role));
        $role = str_replace(['_', '-', '/'], ' ', $role);
        $role = preg_replace('/\s+/', ' ', $role) ?? $role;

        return trim($role);
    }

    public static function isAdminRole(?string $role): bool
    {
        $n = self::normalizeRole($role);
        $compact = str_replace(' ', '', $n);

        return in_array($n, [
            'admin',
            'super admin',
            'administrator',
            'super administrator',
        ], true) || in_array($compact, [
            'admin',
            'superadmin',
            'administrator',
            'superadministrator',
        ], true);
    }

    /**
     * CRM web routes sit behind Super Admin panel login (session userName),
     * not auth('crm'). Panel users get full CRM access.
     */
    public static function isPanelSuperAdmin(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }

        return session()->has('userName') || session()->has('userId');
    }

    /** Bucket used for presets (flexible designation names). */
    public static function roleFamily(?string $role): string
    {
        if (self::isAdminRole($role)) {
            return 'admin';
        }

        $n = self::normalizeRole($role);
        $compact = str_replace(' ', '', $n);

        if (str_contains($n, 'sales manager') || $n === 'manager' || $compact === 'salesmanager') {
            return 'sales_manager';
        }
        if (
            str_contains($n, 'sales executive')
            || $compact === 'salesexecutive'
            || $compact === 'se'
            || $n === 'sales'
        ) {
            return 'sales_executive';
        }
        if (
            str_contains($n, 'order')
            || str_contains($n, 'operations')
            || $compact === 'orderteam'
        ) {
            return 'order_team';
        }
        if (
            str_contains($n, 'account')
            || str_contains($n, 'finance')
            || $compact === 'accountteam'
        ) {
            return 'account_team';
        }

        return 'other';
    }

    /** Empty grid; $default fills every action. */
    public static function matrix(array $values = [], bool $default = false): array
    {
        $permissions = [];
        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $itemLabel) {
                foreach (self::ACTIONS as $action) {
                    $permissions[$moduleKey][$itemKey][$action] =
                        (bool) ($values[$moduleKey][$itemKey][$action] ?? $default);
                }
            }
        }

        return $permissions;
    }

    /**
     * How the simple On/Off UI expands a feature.
     * view = menu only | approve = view+edit | full = view+add+edit
     */
    public static function itemMode(string $moduleKey, string $itemKey): string
    {
        if (in_array($itemKey, [
            'reports',
            'attendance_overview',
            'employees',
            'discount_status',
        ], true)) {
            return 'view';
        }
        if ($itemKey === 'discount_approval') {
            return 'approve';
        }

        return 'full';
    }

    /** True if any action is on (for the simple switch). */
    public static function itemEnabled(array $permissions, string $moduleKey, string $itemKey): bool
    {
        $flags = $permissions[$moduleKey][$itemKey] ?? [];

        return !empty($flags['view']) || !empty($flags['add']) || !empty($flags['edit']) || !empty($flags['delete']);
    }

    /**
     * Build full matrix from simple access[module][item] = 1 checkboxes.
     * Expand selected items according to their catalog access mode.
     */
    public static function matrixFromAccess(array $access, ?string $role = null): array
    {
        $grid = self::matrix([], false);
        $family = self::roleFamily($role);

        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $itemLabel) {
                if (empty($access[$moduleKey][$itemKey])) {
                    continue;
                }

                $mode = self::itemMode($moduleKey, $itemKey);

                if ($mode === 'view') {
                    $grid[$moduleKey][$itemKey]['view'] = true;
                } elseif ($mode === 'approve') {
                    $grid[$moduleKey][$itemKey]['view'] = true;
                    $grid[$moduleKey][$itemKey]['edit'] = true;
                    $grid[$moduleKey][$itemKey]['add'] = true;
                } else {
                    $grid[$moduleKey][$itemKey]['view'] = true;
                    $grid[$moduleKey][$itemKey]['add'] = true;
                    $grid[$moduleKey][$itemKey]['edit'] = true;
                }
            }
        }

        return $grid;
    }

    /** Short hint under each feature on the simple UI. */
    public static function itemHint(string $moduleKey, string $itemKey): string
    {
        return match ($itemKey) {
            'dashboard' => 'Home screen',
            'leads', 'jd_leads', 'exhibition_leads', 'import_leads' => 'Lead list & create',
            'follow_ups' => 'Call / follow-up list',
            'quotations' => 'Create & manage quotations',
            'discount_status' => 'Quotations → Discount Status tab (see request status)',
            'discount_approval' => 'Sidebar → Discount Approval (approve / reject)',
            'send_invoice' => 'Send invoice emails',
            'update_status_of_invoice_and_quotation' => 'Change invoice / quotation status',
            'quotation_validity' => 'Edit validity days / expiry date on a quotation',
            'crm_deals' => 'Deals & order status',
            'reports' => 'Sales reports',
            'employees' => 'View employee list',
            'employee_permissions' => 'Edit role permissions',
            'attendance_overview' => 'Attendance',
            'services_providers' => 'Plans & providers',
            'crm_settings' => 'CRM settings',
            default => '',
        };
    }

    /** Turn selected module keys on (view/add/edit; delete only when $withDelete). */
    protected static function enable(array &$grid, array $items, bool $withDelete = false): void
    {
        $actions = $withDelete
            ? self::ACTIONS
            : ['view', 'add', 'edit'];

        foreach ($items as $moduleKey => $itemKeys) {
            foreach ((array) $itemKeys as $itemKey) {
                if (!isset($grid[$moduleKey][$itemKey])) {
                    continue;
                }
                foreach ($actions as $action) {
                    $grid[$moduleKey][$itemKey][$action] = true;
                }
            }
        }
    }

    protected static function enableView(array &$grid, array $items): void
    {
        foreach ($items as $moduleKey => $itemKeys) {
            foreach ((array) $itemKeys as $itemKey) {
                if (isset($grid[$moduleKey][$itemKey])) {
                    $grid[$moduleKey][$itemKey]['view'] = true;
                }
            }
        }
    }

    /**
     * Built-in defaults when a role has no saved row yet.
     *
     * - Admin: everything (handled separately)
     * - Sales Executive: own leads (view/add/edit), follow-ups, quotations, send invoice, own CRM deals
     *   — no discount tab, no update invoice/quotation status, no discount approval
     * - Order Team: CRM deals
     * - Account Team: CRM deals + send invoice + invoice status
     * - Sales Manager: sales stack; Discount Approval requires an explicit grant
     */
    public static function presetForRole(?string $role): array
    {
        $grid = self::matrix([], false);
        $family = self::roleFamily($role);

        if ($family === 'admin') {
            return self::matrix([], true);
        }

        if ($family === 'sales_executive') {
            // View / Add / Edit (no delete) for sales work on own records
            self::enable($grid, [
                'dashboard' => ['dashboard'],
                'leads' => ['leads', 'jd_leads', 'exhibition_leads', 'import_leads'],
                'follow_up' => ['follow_ups'],
                'quotations' => ['quotations', 'send_invoice'],
                'deals' => ['crm_deals'],
            ]);
            // Discount Status tab (Quotations) — not Discount Approval sidebar
            self::enableView($grid, [
                'quotations' => ['discount_status'],
                'reports' => ['reports'],
                'manage' => ['attendance_overview'],
            ]);
            // Explicitly off: discount approval + update status
            foreach (['discount_approval', 'update_status_of_invoice_and_quotation'] as $offKey) {
                if (isset($grid['quotations'][$offKey])) {
                    foreach (self::ACTIONS as $action) {
                        $grid['quotations'][$offKey][$action] = false;
                    }
                }
            }

            return $grid;
        }

        if ($family === 'order_team') {
            self::enable($grid, [
                'dashboard' => ['dashboard'],
                'deals' => ['crm_deals'],
            ]);

            return $grid;
        }

        if ($family === 'account_team') {
            self::enable($grid, [
                'dashboard' => ['dashboard'],
                'deals' => ['crm_deals'],
                'quotations' => ['send_invoice', 'update_status_of_invoice_and_quotation'],
            ]);

            return $grid;
        }

        if ($family === 'sales_manager') {
            self::enable($grid, [
                'dashboard' => ['dashboard'],
                'leads' => ['leads', 'jd_leads', 'exhibition_leads', 'import_leads'],
                'follow_up' => ['follow_ups'],
                'quotations' => [
                    'quotations',
                    'update_status_of_invoice_and_quotation',
                    'quotation_validity',
                ],
                'deals' => ['crm_deals'],
                'reports' => ['reports'],
            ]);
            self::enableView($grid, [
                'quotations' => ['discount_status'],
                'manage' => ['attendance_overview', 'employees'],
            ]);
            return $grid;
        }

        // Unknown designation: dashboard only until configured
        self::enableView($grid, [
            'dashboard' => ['dashboard'],
        ]);

        return $grid;
    }

    /** Merge saved flags onto a base grid (only keys present in $saved). */
    protected static function overlay(array $base, array $saved): array
    {
        unset($saved['_employee_overrides']);

        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $itemLabel) {
                if (!isset($saved[$moduleKey][$itemKey]) || !is_array($saved[$moduleKey][$itemKey])) {
                    continue;
                }
                foreach (self::ACTIONS as $action) {
                    if (array_key_exists($action, $saved[$moduleKey][$itemKey])) {
                        $base[$moduleKey][$itemKey][$action] =
                            (bool) $saved[$moduleKey][$itemKey][$action];
                    }
                }
            }
        }

        return $base;
    }

    /** Case-insensitive permission row for a role. */
    public static function permissionRecordForRole(?string $role): ?CrmEmployeePermission
    {
        $role = trim((string) $role);
        if ($role === '') {
            return null;
        }

        try {
            $exact = CrmEmployeePermission::query()->where('role', $role)->first();
            if ($exact) {
                return $exact;
            }

            return CrmEmployeePermission::query()
                ->whereRaw('LOWER(TRIM(role)) = ?', [strtolower($role)])
                ->orderBy('id')
                ->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Load or create the role permission row (normalizes casing to $role). */
    public static function firstOrNewForRole(string $role): CrmEmployeePermission
    {
        $role = trim($role);
        $existing = self::permissionRecordForRole($role);
        if ($existing) {
            if ($existing->role !== $role) {
                $existing->role = $role;
            }

            return $existing;
        }

        return new CrmEmployeePermission(['role' => $role]);
    }

    /** Raw permissions JSON for a role (empty array when none). */
    public static function savedForRole(?string $role): array
    {
        $record = self::permissionRecordForRole($role);
        $saved = $record?->permissions;

        return is_array($saved) ? $saved : [];
    }

    /** True when any action flag is present in an override payload. */
    public static function hasEmployeeOverride(array $saved, $employeeId): bool
    {
        $override = $saved['_employee_overrides'][(string) $employeeId] ?? null;
        if (!is_array($override) || $override === []) {
            return false;
        }

        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $_) {
                if (!isset($override[$moduleKey][$itemKey]) || !is_array($override[$moduleKey][$itemKey])) {
                    continue;
                }
                foreach (self::ACTIONS as $action) {
                    if (array_key_exists($action, $override[$moduleKey][$itemKey])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Compare two full matrices. */
    public static function matrixEquals(array $a, array $b): bool
    {
        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $_) {
                foreach (self::ACTIONS as $action) {
                    $left = (bool) ($a[$moduleKey][$itemKey][$action] ?? false);
                    $right = (bool) ($b[$moduleKey][$itemKey][$action] ?? false);
                    if ($left !== $right) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * Only flags that differ from the role matrix (true user override).
     * Role updates then still flow to users for unchanged keys.
     */
    public static function overrideDiff(array $roleMatrix, array $employeeMatrix): array
    {
        $diff = [];
        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $_) {
                foreach (self::ACTIONS as $action) {
                    $roleVal = (bool) ($roleMatrix[$moduleKey][$itemKey][$action] ?? false);
                    $empVal = (bool) ($employeeMatrix[$moduleKey][$itemKey][$action] ?? false);
                    if ($roleVal === $empVal) {
                        continue;
                    }
                    $diff[$moduleKey][$itemKey][$action] = $empVal;
                }
            }
        }

        return $diff;
    }

    /**
     * Role matrix only (no employee overlay).
     *
     * @param  array<string, mixed>|null  $saved
     */
    public static function roleMatrix(?string $role, ?array $saved = null): array
    {
        return self::resolve($role, null, $saved);
    }

    /**
     * Rebuild employee override map after a role change.
     * - Drop overrides that matched the old role (now inherit new role)
     * - Keep intentional differences as a diff against the new role
     *
     * @param  array<string, mixed>  $oldSaved
     * @param  array<string, mixed>  $newRoleMatrix
     * @return array<string, array>
     */
    public static function rebuildOverridesForRoleChange(?string $role, array $oldSaved, array $newRoleMatrix): array
    {
        $oldOverrides = $oldSaved['_employee_overrides'] ?? [];
        if (!is_array($oldOverrides) || $oldOverrides === []) {
            return [];
        }

        $oldRoleMatrix = self::roleMatrix($role, $oldSaved);
        $next = [];

        foreach ($oldOverrides as $employeeId => $override) {
            if (!is_array($override)) {
                continue;
            }
            $oldEffective = self::overlay($oldRoleMatrix, $override);
            // Snapshot of old role defaults — drop so user inherits new role grants
            if (self::matrixEquals($oldEffective, $oldRoleMatrix)) {
                continue;
            }
            $diff = self::overrideDiff($newRoleMatrix, $oldEffective);
            if ($diff !== []) {
                $next[(string) $employeeId] = $diff;
            }
        }

        return $next;
    }

    /**
     * Final matrix for a role (+ optional employee override).
     *
     * Flow: role defaults apply to every user of that role → per-user override only
     * changes flags that differ.
     *
     * @param  array<string, mixed>|null  $saved  raw crm_employee_permissions.permissions
     */
    public static function resolve(?string $role, $employeeId = null, ?array $saved = null): array
    {
        if (self::isAdminRole($role)) {
            return self::matrix([], true);
        }

        $saved = $saved ?? [];
        $base = self::presetForRole($role);

        $roleOnly = $saved;
        unset($roleOnly['_employee_overrides']);
        if (!empty($roleOnly)) {
            $base = self::overlay($base, $roleOnly);
        }

        if ($employeeId && self::hasEmployeeOverride($saved, $employeeId)) {
            $override = $saved['_employee_overrides'][(string) $employeeId] ?? [];
            if (is_array($override)) {
                $base = self::overlay($base, $override);
            }
        }

        return $base;
    }

    public static function forUser(CrmUser $user): array
    {
        $role = trim((string) ($user->role ?? ''));
        if (self::isAdminRole($role)) {
            return self::matrix([], true);
        }

        $saved = self::savedForRole($role);

        return self::resolve($role, $user->id, $saved);
    }

    public static function allows(?CrmUser $user, string $itemKey, string $action = 'view'): bool
    {
        if (self::isPanelSuperAdmin()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        if (self::isAdminRole($user->role ?? null)) {
            return true;
        }

        $matrix = self::forUser($user);
        foreach (self::catalog() as $moduleKey => $module) {
            if (!isset($module['items'][$itemKey])) {
                continue;
            }

            return !empty($matrix[$moduleKey][$itemKey][$action]);
        }

        // Fallback: item key may be passed where module was nested loosely
        foreach ($matrix as $module) {
            if (!isset($module[$itemKey]) || !is_array($module[$itemKey])) {
                continue;
            }

            return !empty($module[$itemKey][$action]);
        }

        return false;
    }

    /** Account Team / Admin / explicit send_invoice permission. */
    public static function canSendInvoice(?CrmUser $user): bool
    {
        if (self::isPanelSuperAdmin()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        if (self::isAdminRole($user->role ?? null)) {
            return true;
        }

        if (self::roleFamily($user->role ?? null) === 'account_team') {
            return true;
        }

        return self::allows($user, 'send_invoice', 'view')
            || self::allows($user, 'send_invoice', 'add')
            || self::allows($user, 'send_invoice', 'edit');
    }

    /** Discount Approval sidebar — Admin / Super Admin only. */
    public static function canApproveDiscount(?CrmUser $user): bool
    {
        if (self::isPanelSuperAdmin()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        return self::isAdminRole($user->role ?? null);
    }

    /** Quotations → Discount Status tab (employees can track their requests). */
    public static function canViewDiscountStatus(?CrmUser $user): bool
    {
        if (self::isPanelSuperAdmin()) {
            return true;
        }

        if (!$user) {
            return false;
        }

        if (self::isAdminRole($user->role ?? null)) {
            return true;
        }

        return self::allows($user, 'discount_status', 'view');
    }

    /**
     * Admin / Order / Account see everyone's records.
     * Sales Manager does NOT — they see self + executives under them (team scope).
     */
    public static function seesAllRecords(?CrmUser $user): bool
    {
        if (!$user) {
            return false;
        }

        $family = self::roleFamily($user->role ?? null);

        return in_array($family, ['admin', 'order_team', 'account_team'], true);
    }

    /** Sales Manager → team scope (self + reports). */
    public static function seesTeamRecords(?CrmUser $user): bool
    {
        if (!$user) {
            return false;
        }

        return self::roleFamily($user->role ?? null) === 'sales_manager';
    }

    /**
     * Persist presets for Sales Executive / Order / Account / Sales Manager.
     * Fills empty rows and replaces legacy "everything ON" rows.
     * Keeps per-employee overrides.
     *
     * @param  list<string>  $roles
     */
    public static function ensureRoleDefaults(iterable $roles): void
    {
        foreach ($roles as $role) {
            $role = trim((string) $role);
            if ($role === '' || self::isAdminRole($role)) {
                continue;
            }

            $family = self::roleFamily($role);
            if ($family === 'other') {
                continue;
            }

            try {
                $record = CrmEmployeePermission::query()->firstOrNew(['role' => $role]);
                $existing = is_array($record->permissions) ? $record->permissions : [];
                $overrides = $existing['_employee_overrides'] ?? null;

                // Keep hand-tuned role rows; only fill empty / legacy all-on
                if ($record->exists && self::hasModuleData($existing) && !self::looksLikeLegacyAllOn($existing)) {
                    $preset = self::presetForRole($role);
                    $changed = false;

                    // Compact full employee snapshots → diffs so role grants keep flowing
                    if (self::compactEmployeeOverrides($existing, $role)) {
                        $changed = true;
                    }

                    foreach (['send_invoice', 'discount_status', 'discount_approval', 'update_status_of_invoice_and_quotation', 'quotation_validity'] as $itemKey) {
                        if (!self::hasCatalogItem($existing, 'quotations', $itemKey)) {
                            $existing['quotations'][$itemKey] =
                                $preset['quotations'][$itemKey]
                                ?? self::matrix([], false)['quotations'][$itemKey];
                            $changed = true;
                        }
                    }
                    // Account Team must keep Send Invoice on (core job)
                    if (
                        $family === 'account_team'
                        && !self::itemEnabled($existing, 'quotations', 'send_invoice')
                    ) {
                        $existing['quotations']['send_invoice'] =
                            $preset['quotations']['send_invoice']
                            ?? ['view' => true, 'add' => true, 'edit' => true, 'delete' => false];
                        $changed = true;
                    }
                    // Sales Executive: leads/follow-up/quotations/send invoice/CRM deals + Discount Status tab;
                    // no Discount Approval sidebar, no update status
                    if ($family === 'sales_executive') {
                        if (!self::itemEnabled($existing, 'quotations', 'send_invoice')) {
                            $existing['quotations']['send_invoice'] =
                                $preset['quotations']['send_invoice']
                                ?? ['view' => true, 'add' => true, 'edit' => true, 'delete' => false];
                            $changed = true;
                        }
                        if (empty($existing['quotations']['discount_status']['view'])) {
                            $existing['quotations']['discount_status'] = [
                                'view' => true, 'add' => false, 'edit' => false, 'delete' => false,
                            ];
                            $changed = true;
                        }
                        foreach (['discount_approval', 'update_status_of_invoice_and_quotation'] as $offKey) {
                            foreach (self::ACTIONS as $action) {
                                if (!empty($existing['quotations'][$offKey][$action])) {
                                    $existing['quotations'][$offKey][$action] = false;
                                    $changed = true;
                                }
                            }
                        }
                        foreach (['leads' => ['leads', 'jd_leads', 'exhibition_leads', 'import_leads'], 'follow_up' => ['follow_ups'], 'quotations' => ['quotations'], 'deals' => ['crm_deals']] as $mod => $items) {
                            foreach ($items as $itemKey) {
                                foreach (['view', 'add', 'edit'] as $action) {
                                    if (empty($existing[$mod][$itemKey][$action])) {
                                        $existing[$mod][$itemKey][$action] = true;
                                        $changed = true;
                                    }
                                }
                            }
                        }
                    }
                    if ($changed) {
                        $record->permissions = $existing;
                        $record->save();
                    }
                    continue;
                }

                $permissions = self::presetForRole($role);
                if (!empty($overrides) && is_array($overrides)) {
                    $permissions['_employee_overrides'] = $overrides;
                }
                $record->permissions = $permissions;
                $record->save();
            } catch (\Throwable $e) {
                // ignore DB issues during boot of page
            }
        }
    }

    /**
     * Convert full per-employee matrices into diffs vs role; drop redundant copies.
     * Mutates $saved in place. Returns true when something changed.
     */
    protected static function compactEmployeeOverrides(array &$saved, ?string $role): bool
    {
        $overrides = $saved['_employee_overrides'] ?? null;
        if (!is_array($overrides) || $overrides === []) {
            return false;
        }

        $roleMatrix = self::roleMatrix($role, $saved);
        $next = [];
        $changed = false;

        foreach ($overrides as $employeeId => $override) {
            if (!is_array($override)) {
                $changed = true;
                continue;
            }
            $effective = self::overlay($roleMatrix, $override);
            if (self::matrixEquals($effective, $roleMatrix)) {
                $changed = true;
                continue;
            }
            $diff = self::overrideDiff($roleMatrix, $effective);
            if ($diff === []) {
                $changed = true;
                continue;
            }
            if ($diff !== $override) {
                $changed = true;
            }
            $next[(string) $employeeId] = $diff;
        }

        if (!$changed && count($next) === count($overrides)) {
            return false;
        }

        if ($next === []) {
            unset($saved['_employee_overrides']);
        } else {
            $saved['_employee_overrides'] = $next;
        }

        return true;
    }

    protected static function hasModuleData(array $permissions): bool
    {
        foreach (self::catalog() as $moduleKey => $module) {
            if (isset($permissions[$moduleKey]) && is_array($permissions[$moduleKey])) {
                return true;
            }
        }

        return false;
    }

    protected static function hasCatalogItem(array $permissions, string $module, string $item): bool
    {
        return isset($permissions[$module][$item]) && is_array($permissions[$module][$item]);
    }

    /** Old default was every checkbox ON — replace with role presets. */
    protected static function looksLikeLegacyAllOn(array $permissions): bool
    {
        $checked = 0;
        $on = 0;
        foreach (self::catalog() as $moduleKey => $module) {
            foreach ($module['items'] as $itemKey => $_) {
                // Skip modules added later so old rows still count as legacy all-on
                if (in_array($itemKey, ['send_invoice', 'discount_status'], true)) {
                    continue;
                }
                foreach (self::ACTIONS as $action) {
                    if (!array_key_exists($action, $permissions[$moduleKey][$itemKey] ?? [])) {
                        continue 3;
                    }
                    $checked++;
                    if (!empty($permissions[$moduleKey][$itemKey][$action])) {
                        $on++;
                    }
                }
            }
        }

        return $checked > 0 && $on === $checked;
    }

    /** Flat rows for login / React menus. */
    public static function loginRows(CrmUser $user): array
    {
        $role = trim((string) ($user->role ?? ''));
        $matrix = self::forUser($user);
        $rows = [];
        $moduleId = 1;

        foreach (self::catalog() as $groupKey => $group) {
            foreach ($group['items'] as $itemKey => $itemName) {
                $flags = $matrix[$groupKey][$itemKey] ?? [];
                $rows[] = [
                    'module_id' => $moduleId++,
                    'module_key' => $itemKey,
                    'module_name' => $itemName,
                    'group_name' => $group['label'],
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
}
