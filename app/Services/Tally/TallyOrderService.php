<?php

namespace App\Services\Tally;

use App\Models\AdminSetting;
use App\Models\B2cUser;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\GstSplit;
use App\Support\OrderDomainHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TallyOrderService
{
    /**
     * Canonical Indian GST State/UT codes (01-38, plus special codes 97 & 99).
     *
     * @var array<string, string>
     */
    private const INDIAN_STATES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '25' => 'Daman and Diu',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
        '99' => 'Centre Jurisdiction',
    ];

    /**
     * Common state abbreviations, legacy names, and alternate spellings -> state code.
     *
     * @var array<string, string>
     */
    private const STATE_ALIASES = [
        'jk' => '01', 'j&k' => '01', 'jammu' => '01', 'kashmir' => '01', 'jammu & kashmir' => '01', 'jammu and kashmir' => '01',
        'hp' => '02', 'himachal' => '02', 'himachal pradesh' => '02',
        'pb' => '03', 'punjab' => '03',
        'ch' => '04', 'chandigarh' => '04',
        'uk' => '05', 'ut' => '05', 'ua' => '05', 'uttarakhand' => '05', 'uttaranchal' => '05',
        'hr' => '06', 'haryana' => '06',
        'dl' => '07', 'delhi' => '07', 'new delhi' => '07', 'nct of delhi' => '07', 'delhi ncr' => '07',
        'rj' => '08', 'rajasthan' => '08',
        'up' => '09', 'uttar pradesh' => '09',
        'br' => '10', 'bihar' => '10',
        'sk' => '11', 'sikkim' => '11',
        'ar' => '12', 'arunachal' => '12', 'arunachal pradesh' => '12',
        'nl' => '13', 'nagaland' => '13',
        'mn' => '14', 'manipur' => '14',
        'mz' => '15', 'mizoram' => '15',
        'tr' => '16', 'tripura' => '16',
        'ml' => '17', 'meghalaya' => '17',
        'as' => '18', 'assam' => '18',
        'wb' => '19', 'west bengal' => '19', 'bengal' => '19',
        'jh' => '20', 'jharkhand' => '20',
        'or' => '21', 'od' => '21', 'odisha' => '21', 'orissa' => '21',
        'cg' => '22', 'ct' => '22', 'chhattisgarh' => '22', 'chattisgarh' => '22',
        'mp' => '23', 'madhya pradesh' => '23',
        'gj' => '24', 'gujarat' => '24', 'gujrat' => '24',
        'dd' => '25', 'daman and diu' => '25', 'daman & diu' => '25',
        'dn' => '26', 'dnh' => '26', 'dadra and nagar haveli' => '26', 'dadra and nagar haveli and daman and diu' => '26',
        'mh' => '27', 'maharashtra' => '27', 'maharastra' => '27',
        'ka' => '29', 'karnataka' => '29', 'karnatka' => '29',
        'ga' => '30', 'goa' => '30',
        'ld' => '31', 'lakshadweep' => '31',
        'kl' => '32', 'kerala' => '32', 'kerela' => '32',
        'tn' => '33', 'tamil nadu' => '33', 'tamilnadu' => '33',
        'py' => '34', 'puducherry' => '34', 'pondicherry' => '34',
        'an' => '35', 'andaman and nicobar islands' => '35', 'andaman & nicobar' => '35', 'andaman' => '35',
        'ts' => '36', 'tg' => '36', 'telangana' => '36', 'telengana' => '36',
        'ap' => '37', 'andhra pradesh' => '37', 'andhra' => '37',
        'la' => '38', 'ladakh' => '38',
    ];

    /**
     * City / locality tokens (handles noisy addresses in customer.state like "Akurli Road", "ELECTRONIC CITY").
     *
     * @var array<string, string>
     */
    private const CITY_LOCALITY_STATE_CODES = [
        'mumbai' => '27', 'navi mumbai' => '27', 'thane' => '27', 'belapur' => '27', 'akurli' => '27',
        'kandivali' => '27', 'borivali' => '27', 'andheri' => '27', 'bandra' => '27', 'pune' => '27',
        'nagpur' => '27', 'nashik' => '27', 'aurangabad' => '27', 'kolhapur' => '27', 'solapur' => '27',
        'bengaluru' => '29', 'bangalore' => '29', 'electronic city' => '29', 'bannerghatta' => '29',
        'whitefield' => '29', 'mysuru' => '29', 'mysore' => '29', 'mangalore' => '29', 'mangaluru' => '29',
        'hubli' => '29', 'belagavi' => '29',
        'new delhi' => '07', 'delhi' => '07', 'dwarka' => '07', 'rohini' => '07', 'saket' => '07',
        'gurugram' => '06', 'gurgaon' => '06', 'faridabad' => '06', 'panipat' => '06', 'ambala' => '06',
        'noida' => '09', 'greater noida' => '09', 'ghaziabad' => '09', 'lucknow' => '09', 'kanpur' => '09',
        'varanasi' => '09', 'agra' => '09', 'prayagraj' => '09', 'meerut' => '09',
        'hyderabad' => '36', 'secunderabad' => '36', 'madhapur' => '36', 'gachibowli' => '36', 'warangal' => '36',
        'chennai' => '33', 'coimbatore' => '33', 'madurai' => '33', 'salem' => '33', 'tiruchirappalli' => '33',
        'ahmedabad' => '24', 'surat' => '24', 'vadodara' => '24', 'baroda' => '24', 'rajkot' => '24', 'gandhinagar' => '24',
        'kolkata' => '19', 'calcutta' => '19', 'howrah' => '19', 'siliguri' => '19', 'durgapur' => '19',
        'jaipur' => '08', 'udaipur' => '08', 'jodhpur' => '08', 'kota' => '08',
        'kochi' => '32', 'cochin' => '32', 'ernakulam' => '32', 'thiruvananthapuram' => '32', 'kozhikode' => '32',
        'indore' => '23', 'bhopal' => '23', 'jabalpur' => '23', 'gwalior' => '23',
        'bhubaneswar' => '21', 'cuttack' => '21',
        'patna' => '10',
        'ranchi' => '20', 'jamshedpur' => '20',
        'raipur' => '22',
        'guwahati' => '18',
        'ludhiana' => '03', 'amritsar' => '03', 'jalandhar' => '03', 'mohali' => '03',
        'dehradun' => '05', 'haridwar' => '05',
        'visakhapatnam' => '37', 'vijayawada' => '37', 'tirupati' => '37', 'guntur' => '37',
        'panaji' => '30', 'margao' => '30',
        'srinagar' => '01', 'jammu' => '01',
        'shimla' => '02',
    ];

    /**
     * Fetch pending orders ready for Tally sync with cursor pagination (TIZ-DEV-07, TIZ-DEV-12).
     *
     * @return array{
     *     orders: list<array<string, mixed>>,
     *     pagination: array{limit: int, next_cursor: ?int, has_more: bool}
     * }
     */
    public function pendingOrders(int $limit = 50, ?int $cursor = null): array
    {
        $limit = max(1, min(100, $limit));
        $orderCols = $this->tableColumns('pgsql_billing', 'orders');
        $invoiceCols = $this->tableColumns('pgsql_billing', 'invoice_mst');

        $query = Order::query()
            ->with(['items', 'items.plan', 'items.plan.provider', 'customer', 'plan', 'plan.provider', 'provider', 'partner', 'orderPoDetails'])
            ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) IN ('completed', 'paid', 'active', 'success')")
            ->orderBy('id', 'asc');

        if ($cursor !== null && $cursor > 0) {
            $query->where('id', '>', $cursor);
        }

        if (in_array('tally_invoiced_at', $orderCols, true)) {
            $query->whereNull('tally_invoiced_at');
        }
        if (in_array('tally_sync_status', $orderCols, true)) {
            $query->whereRaw("LOWER(TRIM(COALESCE(tally_sync_status, ''))) NOT IN ('synced', 'invoiced')");
        }
        if (in_array('tally_invoice_no', $orderCols, true)) {
            $query->where(function ($q): void {
                $q->whereNull('tally_invoice_no')->orWhere('tally_invoice_no', '=', '');
            });
        }

        if (in_array('order_id', $invoiceCols, true) && in_array('invoice_no', $invoiceCols, true)) {
            $hasActionType = in_array('action_type', $invoiceCols, true);
            $query->whereNotExists(function ($sub) use ($hasActionType): void {
                $sub->select(DB::raw(1))
                    ->from('invoice_mst')
                    ->whereColumn('invoice_mst.order_id', 'orders.id')
                    ->whereNotNull('invoice_mst.invoice_no')
                    ->where('invoice_mst.invoice_no', '!=', '');
                if ($hasActionType) {
                    $sub->whereRaw("LOWER(TRIM(COALESCE(invoice_mst.action_type, ''))) != 'credit_note'");
                }
            });
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $sliced = $rows->take($limit)->values();
        $nextCursor = $hasMore && $sliced->isNotEmpty() ? (int) $sliced->last()->id : null;

        return [
            'orders' => $sliced->map(fn (Order $order): array => $this->orderPayload($order))->all(),
            'pagination' => [
                'limit' => $limit,
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
            ],
        ];
    }

    /**
     * Build the normalized Tally API payload for a single Order.
     *
     * @return array<string, mixed>
     */
    public function orderPayload(Order $order): array
    {
        $order->loadMissing(['items', 'items.plan', 'items.plan.provider', 'customer', 'plan', 'plan.provider', 'provider', 'partner', 'orderPoDetails']);

        $supplier = $this->resolveSupplierEntity($order);
        $buyer = $this->resolveBuyerParty($order);
        $items = $this->buildReconciledItems($order, $buyer, $supplier);
        $amounts = $this->buildHeaderAmounts($order, $items);

        $gstAmount = (float) ($amounts['gst_amount'] ?? 0.0);
        $taxClassification = $gstAmount > 0.004 || $this->orderHasGst($order) ? 'Taxable' : 'Exempt';
        $rawStatus = strtolower(trim((string) ($order->status ?? 'pending')));
        $isCancelled = in_array($rawStatus, ['cancelled', 'canceled', 'rejected', 'failed', 'void'], true);
        $tallySyncStatus = $this->resolveTallySyncStatus($order);

        return [
            'order_id' => (int) $order->id,
            'order_no' => (string) ($order->order_no ?? ''),
            'order_date' => $order->created_at ? Carbon::parse($order->created_at)->timezone('Asia/Kolkata')->toDateString() : null,
            'source' => !empty($order->partner_id) ? 'partner' : 'direct',
            'order_type' => strtolower(trim((string) ($order->order_type ?? 'b2c'))),
            'order_category' => (string) ($order->order_category ?? 'new'),
            'partner_id' => $order->partner_id ? (int) $order->partner_id : null,
            'order_status' => (string) ($order->status ?? 'pending'),
            'payment_status' => (string) ($order->status ?? 'pending'),
            'is_cancelled' => $isCancelled,
            'tally_sync_status' => $tallySyncStatus,
            'place_of_supply' => $buyer['place_of_supply'],
            'place_of_supply_code' => $buyer['place_of_supply_code'],
            'gst_registration_type' => $buyer['gst_registration_type'],
            'tax_classification' => $taxClassification,
            'billing_entity' => $supplier,
            'bill_to' => $buyer,
            'customer' => $buyer,
            'partner' => $this->resolvePartnerSummary($order),
            'items' => $items,
            'amounts' => $amounts,
            'payment' => [
                'payment_mode' => $order->payment_mode,
                'payment_method' => $order->payment_method,
                'credit_used' => round((float) ($order->credit_used ?? 0), 2),
                'razorpay_order_id' => $order->razorpay_order_id,
                'razorpay_payment_id' => $order->razorpay_payment_id,
            ],
            'created_at' => $order->created_at ? Carbon::parse($order->created_at)->toIso8601String() : null,
            'updated_at' => $order->updated_at ? Carbon::parse($order->updated_at)->toIso8601String() : null,
        ];
    }

    /**
     * Optional acknowledgement hook from Tally before invoice posting (TIZ-DEV-08).
     * Records acknowledgement metadata without prematurely marking the order as invoiced.
     */
    public function acknowledge(Order $order, ?string $tallyRef = null, string $status = 'received'): Order
    {
        $orderCols = $this->tableColumns('pgsql_billing', 'orders');
        $updates = [];

        if ($tallyRef !== null && trim($tallyRef) !== '' && in_array('tally_ref', $orderCols, true)) {
            $updates['tally_ref'] = trim($tallyRef);
        }
        if (in_array('tally_ack_status', $orderCols, true)) {
            $updates['tally_ack_status'] = trim($status) !== '' ? trim($status) : 'received';
        }
        if (in_array('tally_acked_at', $orderCols, true)) {
            $updates['tally_acked_at'] = now();
        }
        if (in_array('tally_sync_status', $orderCols, true)) {
            $currentSync = strtolower(trim((string) ($order->tally_sync_status ?? '')));
            if (!in_array($currentSync, ['synced', 'invoiced'], true)) {
                $updates['tally_sync_status'] = 'acknowledged';
            }
        }
        if ($updates !== [] && in_array('updated_at', $orderCols, true)) {
            $updates['updated_at'] = now();
        }

        if ($updates !== []) {
            Order::query()->whereKey((int) $order->id)->update($updates);
            $order->refresh();
        }

        return $order;
    }

    /**
     * Idempotent invoice persistence with row locking, IRN/PDF update support, and 409 conflict detection (TIZ-DEV-08, TIZ-DEV-16).
     * Satisfies all NOT NULL constraints on public.invoice_mst.
     *
     * @param  array<string, mixed>  $validated
     * @return array{order: Order, invoice_no: string, idempotent_replay: bool}
     */
    public function saveInvoice(array $validated): array
    {
        $orderId = (int) ($validated['order_id'] ?? 0);
        $orderNo = trim((string) ($validated['order_no'] ?? ''));

        $order = $orderId > 0
            ? Order::query()->find($orderId)
            : Order::query()->where('order_no', $orderNo)->first();

        if (!$order) {
            throw new \InvalidArgumentException('Order not found.');
        }

        $invoiceNo = trim((string) $validated['invoice_no']);
        $invoiceDate = !empty($validated['invoice_date'])
            ? Carbon::parse((string) $validated['invoice_date'])->toDateString()
            : now()->toDateString();

        $idempotentReplay = false;
        $savedTallyRef = !empty($validated['tally_ref']) ? trim((string) $validated['tally_ref']) : null;
        $savedIrn = !empty($validated['irn']) ? trim((string) $validated['irn']) : null;
        $savedPdfUrl = !empty($validated['pdf_url']) ? trim((string) $validated['pdf_url']) : null;
        $billingConn = DB::connection('pgsql_billing');

        $billingConn->transaction(function () use ($order, $validated, $invoiceNo, $invoiceDate, &$idempotentReplay, &$savedTallyRef, &$savedIrn, &$savedPdfUrl): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey((int) $order->id)->lockForUpdate()->firstOrFail();
            $lockedOrder->loadMissing(['items', 'items.plan', 'items.plan.provider', 'customer', 'plan', 'plan.provider', 'provider', 'partner', 'orderPoDetails']);

            $invoiceCols = $this->tableColumns('pgsql_billing', 'invoice_mst');
            $orderCols = $this->tableColumns('pgsql_billing', 'orders');
            $amounts = is_array($validated['amounts'] ?? null) ? $validated['amounts'] : [];

            $existingQuery = Invoice::query()
                ->where('order_id', (int) $lockedOrder->id);
            if (in_array('action_type', $invoiceCols, true)) {
                $existingQuery->whereRaw("LOWER(TRIM(COALESCE(action_type, ''))) != 'credit_note'")
                    ->orderByRaw("CASE WHEN LOWER(TRIM(COALESCE(action_type, ''))) = 'add_order' THEN 0 ELSE 1 END");
            }
            $existing = $existingQuery
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $existingInvoiceNo = trim((string) ($existing->invoice_no ?? $lockedOrder->tally_invoice_no ?? ''));
            if ($existingInvoiceNo !== '' && strcasecmp($existingInvoiceNo, $invoiceNo) !== 0) {
                throw new \DomainException("Conflict: Order {$lockedOrder->id} already has invoice {$existingInvoiceNo}.");
            }
            if ($existingInvoiceNo !== '' && strcasecmp($existingInvoiceNo, $invoiceNo) === 0) {
                $idempotentReplay = true;
            }

            // Compute fallback reconciled amounts from order if Tally only sends minimal payload
            $supplier = $this->resolveSupplierEntity($lockedOrder);
            $buyer = $this->resolveBuyerParty($lockedOrder);
            $reconciledItems = $this->buildReconciledItems($lockedOrder, $buyer, $supplier);
            $reconciledAmounts = $this->buildHeaderAmounts($lockedOrder, $reconciledItems);

            $taxableVal = round((float) ($amounts['subtotal'] ?? $validated['subtotal'] ?? $reconciledAmounts['taxable_amount']), 2);
            $discountVal = round((float) ($amounts['discount_amount'] ?? $reconciledAmounts['discount_amount']), 2);
            $cgstVal = round((float) ($amounts['cgst_amount'] ?? $reconciledAmounts['cgst_amount']), 2);
            $sgstVal = round((float) ($amounts['sgst_amount'] ?? $reconciledAmounts['sgst_amount']), 2);
            $igstVal = round((float) ($amounts['igst_amount'] ?? $reconciledAmounts['igst_amount']), 2);
            $gstVal = round((float) ($amounts['gst_amount'] ?? $validated['gst_amount'] ?? $reconciledAmounts['gst_amount']), 2);
            $totalVal = round((float) ($amounts['total_amount'] ?? $validated['total_amount'] ?? $reconciledAmounts['total_amount']), 2);

            $payload = [];
            if (in_array('invoice_no', $invoiceCols, true)) {
                $payload['invoice_no'] = $invoiceNo;
            }
            if (in_array('bill_no_full', $invoiceCols, true) && (!$existing || empty($existing->bill_no_full))) {
                $payload['bill_no_full'] = $invoiceNo;
            }
            if (in_array('invoice_date', $invoiceCols, true)) {
                $payload['invoice_date'] = $invoiceDate;
            }
            if (in_array('bill_date', $invoiceCols, true) && (!$existing || empty($existing->bill_date))) {
                $payload['bill_date'] = $invoiceDate;
            }
            if (!empty($validated['irn']) && in_array('irn', $invoiceCols, true)) {
                $payload['irn'] = trim((string) $validated['irn']);
            }
            if (!empty($validated['pdf_url']) && in_array('e_invoice_pdf_url', $invoiceCols, true)) {
                $payload['e_invoice_pdf_url'] = trim((string) $validated['pdf_url']);
            }
            if (!empty($validated['tally_ref']) && in_array('tally_ref', $invoiceCols, true)) {
                $payload['tally_ref'] = trim((string) $validated['tally_ref']);
            }

            foreach (['subtotal', 'taxable_total'] as $col) {
                if (in_array($col, $invoiceCols, true)) {
                    $payload[$col] = $taxableVal;
                }
            }
            if (in_array('discount_amount', $invoiceCols, true)) {
                $payload['discount_amount'] = $discountVal;
            }
            if (in_array('tax_amount', $invoiceCols, true)) {
                $payload['tax_amount'] = $gstVal;
            }
            if (in_array('cgst_total', $invoiceCols, true)) {
                $payload['cgst_total'] = $cgstVal;
            }
            if (in_array('sgst_total', $invoiceCols, true)) {
                $payload['sgst_total'] = $sgstVal;
            }
            if (in_array('igst_total', $invoiceCols, true)) {
                $payload['igst_total'] = $igstVal;
            }
            if (in_array('tax_type', $invoiceCols, true)) {
                $payload['tax_type'] = $igstVal > 0 ? 'IGST' : ($gstVal > 0 ? 'CGST+SGST' : 'EXEMPT');
            }
            foreach (['total_amount', 'net_amt', 'amount'] as $col) {
                if (in_array($col, $invoiceCols, true)) {
                    $payload[$col] = $totalVal;
                }
            }
            if (in_array('updated_at', $invoiceCols, true)) {
                $payload['updated_at'] = now();
            }

            if ($savedTallyRef === null) {
                $savedTallyRef = trim((string) ($existing->tally_ref ?? $lockedOrder->tally_ref ?? '')) ?: null;
            }
            if ($savedIrn === null) {
                $savedIrn = trim((string) ($existing->irn ?? '')) ?: null;
            }
            if ($savedPdfUrl === null) {
                $savedPdfUrl = trim((string) ($existing->e_invoice_pdf_url ?? $lockedOrder->tally_invoice_pdf_url ?? '')) ?: null;
            }

            if ($existing) {
                Invoice::query()->whereKey((int) $existing->id)->update($payload);
            } else {
                $custId = (int) ($lockedOrder->user_id ?? $lockedOrder->partner_id ?? 0);
                if (in_array('order_id', $invoiceCols, true)) {
                    $payload['order_id'] = (int) $lockedOrder->id;
                }
                if (in_array('partner_id', $invoiceCols, true) && !empty($lockedOrder->partner_id)) {
                    $payload['partner_id'] = (int) $lockedOrder->partner_id;
                }
                if (in_array('customer_id', $invoiceCols, true) && $custId > 0) {
                    $payload['customer_id'] = $custId;
                }
                if (in_array('cust_id', $invoiceCols, true)) {
                    $payload['cust_id'] = $custId;
                }
                if (in_array('status', $invoiceCols, true)) {
                    $payload['status'] = 'paid';
                }
                if (in_array('action_type', $invoiceCols, true)) {
                    $payload['action_type'] = 'add_order';
                }
                if (in_array('created_at', $invoiceCols, true)) {
                    $payload['created_at'] = now();
                }
                Invoice::query()->insert($payload);
            }

            $orderUpdates = [];
            if (in_array('tally_sync_status', $orderCols, true)) {
                $orderUpdates['tally_sync_status'] = 'synced';
            }
            if (in_array('tally_synced_at', $orderCols, true)) {
                $orderUpdates['tally_synced_at'] = now();
            }
            if (in_array('tally_invoiced_at', $orderCols, true)) {
                $orderUpdates['tally_invoiced_at'] = now();
            }
            if (in_array('tally_invoice_no', $orderCols, true)) {
                $orderUpdates['tally_invoice_no'] = $invoiceNo;
            }
            if (in_array('tally_invoice_date', $orderCols, true)) {
                $orderUpdates['tally_invoice_date'] = $invoiceDate;
            }
            if (!empty($validated['pdf_url']) && in_array('tally_invoice_pdf_url', $orderCols, true)) {
                $orderUpdates['tally_invoice_pdf_url'] = trim((string) $validated['pdf_url']);
            }
            if (!empty($validated['tally_ref']) && in_array('tally_ref', $orderCols, true)) {
                $orderUpdates['tally_ref'] = trim((string) $validated['tally_ref']);
            }
            if ($orderUpdates !== []) {
                if (in_array('updated_at', $orderCols, true)) {
                    $orderUpdates['updated_at'] = now();
                }
                Order::query()->whereKey((int) $lockedOrder->id)->update($orderUpdates);
            }
        });

        return [
            'order' => $order->fresh(),
            'invoice_no' => $invoiceNo,
            'tally_ref' => $savedTallyRef,
            'irn' => $savedIrn,
            'pdf_url' => $savedPdfUrl,
            'idempotent_replay' => $idempotentReplay,
        ];
    }

    /**
     * Build item lines with 2-decimal GST & discount reconciliation (TIZ-DEV-01).
     *
     * @param  array<string, mixed>  $buyer
     * @param  array<string, mixed>  $supplier
     * @return list<array<string, mixed>>
     */
    private function buildReconciledItems(Order $order, array $buyer, array $supplier): array
    {
        $rawItems = $this->extractRawItems($order);
        if ($rawItems === []) {
            return [];
        }

        // Check if item-level discounts exist; otherwise allocate order discount / pro-rata proportionally.
        $sumItemDiscount = round(array_sum(array_map(
            static fn (array $item): float => (float) $item['discount'],
            $rawItems
        )), 2);

        $orderDiscountPool = $this->resolveOrderDiscountPool($order);
        if ($sumItemDiscount <= 0.0 && $orderDiscountPool > 0.0) {
            $rawItems = $this->allocateDiscountProportionally($rawItems, $orderDiscountPool);
        }

        $orderHasGst = $this->orderHasGst($order);
        $orderGstRate = round((float) ($order->gst_rate ?? 0), 2);
        $fallbackGstRate = $orderGstRate > 0.0 ? $orderGstRate : GstSplit::RATE;

        $buyerStateRef = $buyer['gstin'] !== '' ? $buyer['gstin'] : ($buyer['state_code'] ?? null);
        $supplierStateRef = $supplier['gstin'] !== '' ? $supplier['gstin'] : ($supplier['state_code'] ?: GstSplit::COMPANY_STATE);

        $out = [];
        foreach ($rawItems as $item) {
            $qty = max(1, (int) $item['qty']);
            $rate = round(max(0.0, (float) $item['rate']), 2);
            $grossAmount = round($qty * $rate, 2);
            $discount = round(min($grossAmount, max(0.0, (float) $item['discount'])), 2);
            $taxableAmount = round(max(0.0, $grossAmount - $discount), 2);

            $gstRate = round((float) $item['gst_rate'], 2);
            if ($gstRate <= 0.0 && $orderHasGst) {
                $gstRate = $fallbackGstRate;
            }

            if ($gstRate > 0.0 && $taxableAmount > 0.0) {
                $rawLineGst = round($taxableAmount * ($gstRate / 100.0), 2);
                $split = GstSplit::split($rawLineGst, $buyerStateRef ?: null, $supplierStateRef ?: null);
                $cgstAmount = round((float) $split['cgst'], 2);
                $sgstAmount = round((float) $split['sgst'], 2);
                $igstAmount = round((float) $split['igst'], 2);
                $gstAmount = round($cgstAmount + $sgstAmount + $igstAmount, 2);
            } else {
                $cgstAmount = 0.0;
                $sgstAmount = 0.0;
                $igstAmount = 0.0;
                $gstAmount = 0.0;
            }

            $lineTotal = round($taxableAmount + $gstAmount, 2);

            $out[] = [
                'order_item_id' => $item['order_item_id'],
                'product_id' => $item['product_id'],
                'variant_id' => $item['variant_id'],
                'subscription_id' => $item['subscription_id'],
                'sku' => $item['sku'],
                'name' => $item['name'],
                'description' => $item['description'],
                'hsn' => $item['hsn'],
                'uom' => $item['uom'],
                'domain' => $item['domain'],
                'from_date' => $item['from_date'],
                'to_date' => $item['to_date'],
                'qty' => $qty,
                'rate' => $rate,
                'gross_amount' => $grossAmount,
                'discount' => $discount,
                'taxable_amount' => $taxableAmount,
                'gst_rate' => $gstRate,
                'cgst_amount' => $cgstAmount,
                'sgst_amount' => $sgstAmount,
                'igst_amount' => $igstAmount,
                'gst_amount' => $gstAmount,
                'line_total' => $lineTotal,
            ];
        }

        return $out;
    }

    /**
     * Extract normalized base items from order_items (or synthesize one line from order header).
     *
     * @return list<array<string, mixed>>
     */
    private function extractRawItems(Order $order): array
    {
        $plan = $order->plan;
        $orderProvider = $order->provider ?? $plan?->provider;
        $planHsn = $this->resolveHsnFromPlan($plan, $orderProvider);
        $planSku = $this->resolvePlanSku($plan);

        $domains = OrderDomainHelper::parseSegments((string) ($order->domain_name ?? ''), $order->provider_id ? (int) $order->provider_id : null);
        $defaultDomain = $domains !== [] ? implode(', ', $domains) : (trim((string) ($order->domain_name ?? '')) ?: null);

        $orderItems = $order->items?->filter(static function (OrderItem $row): bool {
            $status = strtolower(trim((string) ($row->status ?? '')));

            return $status === '' || !in_array($status, OrderItem::inactiveStatuses(), true);
        })->values();

        if ($orderItems && $orderItems->isNotEmpty()) {
            $rows = [];
            foreach ($orderItems->sortBy('id')->values() as $index => $row) {
                /** @var OrderItem $row */
                $itemPlan = $row->plan ?? $plan;
                $itemProvider = $itemPlan?->provider ?? $orderProvider;
                $itemHsn = trim((string) ($row->hsn_sac ?? '')) ?: $this->resolveHsnFromPlan($itemPlan, $itemProvider);
                $itemSku = $this->resolvePlanSku($itemPlan);

                $qty = max(1, (int) ($row->quantity ?? 1));
                $rate = round((float) ($row->unit_price ?? 0), 2);
                if ($rate <= 0.0 && (float) ($row->total_amount ?? 0) > 0.0) {
                    $rate = round(((float) $row->total_amount) / $qty, 2);
                }

                $meta = is_array($row->meta) ? $row->meta : [];
                $itemDomain = trim((string) ($meta['domain'] ?? $meta['domain_name'] ?? ''));
                if ($itemDomain === '') {
                    $itemDomain = $domains[$index] ?? $defaultDomain;
                }

                $fromDate = $row->subscription_start_date ?? $order->subscription_start_date;
                $toDate = $row->subscription_end_date ?? $order->subscription_end_date;
                $fromDateStr = $fromDate ? Carbon::parse($fromDate)->toDateString() : null;
                $toDateStr = $toDate ? Carbon::parse($toDate)->toDateString() : null;

                $rawDesc = trim((string) ($row->description ?? ''));
                if ($rawDesc === '') {
                    $descParts = [];
                    if ($itemDomain !== '') {
                        $descParts[] = 'Domain: ' . $itemDomain;
                    }
                    if ($fromDateStr !== null && $toDateStr !== null) {
                        $descParts[] = 'Period: ' . $fromDateStr . ' to ' . $toDateStr;
                    }
                    $rawDesc = $descParts !== [] ? implode(' | ', $descParts) : '';
                }

                $rawDiscount = max(0.0, round((float) ($row->discount_amount ?? 0), 2));
                $proratedCredit = max(0.0, round((float) ($row->prorated_credit ?? 0), 2));
                $itemDiscount = $rawDiscount > 0.0 ? $rawDiscount : $proratedCredit;

                $rows[] = [
                    'order_item_id' => (int) $row->id,
                    'product_id' => $row->plan_id ? (int) $row->plan_id : ($order->plan_id ? (int) $order->plan_id : null),
                    'variant_id' => $row->variant_id ? (int) $row->variant_id : ($order->variant_id ? (int) $order->variant_id : null),
                    'subscription_id' => trim((string) ($row->subscription_id ?? '')) ?: null,
                    'sku' => $itemSku,
                    'name' => trim((string) ($row->item_name ?? '')) ?: (string) ($itemPlan->name ?? $itemPlan->title ?? 'Service'),
                    'description' => $rawDesc !== '' ? $rawDesc : null,
                    'hsn' => $itemHsn,
                    'uom' => 'No',
                    'domain' => $itemDomain ?: null,
                    'from_date' => $fromDateStr,
                    'to_date' => $toDateStr,
                    'qty' => $qty,
                    'rate' => $rate,
                    'gross_amount' => round($qty * $rate, 2),
                    'discount' => $itemDiscount,
                    'gst_rate' => max(0.0, round((float) ($row->tax_rate ?? 0), 2)),
                ];
            }

            return $rows;
        }

        $qty = max(1, (int) ($order->quantity ?? 1));
        $subtotal = round((float) ($order->subtotal ?? 0), 2);
        $rate = round((float) ($order->price ?? 0), 2);
        if ($rate <= 0.0 && $subtotal > 0.0) {
            $rate = round($subtotal / $qty, 2);
        }

        $fromDate = $order->subscription_start_date;
        $toDate = $order->subscription_end_date;
        $fromDateStr = $fromDate ? Carbon::parse($fromDate)->toDateString() : null;
        $toDateStr = $toDate ? Carbon::parse($toDate)->toDateString() : null;

        $fallbackDesc = trim((string) preg_replace('/<!--\s*PAYMENT_RETRY:.*$/is', '', (string) ($order->order_note ?? '')));
        if ($fallbackDesc === '') {
            $descParts = [];
            if (!empty($defaultDomain)) {
                $descParts[] = 'Domain: ' . $defaultDomain;
            }
            if ($fromDateStr !== null && $toDateStr !== null) {
                $descParts[] = 'Period: ' . $fromDateStr . ' to ' . $toDateStr;
            }
            $fallbackDesc = $descParts !== [] ? implode(' | ', $descParts) : '';
        }

        return [[
            'order_item_id' => null,
            'product_id' => $order->plan_id ? (int) $order->plan_id : null,
            'variant_id' => $order->variant_id ? (int) $order->variant_id : null,
            'subscription_id' => null,
            'sku' => $planSku,
            'name' => trim((string) ($plan->name ?? $plan->title ?? 'Service')),
            'description' => $fallbackDesc !== '' ? $fallbackDesc : null,
            'hsn' => $planHsn,
            'uom' => 'No',
            'domain' => $defaultDomain,
            'from_date' => $fromDateStr,
            'to_date' => $toDateStr,
            'qty' => $qty,
            'rate' => $rate,
            'gross_amount' => round($qty * $rate, 2),
            'discount' => 0.0,
            'gst_rate' => max(0.0, round((float) ($order->gst_rate ?? 0), 2)),
        ]];
    }

    /**
     * Resolve total pre-GST order deduction matching BillingController::invoiceAmountsFromOrder()
     * (never deducting orders.credit_used).
     */
    private function resolveOrderDiscountPool(Order $order): float
    {
        $discountAmount = max(0.0, round((float) ($order->discount_amount ?? 0), 2));
        $remaining = max(0.0, round((float) ($order->pro_rata_adjustment ?? 0), 2));

        if ($discountAmount <= 0.0 && $remaining <= 0.0) {
            $category = strtolower(trim((string) ($order->order_category ?? '')));
            $subtotal = round((float) ($order->subtotal ?? 0), 2);
            $taxAmount = round((float) ($order->tax_amount ?? 0), 2);
            if ($taxAmount <= 0.0) {
                $taxAmount = round((float) ($order->gst_amount ?? 0), 2);
            }
            $gstRate = round((float) ($order->gst_rate ?? 0), 2);

            if ($category === 'partial_upgrade' && $subtotal > 0.0 && $taxAmount > 0.0 && $gstRate > 0.0) {
                $impliedTaxable = round($taxAmount / ($gstRate / 100.0), 2);

                return round(max(0.0, $subtotal - $impliedTaxable), 2);
            }

            return 0.0;
        }

        if ($remaining <= 0.0 && $discountAmount > 0.0) {
            return $discountAmount;
        }

        $coupon = $discountAmount;
        if ($remaining > 0.0 && abs($coupon - $remaining) < 0.01) {
            $coupon = 0.0;
        } elseif ($remaining > 0.0 && $coupon >= $remaining) {
            $coupon = max(0.0, round($coupon - $remaining, 2));
        }

        return round($remaining + $coupon, 2);
    }

    /**
     * Allocate an order-level discount pool proportionally across line items by gross_amount.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function allocateDiscountProportionally(array $items, float $pool): array
    {
        $totalGross = round(array_sum(array_map(
            static fn (array $item): float => (float) $item['gross_amount'],
            $items
        )), 2);

        if ($totalGross <= 0.0 || $pool <= 0.0) {
            return $items;
        }

        $targetPool = min($totalGross, round($pool, 2));
        $allocated = 0.0;
        $lastIndex = count($items) - 1;

        foreach ($items as $idx => &$item) {
            $gross = (float) $item['gross_amount'];
            if ($idx === $lastIndex) {
                $share = round(max(0.0, min($gross, $targetPool - $allocated)), 2);
            } else {
                $share = round(min($gross, $targetPool * ($gross / $totalGross)), 2);
                $allocated = round($allocated + $share, 2);
            }
            $item['discount'] = $share;
        }
        unset($item);

        return $items;
    }

    /**
     * Compute header amounts strictly from reconciled items (TIZ-DEV-02 & TIZ-DEV-06).
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, float>
     */
    private function buildHeaderAmounts(Order $order, array $items): array
    {
        $grossAmount = 0.0;
        $discountAmount = 0.0;
        $taxableAmount = 0.0;
        $cgstAmount = 0.0;
        $sgstAmount = 0.0;
        $igstAmount = 0.0;
        $gstAmount = 0.0;

        foreach ($items as $item) {
            $grossAmount = round($grossAmount + (float) $item['gross_amount'], 2);
            $discountAmount = round($discountAmount + (float) $item['discount'], 2);
            $taxableAmount = round($taxableAmount + (float) $item['taxable_amount'], 2);
            $cgstAmount = round($cgstAmount + (float) $item['cgst_amount'], 2);
            $sgstAmount = round($sgstAmount + (float) $item['sgst_amount'], 2);
            $igstAmount = round($igstAmount + (float) $item['igst_amount'], 2);
            $gstAmount = round($gstAmount + (float) $item['gst_amount'], 2);
        }

        $computedTotal = round($taxableAmount + $gstAmount, 2);
        $storedGrossTotal = round((float) ($order->total_amount ?? 0) + (float) ($order->credit_used ?? 0), 2);
        $roundOff = 0.0;
        if ($storedGrossTotal > 0.0 && abs($storedGrossTotal - $computedTotal) <= 1.00) {
            $roundOff = round($storedGrossTotal - $computedTotal, 2);
        }

        $totalAmount = round($taxableAmount + $gstAmount + $roundOff, 2);

        return [
            'gross_amount' => $grossAmount,
            'subtotal' => $taxableAmount,
            'discount_amount' => $discountAmount,
            'taxable_amount' => $taxableAmount,
            'cgst_amount' => $cgstAmount,
            'sgst_amount' => $sgstAmount,
            'igst_amount' => $igstAmount,
            'gst_amount' => $gstAmount,
            'round_off' => $roundOff,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * Determine whether GST applies to this order.
     */
    private function orderHasGst(Order $order): bool
    {
        if ((bool) ($order->apply_gst ?? false)) {
            return true;
        }
        if ((float) ($order->gst_amount ?? 0) > 0.004 || (float) ($order->tax_amount ?? 0) > 0.004) {
            return true;
        }
        if ((float) ($order->gst_rate ?? 0) > 0.0) {
            return true;
        }

        foreach ($order->items ?? [] as $item) {
            if ((float) ($item->tax_rate ?? 0) > 0.0 || (float) ($item->tax_amount ?? 0) > 0.004) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve supplier entity legal name, GSTIN, and state.
     *
     * @return array{name: string, legal_name: string, trade_name: string, gstin: string, state: string, state_code: string}
     */
    private function resolveSupplierEntity(?Order $order = null): array
    {
        $settings = null;
        if (Schema::connection('pgsql_admin')->hasTable('admin_settings')) {
            $settings = AdminSetting::query()->orderByDesc('id')->first();
        }

        $gstin = strtoupper(trim((string) (
            config('services.tally.company_gstin')
            ?: ($settings->gstin ?? $settings->gst_no ?? $settings->company_gstin ?? '')
            ?: config('services.invoice.company_gstin', '27AAGCT7197L1ZI')
        )));

        $rawState = trim((string) ($settings->state ?? $settings->state_name ?? ''));
        $rawCode = trim((string) (config('services.tally.company_state_code') ?: ($settings->state_code ?? '')));
        $resolvedState = $this->normalizeIndianState($gstin, $rawState ?: $rawCode, '', '');

        $tradeName = trim((string) ($settings->title ?? config('app.name', 'Tizzy')));
        $legalName = trim((string) (
            config('services.tally.company_legal_name')
            ?: ($settings->legal_name ?? $settings->company_legal_name ?? $settings->company_name ?? '')
        ));

        if ($legalName === '' || strcasecmp($legalName, 'TIZZY GROUP') === 0) {
            $legalName = match ($gstin) {
                '27AAGCT7197L1ZI' => 'Tizzy Cloud Computing Private Limited',
                default => ($tradeName !== '' && strcasecmp($tradeName, 'TIZZY GROUP') !== 0
                    ? $tradeName
                    : 'Tizzy Cloud Computing Private Limited'),
            };
        }

        return [
            'name' => $legalName,
            'legal_name' => $legalName,
            'trade_name' => $tradeName !== '' ? $tradeName : $legalName,
            'gstin' => $gstin,
            'state' => $resolvedState['state'],
            'state_code' => $resolvedState['state_code'] ?: GstSplit::COMPANY_STATE,
        ];
    }

    /**
     * Resolve buyer details and canonical Indian state / place of supply (TIZ-DEV-05).
     *
     * @return array<string, mixed>
     */
    private function resolveBuyerParty(Order $order): array
    {
        $po = $order->orderPoDetails;
        $orderType = strtolower(trim((string) ($order->order_type ?? 'b2c')));

        $entity = null;
        if ($orderType === 'b2c' && !empty($order->user_id)) {
            $entity = B2cUser::query()->find((int) $order->user_id);
        }
        if (!$entity) {
            $entity = $order->customer;
        }
        if (!$entity && !empty($order->user_id)) {
            $entity = $order->user;
        }

        $gstin = strtoupper(trim((string) ($po->manual_gstin ?? $order->po_manual_gstin ?? $entity->gstin ?? '')));
        $rawState = trim((string) ($po->manual_state ?? $order->po_manual_state ?? $entity->state ?? ''));
        $city = trim((string) ($po->manual_city ?? $order->po_manual_city ?? $entity->city ?? ''));
        $pincode = trim((string) ($po->manual_pincode ?? $order->po_manual_pincode ?? $entity->pincode ?? $entity->postcode ?? $entity->zip_code ?? ''));
        $address = trim((string) ($po->manual_company_address ?? $order->po_manual_company_address ?? $entity->company_address ?? $entity->address ?? ''));
        $country = trim((string) ($po->manual_country ?? $order->po_manual_country ?? $entity->country ?? 'India')) ?: 'India';

        $normalized = $this->normalizeIndianState($gstin, $rawState, $city, $pincode, $address);
        $isValidGstin = (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin);
        $rawLegalName = (string) (
            $po->manual_company_name
            ?? $order->po_manual_company_name
            ?? $entity->legal_name
            ?? $entity->company_name
            ?? $entity->name
            ?? 'Customer'
        );
        $legalName = trim((string) preg_replace('/\s+/', ' ', $rawLegalName));
        if ($legalName === '') {
            $legalName = 'Customer';
        }
        $partyMatchBy = $isValidGstin ? 'gstin' : 'legal_name';
        $partyMatchKey = $isValidGstin ? $gstin : $legalName;
        $panNo = $isValidGstin
            ? substr($gstin, 2, 10)
            : (trim((string) ($entity->pan_no ?? '')) ?: null);

        $addressLines = $this->splitAddressLines($address, $city, 50);

        return [
            'id' => $entity ? (int) $entity->id : ($order->user_id ? (int) $order->user_id : null),
            'customer_no' => trim((string) ($entity->customer_no ?? '')) ?: null,
            'party_match_by' => $partyMatchBy,
            'party_match_key' => $partyMatchKey,
            'name' => $legalName,
            'legal_name' => $legalName,
            'gstin' => $gstin,
            'pan_no' => $panNo,
            'gst_registration_type' => $isValidGstin ? 'Regular' : 'Unregistered',
            'email' => trim((string) ($po->manual_email ?? $order->po_manual_email ?? $entity->email ?? '')) ?: null,
            'mobile' => trim((string) ($po->manual_mobile ?? $order->po_manual_mobile ?? $entity->mobile ?? '')) ?: null,
            'address_line_1' => $addressLines['address_line_1'],
            'address_line_2' => $addressLines['address_line_2'],
            'address_line_3' => $addressLines['address_line_3'],
            'city' => $city !== '' ? $city : null,
            'state' => $normalized['state'],
            'state_code' => $normalized['state_code'],
            'place_of_supply' => $normalized['state'],
            'place_of_supply_code' => $normalized['state_code'],
            'pincode' => $pincode !== '' ? $pincode : null,
            'country' => $country,
        ];
    }

    /**
     * Split a customer/billing address into 3 clean lines for Tally integration.
     *
     * @return array{address_line_1: string, address_line_2: string, address_line_3: string}
     */
    private function splitAddressLines(?string $address, ?string $city = null, int $maxLength = 50): array
    {
        $maxLength = max(1, $maxLength);
        $rawAddress = trim((string) ($address ?? ''));
        $rawCity = trim((string) ($city ?? ''));

        $lines = [];
        if ($rawAddress !== '') {
            $split = preg_split('/\r\n|\r|\n/', $rawAddress) ?: [$rawAddress];
            foreach ($split as $segment) {
                $segment = trim((string) preg_replace('/[ \t]+/', ' ', $segment));
                if ($segment === '') {
                    continue;
                }

                if (strlen($segment) > $maxLength) {
                    $wrapped = wordwrap($segment, $maxLength, "\n", false);
                    foreach (explode("\n", $wrapped) as $wrappedLine) {
                        $wrappedLine = trim($wrappedLine);
                        if ($wrappedLine !== '') {
                            $lines[] = $wrappedLine;
                        }
                    }
                } else {
                    $lines[] = $segment;
                }
            }
        }

        if (count($lines) > 3) {
            $lines = [
                $lines[0],
                $lines[1],
                implode(', ', array_slice($lines, 2)),
            ];
        }

        $line1 = (string) ($lines[0] ?? '');
        $line2 = (string) ($lines[1] ?? '');
        $line3 = (string) ($lines[2] ?? '');

        if ($rawCity !== '' && ($rawAddress === '' || stripos($rawAddress, $rawCity) === false)) {
            if ($line2 === '') {
                $line2 = $rawCity;
            } elseif ($line3 === '') {
                $line3 = $rawCity;
            }
        }

        return [
            'address_line_1' => $line1,
            'address_line_2' => $line2,
            'address_line_3' => $line3,
        ];
    }

    /**
     * Separate partner/reseller metadata for partner-source orders (never used as Bill-To).
     *
     * @return array<string, mixed>|null
     */
    private function resolvePartnerSummary(Order $order): ?array
    {
        if (empty($order->partner_id)) {
            return null;
        }

        $partner = $order->partner;
        if (!$partner) {
            return [
                'id' => (int) $order->partner_id,
                'name' => null,
                'legal_name' => null,
                'gstin' => null,
            ];
        }

        $name = trim((string) ($partner->legal_name ?? $partner->company_name ?? $partner->name ?? ''));
        $gstin = strtoupper(trim((string) ($partner->gstin ?? '')));

        return [
            'id' => (int) $partner->id,
            'name' => $name !== '' ? $name : null,
            'legal_name' => $name !== '' ? $name : null,
            'gstin' => $gstin !== '' ? $gstin : null,
        ];
    }

    private function resolveTallySyncStatus(Order $order): string
    {
        $stored = strtolower(trim((string) ($order->tally_sync_status ?? '')));
        if ($stored !== '') {
            return $stored;
        }
        if (!empty($order->tally_invoiced_at) || !empty($order->tally_invoice_no)) {
            return 'synced';
        }
        if (!empty($order->tally_acked_at)) {
            return 'acknowledged';
        }

        return 'pending';
    }

    /**
     * Normalize state name and 2-digit Indian state code (01-38).
     * Priority: valid GSTIN prefix -> exact/alias state text -> city/locality tokens -> pincode prefix.
     *
     * @return array{state: string, state_code: string}
     */
    private function normalizeIndianState(
        string $gstin,
        string $rawState,
        string $city,
        string $pincode,
        string $address = ''
    ): array {
        $gstin = strtoupper(trim($gstin));
        if (strlen($gstin) >= 2 && ctype_digit(substr($gstin, 0, 2))) {
            $code = substr($gstin, 0, 2);
            if (isset(self::INDIAN_STATES[$code])) {
                return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
            }
        }

        // Handle bare 2-digit numeric code passed in state field.
        $trimmedState = trim($rawState);
        if (preg_match('/^(0?[1-9]|[12][0-9]|3[0-8]|97|99)$/', $trimmedState)) {
            $code = str_pad($trimmedState, 2, '0', STR_PAD_LEFT);
            if (isset(self::INDIAN_STATES[$code])) {
                return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
            }
        }

        $stateKey = strtolower(trim((string) preg_replace('/\s+/', ' ', $trimmedState)));
        if ($stateKey !== '' && isset(self::STATE_ALIASES[$stateKey])) {
            $code = self::STATE_ALIASES[$stateKey];

            return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
        }

        // Check combined raw state (which may hold a street/locality like "Akurli Road"), city, and address.
        $haystack = strtolower(trim($rawState . ' ' . $city . ' ' . $address));
        if ($haystack !== '') {
            foreach (self::CITY_LOCALITY_STATE_CODES as $token => $code) {
                if (preg_match('/\b' . preg_quote($token, '/') . '\b/', $haystack)) {
                    return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
                }
            }

            foreach (self::STATE_ALIASES as $alias => $code) {
                if (strlen($alias) >= 4 && preg_match('/\b' . preg_quote($alias, '/') . '\b/', $haystack)) {
                    return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
                }
            }
        }

        // Pincode prefix fallback (6-digit Indian PIN).
        $digits = preg_replace('/\D/', '', $pincode) ?? '';
        if (strlen($digits) === 6) {
            $code = $this->stateCodeFromPincode($digits);
            if ($code !== '' && isset(self::INDIAN_STATES[$code])) {
                return ['state' => self::INDIAN_STATES[$code], 'state_code' => $code];
            }
        }

        return [
            'state' => '',
            'state_code' => '',
        ];
    }

    /**
     * Resolve Indian GST state code from a 6-digit Indian PIN code.
     */
    private function stateCodeFromPincode(string $pin): string
    {
        $p2 = (int) substr($pin, 0, 2);
        $p3 = (int) substr($pin, 0, 3);

        return match (true) {
            $p2 === 11 => '07', // Delhi
            $p2 >= 12 && $p2 <= 13 => '06', // Haryana
            $p3 === 160 => '04', // Chandigarh
            $p2 >= 14 && $p2 <= 16 => '03', // Punjab
            $p2 === 17 => '02', // Himachal Pradesh
            $p3 === 194 => '38', // Ladakh (Leh/Kargil)
            $p2 >= 18 && $p2 <= 19 => '01', // Jammu and Kashmir
            ($p3 >= 244 && $p3 <= 249) || $p3 === 262 || $p3 === 263 => '05', // Uttarakhand
            $p2 >= 20 && $p2 <= 28 => '09', // Uttar Pradesh
            $p2 >= 30 && $p2 <= 34 => '08', // Rajasthan
            $p3 === 396 => '26', // DNH & DD
            $p2 >= 36 && $p2 <= 39 => '24', // Gujarat
            $p3 === 403 => '30', // Goa
            $p2 >= 40 && $p2 <= 44 => '27', // Maharashtra
            $p2 >= 45 && $p2 <= 48 => '23', // Madhya Pradesh
            $p2 === 49 => '22', // Chhattisgarh
            $p2 === 50 => '36', // Telangana
            $p2 >= 51 && $p2 <= 53 => '37', // Andhra Pradesh
            $p2 >= 56 && $p2 <= 59 => '29', // Karnataka
            $p3 === 605 => '34', // Puducherry
            $p2 >= 60 && $p2 <= 64 => '33', // Tamil Nadu
            $p3 === 682 => '31', // Lakshadweep
            $p2 >= 67 && $p2 <= 69 => '32', // Kerala
            $p3 === 744 => '35', // Andaman and Nicobar Islands
            $p3 === 737 => '11', // Sikkim
            $p2 >= 70 && $p2 <= 74 => '19', // West Bengal
            $p2 >= 75 && $p2 <= 77 => '21', // Odisha
            $p2 === 78 => '18', // Assam
            ($p3 >= 814 && $p3 <= 835) => '20', // Jharkhand
            $p2 >= 80 && $p2 <= 85 => '10', // Bihar
            default => '',
        };
    }

    private function resolveHsnFromPlan(?object $plan, ?object $provider = null): string
    {
        foreach ([$plan, $provider] as $source) {
            if (!$source) {
                continue;
            }
            foreach (['hsn_sac', 'sac_code', 'hsn', 'sac', 'hsn_code'] as $field) {
                $val = trim((string) ($source->{$field} ?? ''));
                if ($val !== '') {
                    return $val;
                }
            }
        }

        return '997331';
    }

    private function resolvePlanSku(?object $plan): ?string
    {
        if (!$plan) {
            return null;
        }

        foreach (['microsoft_sku_id', 'sku', 'slug'] as $field) {
            $val = trim((string) ($plan->{$field} ?? ''));
            if ($val !== '') {
                return $val;
            }
        }

        return isset($plan->id) ? 'PLAN-' . (int) $plan->id : null;
    }

    /**
     * @return list<string>
     */
    private function tableColumns(string $connection, string $table): array
    {
        if (!Schema::connection($connection)->hasTable($table)) {
            return [];
        }

        return Schema::connection($connection)->getColumnListing($table);
    }
}
