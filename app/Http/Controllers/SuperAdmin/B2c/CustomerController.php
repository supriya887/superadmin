<?php

namespace App\Http\Controllers\SuperAdmin\B2c;

use App\Http\Controllers\Controller;
use App\Models\B2cUser;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Database\Query\JoinClause; 

class CustomerController extends Controller
{
    protected $request;
    protected $user;
    public function __construct(B2cUser $user, Request $request)
    {
        $this->user = $user;
        $this->request = $request;
    }
    public function customer_list(Request $request)
    {
        $activeCustomersCount = B2cUser::where('status', 1)->count();
        $inactiveCustomersCount = B2cUser::where('status', 0)->count();
        $closedCustomersCount = B2cUser::where('status', 2)->count();
        $totalCustomersCount = B2cUser::count();

        $customerServiceChips = Provider::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(static fn ($provider) => [
                'value' => (string) $provider->id,
                'label' => (string) $provider->name,
            ]);

        return view('superadmin.b2c_customers.index', compact(
            'activeCustomersCount',
            'inactiveCustomersCount',
            'closedCustomersCount',
            'totalCustomersCount',
            'customerServiceChips'
        ));
    }

    public function customer_list_table()
    {
        $draw              = $this->request->get('draw');
        $start             = max(0, (int) $this->request->get('start', 0));
        $rowPerPage        = (int) $this->request->get('length', 10);
        if ($rowPerPage <= 0) {
            $rowPerPage = 10;
        }
        $orderArray        = $this->request->get('order');
        $columnNameArray   = $this->request->get('columns');

        $search_name         = $this->request->get('search_name');
        $search_email        = $this->request->get('search_email');
        $search_mobile       = $this->request->get('search_mobile');
        $search_gstin        = $this->request->get('search_gstin');
        $search_company_name = $this->request->get('search_company_name');
        $filterStatus        = $this->request->get('filter_status');
        $filterProviderId    = (int) $this->request->get('provider_id', 0);
        $globalSearchValue   = trim((string) ($this->request->get('search')['value'] ?? ''));

        if (!empty($orderArray) && isset($columnNameArray[$orderArray[0]['column']]['data'])) {
            $columnSortOrder = strtolower((string) $orderArray[0]['dir']) === 'asc' ? 'asc' : 'desc';
            $columnName      = (string) $columnNameArray[$orderArray[0]['column']]['data'];
            if (!in_array($columnName, ['id', 'name', 'email', 'mobile', 'gstin', 'company_name', 'status'], true)) {
                $columnName = 'id';
            }
        } else {
            $columnSortOrder = 'desc';
            $columnName      = 'id';
        }

        // Base query for B2C users (pgsql_customer.b2c_users)
        $query = B2cUser::query();

        if ($filterStatus !== null && $filterStatus !== '') {
            $query->where('status', (int) $filterStatus);
        }

        if ($filterProviderId > 0) {
            $planIds = Plan::query()
                ->where('provider_id', $filterProviderId)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            if ($planIds !== []) {
                $userIds = Order::query()
                    ->whereRaw("LOWER(COALESCE(order_type, 'b2c')) = 'b2c'")
                    ->whereIn('plan_id', $planIds)
                    ->whereNotNull('user_id')
                    ->pluck('user_id')
                    ->map(static fn ($id) => (int) $id)
                    ->unique()
                    ->all();

                $query->whereIn('id', $userIds !== [] ? $userIds : [0]);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Apply custom search on fields (from filter boxes)
        if (!empty($search_name)) {
            $query->where('name', 'ilike', '%' . $search_name . '%');
        }
        if (!empty($search_email)) {
            $query->where('email', 'ilike', '%' . $search_email . '%');
        }
        if (!empty($search_mobile)) {
            $query->where('mobile', 'ilike', '%' . $search_mobile . '%');
        }
        if (!empty($search_gstin)) {
            $query->where('gstin', 'ilike', '%' . $search_gstin . '%');
        }
        if (!empty($search_company_name)) {
            $query->where('company_name', 'ilike', '%' . $search_company_name . '%');
        }

        // Apply global search if available
        if ($globalSearchValue !== '') {
            $query->where(function ($q) use ($globalSearchValue) {
                $q->where('name', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('email', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('mobile', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('gstin', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('company_name', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('company_address', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('country', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('state', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('city', 'ilike', '%' . $globalSearchValue . '%')
                  ->orWhere('pincode', 'ilike', '%' . $globalSearchValue . '%');
            });
        }

        $totalData = B2cUser::count();
        $totalFiltered = (clone $query)->count();

        $arrData = $query->orderBy($columnName, $columnSortOrder)
            ->offset($start)
            ->limit($rowPerPage)
            ->get();

        // Preload latest plan names per B2C user
        $userIds = $arrData->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $userPlans = [];
        if ($userIds !== []) {
            $orders = Order::query()
                ->with('plan:id,name')
                ->whereRaw("LOWER(COALESCE(order_type, 'b2c')) = 'b2c'")
                ->whereIn('user_id', $userIds)
                ->orderByDesc('id')
                ->get(['id', 'user_id', 'plan_id']);

            foreach ($orders as $order) {
                $uid = (int) ($order->user_id ?? 0);
                $pName = trim((string) ($order->plan->name ?? ''));
                if ($uid > 0 && $pName !== '') {
                    $userPlans[$uid][$pName] = true;
                }
            }
        }

        $data = [];
        foreach ($arrData as $user) {
            $uid = (int) $user->id;
            $name = trim((string) ($user->name ?? '')) ?: '-';
            $company = trim((string) ($user->company_name ?? ''));
            $email = trim((string) ($user->email ?? '')) ?: '-';
            $mobile = trim((string) ($user->mobile ?? '')) ?: '-';
            $initial = strtoupper(substr($name !== '-' ? $name : 'C', 0, 1));

            $customerHtml = '<div class="d-flex align-items-center gap-2">'
                . '<span class="avatar-sm" style="display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;background:#E6F1FD;color:#0355AC;font-weight:600;">' . e($initial) . '</span>'
                . '<div>'
                . '<div class="fw-semibold">' . e($name) . '</div>'
                . ($company !== '' ? '<div class="text-muted small">' . e($company) . '</div>' : '<div class="text-muted small">ID: #' . $uid . '</div>')
                . '</div>'
                . '</div>';

            $contactHtml = '<div>'
                . '<div>' . e($email) . '</div>'
                . '<div class="text-muted small">' . e($mobile) . '</div>'
                . '</div>';

            $planNames = isset($userPlans[$uid]) ? array_keys($userPlans[$uid]) : [];
            $planIconsHtml = $planNames !== []
                ? e(implode(', ', array_slice($planNames, 0, 2))) . (count($planNames) > 2 ? ' +' . (count($planNames) - 2) : '')
                : '-';

            $statusInt = (int) ($user->status ?? 0);
            $statusBadge = match ($statusInt) {
                1 => '<span class="status-badge active">Active</span>',
                2 => '<span class="status-badge closed">Closed</span>',
                default => '<span class="status-badge inactive">Inactive</span>',
            };

            $editUrl = url('superadmin/b2c-customers-edit/' . $uid);
            $actionHtml = '<a class="action-btn" title="Edit" href="' . e($editUrl) . '"><i data-lucide="square-pen"></i></a>';

            $data[] = [
                'id'              => $uid,
                'name'            => $name,
                'email'           => $email,
                'mobile'          => $mobile,
                'gstin'           => (string) ($user->gstin ?? ''),
                'company_name'    => $company,
                'customer_html'   => $customerHtml,
                'contact_html'    => $contactHtml,
                'plan_icons_html' => $planIconsHtml,
                'status'          => $statusBadge,
                'action'          => $actionHtml,
            ];
        }

        $response = [
            'draw'            => (int) $draw,
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ];

        return response()->json($response);
    }

    public function add_customer($id = null)
    {
        $user = null;
        if ($id) {
            $user = B2cUser::find($id);
        }
        return view('superadmin.b2c_customers.form', compact('user'));
    }

    public function customer_validation(Request $request)
    {
        $userId = $request->input('id');

        if ($userId) {
            $rules = [
                'name' => 'required|string|max:255',
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique('pgsql_customer.b2c_users', 'email')->ignore($userId)],
                'mobile' => 'required|digits:10',
            ];
        } else {
            $rules = [
                'name' => 'required|string|max:255',
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique('pgsql_customer.b2c_users', 'email')],
                'mobile' => 'required|digits:10',
                'gstin' => 'required|string|max:15',
                'pan_no' => 'nullable|string|max:20',
                'company_name' => 'required|string|max:255',
                'company_address' => 'required|string|max:500',
                'country' => 'required|string|max:255',
                'state' => 'required|string|max:255',
                'city' => 'required|string|max:255',
                'postcode' => 'required|string|max:10',
                'status2' => 'required|in:0,1',
            ];
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['error' => true, 'messages' => $validator->errors()->toArray()]);
        }

        DB::connection('pgsql_customer')->beginTransaction();
        try {
            if ($userId) {
                $user = B2cUser::find($userId);
                if (!$user) {
                    return response()->json(['error' => true, 'message' => 'User not found!'], 404);
                }
                $user->name = $request->name;
                $user->email = $request->email;
                $user->mobile = $request->mobile;
                $user->save();
                $message = 'User updated successfully!';
            } else {
                B2cUser::create([
                    'name'     => $request->name,
                    'email'    => $request->email,
                    'mobile'   => $request->mobile,
                    'gstin'    => $request->gstin,
                    'pan_no'   => $request->pan_no,
                    'company_name' => $request->company_name,
                    'company_address' => $request->company_address,
                    'country'  => $request->country,
                    'state'    => $request->state,
                    'city'     => $request->city,
                    'pincode'  => $request->postcode,
                    'status'   => $request->status2,
                ]);
                $message = 'User created successfully!';
            }
            DB::connection('pgsql_customer')->commit();
            return response()->json(['success' => $message, 'redirect' => url('superadmin/b2c-customers-list')]);
        } catch (\Exception $e) {
            DB::connection('pgsql_customer')->rollBack();
            return response()->json(['error' => true, 'message' => 'Failed to process user: ' . $e->getMessage()], 500);
        }
    }

    public function delete_customer(Request $request)
    {
        $userId = $request->input('id');
        DB::connection('pgsql_customer')->beginTransaction();
        try {
            $user = B2cUser::find($userId);
            if ($user) {

                B2cUser::where('id', $userId)->delete();

                DB::connection('pgsql_customer')->commit();
                return response()->json(['success' => 'User soft-deleted successfully!']);
            } else {
                return response()->json(['error' => 'User not found!'], 404);
            }
        } catch (\Exception $e) {
            DB::connection('pgsql_customer')->rollBack();
            return response()->json(['error' => 'Failed to delete user: ' . $e->getMessage()], 500);
        }
    }
}
