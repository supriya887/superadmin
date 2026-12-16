<?php

namespace App\Services\Tally;

use App\Models\InvoiceMst;
use App\Models\Order;
use App\Models\TallyInvoice;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

class TallyOrderService
{
    public function pendingOrders(int $limit = 50): Collection
    {
        $limit = max(1, min($limit, 200));
        $query = Order::query()->with(['items', 'customer', 'plan', 'partner']);

        if ($this->ordersHas('tally_sync_status')) {
            $query->where(function ($q) {
                $q->whereNull('tally_sync_status')
                    ->orWhereIn('tally_sync_status', ['pending', 'failed']);
            });
        }

        // Prefer paid / success orders; still include others if no status filter match
        $query->where(function ($q) {
            $q->whereIn('status', ['paid', 'success', 'completed', 'active'])
                ->orWhereNull('status');
        });

        return $query->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Order $order) => $this->orderPayload($order))
            ->values();
    }

    public function orderPayload(Order $order): array
    {
        $customer = $order->customer;
        $items = $order->items;

        $lineItems = [];
        if ($items && $items->count() > 0) {
            foreach ($items as $item) {
                $qty = (float) ($item->quantity ?? 1);
                $rate = (float) ($item->unit_price ?? 0);
                $discount = (float) ($item->discount_amount ?? 0);
                $gstRate = (float) ($item->tax_rate ?? $order->gst_rate ?? 0);
                $taxable = (float) ($item->total_amount ?? (($rate * $qty) - $discount));
                if ($taxable <= 0) {
                    $taxable = max(0, ($rate * $qty) - $discount);
                }
                $gstAmount = (float) ($item->tax_amount ?? 0);
                if ($gstAmount <= 0 && $gstRate > 0) {
                    $gstAmount = round($taxable * ($gstRate / 100), 2);
                }

                $lineItems[] = [
                    'name' => (string) ($item->item_name ?: optional($order->plan)->name ?: 'Item'),
                    'hsn' => (string) ($item->hsn_sac ?? ''),
                    'qty' => $qty,
                    'rate' => round($rate, 2),
                    'discount' => round($discount, 2),
                    'gst_rate' => $gstRate,
                    'taxable_amount' => round($taxable, 2),
                    'gst_amount' => round($gstAmount, 2),
                    'line_total' => round($taxable + $gstAmount, 2),
                ];
            }
        } else {
            $qty = (float) ($order->quantity ?? 1);
            $rate = (float) ($order->price ?? $order->subtotal ?? 0);
            $discount = (float) ($order->discount_amount ?? 0);
            $gstRate = (float) ($order->gst_rate ?? 0);
            $taxable = (float) ($order->subtotal ?? max(0, ($rate * $qty) - $discount));
            $gstAmount = (float) ($order->gst_amount ?? $order->tax_amount ?? 0);
            $lineItems[] = [
                'name' => (string) (optional($order->plan)->name ?: 'Order'),
                'hsn' => '',
                'qty' => $qty > 0 ? $qty : 1,
                'rate' => round($rate, 2),
                'discount' => round($discount, 2),
                'gst_rate' => $gstRate,
                'taxable_amount' => round($taxable, 2),
                'gst_amount' => round($gstAmount, 2),
                'line_total' => round((float) ($order->total_amount ?? ($taxable + $gstAmount)), 2),
            ];
        }

        $source = 'superadmin';
        if (!empty($order->partner_id)) {
            $source = 'partner';
        }
        if (stripos((string) ($order->order_category ?? ''), 'crm') !== false
            || stripos((string) ($order->order_type ?? ''), 'crm') !== false) {
            $source = 'crm';
        }

        $address = trim((string) (
            $customer->company_address
            ?? $customer->address
            ?? ''
        ));

        return [
            'order_id' => (int) $order->id,
            'order_no' => (string) ($order->order_no ?? ''),
            'source' => $source,
            'order_date' => optional($order->created_at)->toDateString(),
            'customer' => [
                'id' => $customer ? (int) $customer->id : null,
                'name' => (string) ($customer->company_name ?? $customer->name ?? $customer->legal_name ?? ''),
                'gstin' => (string) ($customer->gstin ?? ''),
                'email' => (string) ($customer->email ?? ''),
                'phone' => (string) ($customer->mobile ?? ''),
                'billing_address' => $address,
                'state' => (string) ($customer->state ?? ''),
                'city' => (string) ($customer->city ?? ''),
                'pincode' => (string) ($customer->pincode ?? $customer->zip_code ?? $customer->postcode ?? ''),
            ],
            'items' => $lineItems,
            'amounts' => [
                'subtotal' => round((float) ($order->subtotal ?? 0), 2),
                'discount_amount' => round((float) ($order->discount_amount ?? 0), 2),
                'gst_amount' => round((float) ($order->gst_amount ?? $order->tax_amount ?? 0), 2),
                'total_amount' => round((float) ($order->total_amount ?? 0), 2),
            ],
            'payment_status' => strtolower((string) ($order->status ?? 'pending')),
            'tally_sync_status' => $this->ordersHas('tally_sync_status')
                ? (string) ($order->tally_sync_status ?? 'pending')
                : 'pending',
            'partner_id' => $order->partner_id ? (int) $order->partner_id : null,
        ];
    }

    public function acknowledge(Order $order, ?string $tallyRef = null, string $status = 'received'): Order
    {
        $updates = [];
        if ($this->ordersHas('tally_sync_status')) {
            $updates['tally_sync_status'] = $status === 'received' ? 'synced' : $status;
        }
        if ($this->ordersHas('tally_ref') && $tallyRef !== null && $tallyRef !== '') {
            $updates['tally_ref'] = $tallyRef;
        }
        if ($this->ordersHas('tally_synced_at')) {
            $updates['tally_synced_at'] = now();
        }
        if ($updates !== []) {
            $order->fill($updates);
            $order->save();
        }

        return $order->fresh(['items', 'customer', 'plan', 'partner']) ?? $order;
    }

    /**
     * Save invoice returned from Tally against the order.
     *
     * @param  array<string, mixed>  $data
     * @return array{order: Order, invoice_no: string}
     */
    public function saveInvoice(array $data): array
    {
        $order = null;
        if (!empty($data['order_id'])) {
            $order = Order::query()->find((int) $data['order_id']);
        }
        if (!$order && !empty($data['order_no'])) {
            $order = Order::query()->where('order_no', (string) $data['order_no'])->first();
        }
        if (!$order) {
            throw new \InvalidArgumentException('Order not found for given order_id / order_no.');
        }

        $invoiceNo = trim((string) ($data['invoice_no'] ?? ''));
        if ($invoiceNo === '') {
            throw new \InvalidArgumentException('invoice_no is required.');
        }

        $updates = [];
        if ($this->ordersHas('tally_invoice_no')) {
            $updates['tally_invoice_no'] = $invoiceNo;
        }
        if ($this->ordersHas('tally_invoice_date') && !empty($data['invoice_date'])) {
            $updates['tally_invoice_date'] = $data['invoice_date'];
        }
        if ($this->ordersHas('tally_sync_status')) {
            $updates['tally_sync_status'] = 'invoiced';
        }
        if ($this->ordersHas('tally_ref') && !empty($data['tally_ref'])) {
            $updates['tally_ref'] = (string) $data['tally_ref'];
        }
        if ($this->ordersHas('tally_invoice_pdf_url') && !empty($data['pdf_url'])) {
            $updates['tally_invoice_pdf_url'] = (string) $data['pdf_url'];
        }
        if ($this->ordersHas('tally_synced_at')) {
            $updates['tally_synced_at'] = now();
        }
        if ($updates !== []) {
            $order->fill($updates);
            $order->save();
        }

        // Dedicated tally_invoices row
        try {
            if (Schema::connection('pgsql_billing')->hasTable('tally_invoices')) {
                $amounts = is_array($data['amounts'] ?? null) ? $data['amounts'] : [];
                TallyInvoice::query()->updateOrCreate(
                    [
                        'order_id' => (int) $order->id,
                        'invoice_no' => $invoiceNo,
                    ],
                    [
                        'order_no' => (string) ($order->order_no ?? ($data['order_no'] ?? '')),
                        'invoice_date' => $data['invoice_date'] ?? null,
                        'tally_ref' => $data['tally_ref'] ?? null,
                        'irn' => $data['irn'] ?? null,
                        'subtotal' => $amounts['subtotal'] ?? null,
                        'gst_amount' => $amounts['gst_amount'] ?? null,
                        'total_amount' => $amounts['total_amount'] ?? null,
                        'pdf_url' => $data['pdf_url'] ?? null,
                        'status' => 'saved',
                        'raw_payload' => $data,
                    ]
                );
            }
        } catch (\Throwable $e) {
            // non-fatal if table missing
        }

        // Mirror Tally invoice number onto linked invoice_mst when present
        try {
            $invoice = InvoiceMst::query()->where('order_id', $order->id)->first();
            if ($invoice && Schema::connection('pgsql_billing')->hasColumn('invoice_mst', 'bill_no_full')) {
                $invoice->bill_no_full = $invoiceNo;
                if (!empty($data['invoice_date']) && Schema::connection('pgsql_billing')->hasColumn('invoice_mst', 'bill_date')) {
                    $invoice->bill_date = $data['invoice_date'];
                }
                $invoice->save();
            }
        } catch (\Throwable $e) {
            // non-fatal
        }

        return [
            'order' => $order->fresh() ?? $order,
            'invoice_no' => $invoiceNo,
        ];
    }

    protected function ordersHas(string $column): bool
    {
        static $cache = [];
        if (!array_key_exists($column, $cache)) {
            try {
                $cache[$column] = Schema::connection('pgsql_billing')->hasColumn('orders', $column);
            } catch (\Throwable $e) {
                $cache[$column] = false;
            }
        }

        return $cache[$column];
    }
}
