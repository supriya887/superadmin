<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest as PurchaseRequestModel;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use App\Services\PurchaseRequestService;
class PurchaseRequest extends Controller
{
    
    public function index()
    {
        return view('superadmin.purchase_requests.index');
    }

    public function approve(Request $request, int $id)
    {
        $purchaseRequest = PurchaseRequestModel::findOrFail($id);

        if ($purchaseRequest->status !== 'pending') {
            return back()->with('warning', 'This request is no longer pending.');
        }
        
        $adminNotes = trim((string) $request->input('admin_notes', ''));
        // print_r($purchaseRequest);
        // die;
        try {
            $service = app(PurchaseRequestService::class);
            $service->approvePurchaseRequest($id, $adminNotes);
        } catch (\Throwable $e) {
            Log::error('purchase_request_approve_failed', [
                'request_id' => $id,
                'error'      => $e->getMessage(),
            ]);
            return back()->with('error', 'Failed to approve request: ' . $e->getMessage());
        }

        return back()->with('success', 'Purchase request approved successfully. Email sent to partner with checkout link.');
    }

    public function reject(Request $request, int $id)
    {
        $purchaseRequest = PurchaseRequestModel::findOrFail($id);

        if ($purchaseRequest->status !== 'pending') {
            return back()->with('warning', 'This request is no longer pending.');
        }

        $adminNotes = trim((string) $request->input('admin_notes', ''));

        $purchaseRequest->update([
            'status'      => PurchaseRequestModel::STATUS_REJECTED,
            'admin_notes' => $adminNotes ?: null,
        ]);

        return back()->with('success', 'Purchase request rejected successfully.');
    }

    
    public function purchaserequestslisttable(Request $request)
    {
        $draw = (int) $request->input('draw', 1);
        $start = max((int) $request->input('start', 0), 0);
        $length = max((int) $request->input('length', 10), 1);
        $tab = in_array($request->input('tab'), ['pending', 'approved', 'rejected', 'all'], true)
            ? $request->input('tab')
            : 'all';

        $columns = [
            0 => 'created_at',
            1 => 'created_at',
            2 => 'created_at',
            3 => 'created_at',
            4 => 'created_at',
            5 => 'status',
        ];

        $orderColIdx = (int) data_get($request->input('order', []), '0.column', 0);
        $orderBy = $columns[$orderColIdx] ?? 'created_at';
        $requestedDir = strtolower((string) data_get($request->input('order', []), '0.dir', 'desc'));
        $orderDir = in_array($requestedDir, ['asc', 'desc'], true) ? $requestedDir : 'desc';

        // Total without tab filter
        $recordsTotal = PurchaseRequestModel::query()->count();

        $base = PurchaseRequestModel::query()
            ->when($tab === 'pending', function ($query) {
                $query->whereIn('status', ['pending', '2', 2]);
            })
            ->when($tab === 'approved', function ($query) {
                $query->whereIn('status', ['approved', '1', 1]);
            })
            ->when($tab === 'rejected', function ($query) {
                $query->whereIn('status', ['rejected', '3', 3]);
            });

        $filtered = clone $base;

        $search = trim((string) data_get($request->input('search', []), 'value', ''));
        if ($search !== '') {
            // partners live on pgsql_auth — resolve IDs first, avoid cross-DB join/whereHas
            $partnerIds = \App\Models\Partner::query()
                ->where(function ($sp) use ($search) {
                    $sp->where('name', 'ilike', '%' . $search . '%')
                        ->orWhere('company_name', 'ilike', '%' . $search . '%')
                        ->orWhere('email', 'ilike', '%' . $search . '%')
                        ->orWhere('mobile', 'ilike', '%' . $search . '%');
                })
                ->limit(500)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter()
                ->values()
                ->all();

            $filtered->where(function ($q) use ($search, $partnerIds) {
                if ($partnerIds !== []) {
                    $q->whereIn('partner_id', $partnerIds);
                } else {
                    $q->whereRaw('1 = 0');
                }
                $q->orWhere('status', 'ilike', '%' . $search . '%');
            });
        }

        $recordsFiltered = (clone $filtered)->count();

        $rows = $filtered
            ->orderBy($orderBy, $orderDir)
            ->offset($start)
            ->limit($length)
            ->get();

        // Load partners in one query (cross-connection safe)
        $partnerMap = \App\Models\Partner::query()
            ->whereIn('id', $rows->pluck('partner_id')->filter()->unique()->values()->all() ?: [-1])
            ->get(['id', 'name', 'company_name', 'email', 'mobile'])
            ->keyBy('id');

        $data = $rows->map(function ($r) use ($partnerMap) {
            $partner = $partnerMap->get((int) $r->partner_id);
            $statusVal = strtolower(trim((string) $r->status));
            $label = 'Unknown';
            $badgeClass = 'pending';

            if (in_array($statusVal, ['pending', '2'], true)) {
                $label = 'Pending';
                $badgeClass = 'pending';
            } elseif (in_array($statusVal, ['approved', '1'], true)) {
                $label = 'Approved';
                $badgeClass = 'approved';
            } elseif (in_array($statusVal, ['rejected', '3'], true)) {
                $label = 'Rejected';
                $badgeClass = 'inactive';
            }

            return [
                'created_at' => $r->created_at ? $r->created_at->format('d M, Y H:i') : '—',
                'partner_name' => (string) ($partner->name ?? '—'),
                'company_name' => (string) ($partner->company_name ?? '—'),
                'email' => (string) ($partner->email ?? '—'),
                'mobile' => (string) ($partner->mobile ?? '—'),
                'row_status' => $label,
                'badge_class' => $badgeClass,
                'view_url' => url('superadmin/purchase-requests-show', $r->id),
            ];
        })->values();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    public function purchase_requests_show(int $id)
    {
        $purchaseRequest = PurchaseRequestModel::with([
            'partner',
            'customer',
            'plan',
            'cart.items.plan',
            'order.items.plan',
            'order.plan',
        ])->findOrFail($id);

        // Fallback: order linked on cart when purchase_requests.order_id is empty
        $oldOrder = $purchaseRequest->order;
        if (!$oldOrder && (int) ($purchaseRequest->cart?->order_id ?? 0) > 0) {
            $oldOrder = \App\Models\Order::query()
                ->with(['items.plan', 'plan'])
                ->find((int) $purchaseRequest->cart->order_id);
        }

        $orderItems = collect($oldOrder?->items ?? []);
        $orderPlans = $orderItems
            ->map(fn ($item) => $item->plan)
            ->filter()
            ->unique('id')
            ->values();

        $currentPlan = $oldOrder?->plan
            ?? $orderItems->first()?->plan
            ?? null;

        $previousPlan = null;
        if ((int) ($purchaseRequest->order_sub_id ?? 0) > 0) {
            $subItem = $orderItems->firstWhere('id', (int) $purchaseRequest->order_sub_id)
                ?? \App\Models\OrderItem::query()->with('plan')->find((int) $purchaseRequest->order_sub_id);
            $previousPlan = $subItem?->plan;
        }
        if (!$previousPlan) {
            $previousPlan = $currentPlan;
        }

        $cart = $purchaseRequest->cart;
        $cartItems = collect($cart?->items ?? []);

        return view('superadmin.purchase_requests.show', compact(
            'purchaseRequest',
            'oldOrder',
            'orderItems',
            'orderPlans',
            'currentPlan',
            'previousPlan',
            'cart',
            'cartItems'
        ));
    }
}
