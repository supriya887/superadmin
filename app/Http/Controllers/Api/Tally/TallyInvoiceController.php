<?php

namespace App\Http\Controllers\Api\Tally;

use App\Http\Controllers\Controller;
use App\Services\Tally\TallyOrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TallyInvoiceController extends Controller
{
    public function store(Request $request, TallyOrderService $service)
    {
        try {
            $validated = $request->validate([
                'order_id' => 'nullable|integer',
                'order_no' => 'nullable|string|max:191',
                'invoice_no' => 'required|string|max:191',
                'invoice_date' => 'nullable|date',
                'tally_ref' => 'nullable|string|max:191',
                'irn' => 'nullable|string|max:191',
                'pdf_url' => 'nullable|string|max:2000',
                'pdf_base64' => 'nullable|string',
                'subtotal' => 'nullable|numeric',
                'gst_amount' => 'nullable|numeric',
                'total_amount' => 'nullable|numeric',
                'amounts' => 'nullable|array',
                'amounts.subtotal' => 'nullable|numeric',
                'amounts.discount_amount' => 'nullable|numeric',
                'amounts.cgst_amount' => 'nullable|numeric',
                'amounts.sgst_amount' => 'nullable|numeric',
                'amounts.igst_amount' => 'nullable|numeric',
                'amounts.gst_amount' => 'nullable|numeric',
                'amounts.total_amount' => 'nullable|numeric',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        if (empty($validated['order_id']) && empty($validated['order_no'])) {
            return response()->json([
                'success' => false,
                'message' => 'order_id or order_no is required.',
            ], 422);
        }

        try {
            $result = $service->saveInvoice($validated);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not save invoice: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => !empty($result['idempotent_replay']) ? 'Invoice already saved (updated).' : 'Invoice saved.',
            'data' => [
                'order_id' => (int) $result['order']->id,
                'order_no' => (string) ($result['order']->order_no ?? ''),
                'invoice_no' => $result['invoice_no'],
                'tally_ref' => $result['tally_ref'] ?? null,
                'irn' => $result['irn'] ?? null,
                'pdf_url' => $result['pdf_url'] ?? null,
                'idempotent_replay' => (bool) ($result['idempotent_replay'] ?? false),
            ],
        ]);
    }
}
