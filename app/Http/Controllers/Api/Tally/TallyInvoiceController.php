<?php

namespace App\Http\Controllers\Api\Tally;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Tally\TallyOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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

    public function uploadPdf(Request $request)
    {
        $isMultipart = $request->hasFile('pdf');
        $binaryPdf = null;

        try {
            if ($isMultipart) {
                $validated = $request->validate([
                    'pdf' => 'required|file|mimes:pdf|max:10240',
                    'order_id' => 'required|integer|exists:pgsql_billing.orders,id',
                    'invoice_no' => 'required|string|max:191',
                ]);
            } else {
                $validated = $request->validate([
                    'order_id' => 'required|integer|exists:pgsql_billing.orders,id',
                    'invoice_no' => 'required|string|max:191',
                    'filename' => 'nullable|string|max:255',
                    'pdf_base64' => 'required|string',
                ]);
            }
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        if (!$isMultipart) {
            $rawBase64 = trim((string) $validated['pdf_base64']);
            if (preg_match('/^data:application\/pdf;base64,/i', $rawBase64)) {
                $rawBase64 = (string) preg_replace('/^data:application\/pdf;base64,/i', '', $rawBase64);
            }
            $rawBase64 = preg_replace('/\s+/', '', $rawBase64) ?? $rawBase64;
            $binaryPdf = base64_decode($rawBase64, true);

            if ($binaryPdf === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Base64 content in pdf_base64.',
                ], 422);
            }

            $byteSize = strlen($binaryPdf);
            if ($byteSize <= 0 || $byteSize > (10 * 1024 * 1024)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Decoded PDF size must be greater than 0 bytes and at most 10 MB.',
                ], 422);
            }

            if (!str_starts_with($binaryPdf, '%PDF-')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Decoded content is not a valid PDF file (missing %PDF- header).',
                ], 422);
            }
        }

        $order = Order::query()->find((int) $validated['order_id']);
        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        $invoiceNo = trim((string) $validated['invoice_no']);
        $year = now()->format('Y');
        $rawOrderNo = trim((string) ($order->order_no ?: 'order-' . $order->id));
        $orderNoSafe = trim((string) preg_replace('/-+/', '-', (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $rawOrderNo)), '-') ?: ('order-' . $order->id);
        $invoiceNoSafe = trim((string) preg_replace('/-+/', '-', (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $invoiceNo)), '-') ?: 'invoice';

        $directory = 'tally-invoices/' . $year;
        $filename = $orderNoSafe . '-' . $invoiceNoSafe . '.pdf';
        $s3Path = $directory . '/' . $filename;

        try {
            $s3Config = config('filesystems.disks.s3', []);
            $s3Config['throw'] = true;
            $s3Disk = Storage::build($s3Config);

            if ($isMultipart) {
                $file = $request->file('pdf');
                $stored = $s3Disk->putFileAs(
                    $directory,
                    $file,
                    $filename,
                    ['visibility' => 'private', 'ContentType' => 'application/pdf']
                );
            } else {
                $stored = $s3Disk->put(
                    $s3Path,
                    (string) $binaryPdf,
                    ['visibility' => 'private', 'ContentType' => 'application/pdf']
                );
            }

            if (!$stored) {
                throw new \RuntimeException('S3 upload returned false for path: ' . $s3Path);
            }

            $pdfUrl = URL::signedRoute('api.tally.invoices.pdf', ['orderId' => (int) $order->id]);
        } catch (\Throwable $e) {
            Log::error('Tally invoice PDF S3 upload failed', [
                'order_id' => (int) $order->id,
                'invoice_no' => $invoiceNo,
                'path' => $s3Path,
                'bucket' => (string) config('filesystems.disks.s3.bucket'),
                'region' => (string) config('filesystems.disks.s3.region'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'S3 upload failed: ' . $e->getMessage(),
            ], 500);
        }

        try {
            $billingConn = DB::connection('pgsql_billing');
            $billingSchema = Schema::connection('pgsql_billing');

            if ($billingSchema->hasTable('orders')) {
                $orderCols = $billingSchema->getColumnListing('orders');
                $orderUpdates = [];
                if (in_array('tally_invoice_pdf_url', $orderCols, true)) {
                    $orderUpdates['tally_invoice_pdf_url'] = $pdfUrl;
                }
                if ($orderUpdates !== []) {
                    if (in_array('updated_at', $orderCols, true)) {
                        $orderUpdates['updated_at'] = now();
                    }
                    $billingConn->table('orders')->where('id', (int) $order->id)->update($orderUpdates);
                }
            }

            if ($billingSchema->hasTable('invoice_mst')) {
                $invoiceCols = $billingSchema->getColumnListing('invoice_mst');
                $invoiceUpdates = [];
                if (in_array('e_invoice_pdf_url', $invoiceCols, true)) {
                    $invoiceUpdates['e_invoice_pdf_url'] = $pdfUrl;
                }
                if (in_array('pdf_url', $invoiceCols, true)) {
                    $invoiceUpdates['pdf_url'] = $pdfUrl;
                }
                if ($invoiceUpdates !== []) {
                    if (in_array('updated_at', $invoiceCols, true)) {
                        $invoiceUpdates['updated_at'] = now();
                    }
                    $invoiceQuery = $billingConn->table('invoice_mst')->where('order_id', (int) $order->id);
                    if (in_array('action_type', $invoiceCols, true)) {
                        $invoiceQuery->whereRaw("LOWER(TRIM(COALESCE(action_type, ''))) != 'credit_note'");
                    }
                    $invoiceQuery->update($invoiceUpdates);
                }
            }

            if ($billingSchema->hasTable('tally_invoices')) {
                $tallyInvoiceCols = $billingSchema->getColumnListing('tally_invoices');
                $tallyUpdates = [];
                if (in_array('pdf_url', $tallyInvoiceCols, true)) {
                    $tallyUpdates['pdf_url'] = $pdfUrl;
                }
                if (in_array('e_invoice_pdf_url', $tallyInvoiceCols, true)) {
                    $tallyUpdates['e_invoice_pdf_url'] = $pdfUrl;
                }
                if ($tallyUpdates !== []) {
                    if (in_array('updated_at', $tallyInvoiceCols, true)) {
                        $tallyUpdates['updated_at'] = now();
                    }
                    $billingConn->table('tally_invoices')->where('order_id', (int) $order->id)->update($tallyUpdates);
                }
            }
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'PDF uploaded to S3 but failed to update database: ' . $e->getMessage(),
                'data' => [
                    'order_id' => (int) $order->id,
                    'invoice_no' => $invoiceNo,
                    'pdf_url' => $pdfUrl,
                ],
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Invoice PDF uploaded and linked successfully.',
            'data' => [
                'order_id' => (int) $order->id,
                'invoice_no' => $invoiceNo,
                'pdf_url' => $pdfUrl,
            ],
        ]);
    }

    public function downloadPdf(int $orderId)
    {
        $order = Order::query()->find($orderId);
        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        $billingConn = DB::connection('pgsql_billing');
        $billingSchema = Schema::connection('pgsql_billing');
        $invoiceRow = null;
        if ($billingSchema->hasTable('invoice_mst')) {
            $invoiceCols = $billingSchema->getColumnListing('invoice_mst');
            $invoiceQuery = $billingConn->table('invoice_mst')->where('order_id', (int) $order->id);
            if (in_array('action_type', $invoiceCols, true)) {
                $invoiceQuery->whereRaw("LOWER(TRIM(COALESCE(action_type, ''))) != 'credit_note'");
            }
            $invoiceRow = $invoiceQuery->orderByDesc('id')->first();
        }

        $tallyInvoiceRow = null;
        if ($billingSchema->hasTable('tally_invoices')) {
            $tallyInvoiceRow = $billingConn->table('tally_invoices')
                ->where('order_id', (int) $order->id)
                ->orderByDesc('id')
                ->first();
        }

        $rawOrderNo = trim((string) ($order->order_no ?: 'order-' . $order->id));
        $orderNoSafe = trim((string) preg_replace('/-+/', '-', (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $rawOrderNo)), '-') ?: ('order-' . $order->id);

        $rawInvoiceNos = array_values(array_unique(array_filter([
            trim((string) ($tallyInvoiceRow->invoice_no ?? '')),
            trim((string) ($invoiceRow->invoice_no ?? '')),
            trim((string) ($order->tally_invoice_no ?? '')),
        ], static fn (string $v): bool => $v !== '')));

        $safeInvoiceNos = [];
        foreach ($rawInvoiceNos as $invNo) {
            $safe = trim((string) preg_replace('/-+/', '-', (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $invNo)), '-');
            if ($safe !== '') {
                $safeInvoiceNos[] = $safe;
            }
        }
        $safeInvoiceNos = array_values(array_unique($safeInvoiceNos));
        if ($safeInvoiceNos === []) {
            $safeInvoiceNos[] = 'invoice';
        }

        $years = array_values(array_unique(array_filter([
            !empty($order->tally_invoice_date) ? substr((string) $order->tally_invoice_date, 0, 4) : null,
            !empty($tallyInvoiceRow->invoice_date) ? substr((string) $tallyInvoiceRow->invoice_date, 0, 4) : null,
            !empty($invoiceRow->invoice_date) ? substr((string) $invoiceRow->invoice_date, 0, 4) : null,
            now()->format('Y'),
            !empty($order->created_at) ? substr((string) $order->created_at, 0, 4) : null,
        ])));

        $candidates = [];
        $bucketPrefix = trim((string) config('filesystems.disks.s3.bucket', ''), '/');
        foreach ([
            $order->tally_invoice_pdf_url ?? null,
            $tallyInvoiceRow->pdf_url ?? null,
            $tallyInvoiceRow->e_invoice_pdf_url ?? null,
            $invoiceRow->e_invoice_pdf_url ?? null,
            $invoiceRow->pdf_url ?? null,
        ] as $storedUrl) {
            $storedUrl = trim((string) ($storedUrl ?? ''));
            if ($storedUrl === '') {
                continue;
            }
            if (!str_starts_with(strtolower($storedUrl), 'http')) {
                $candidates[] = ltrim($storedUrl, '/');
            } else {
                $parsedPath = parse_url($storedUrl, PHP_URL_PATH);
                if (is_string($parsedPath) && $parsedPath !== '') {
                    $key = ltrim(rawurldecode($parsedPath), '/');
                    if ($bucketPrefix !== '' && str_starts_with($key, $bucketPrefix . '/')) {
                        $key = substr($key, strlen($bucketPrefix) + 1);
                    }
                    if ($key !== '' && str_starts_with($key, 'tally-invoices/') && str_ends_with(strtolower($key), '.pdf')) {
                        $candidates[] = $key;
                    }
                }
            }
        }
        foreach ($years as $year) {
            foreach ($safeInvoiceNos as $invoiceNoSafe) {
                $candidates[] = 'tally-invoices/' . $year . '/' . $orderNoSafe . '-' . $invoiceNoSafe . '.pdf';
            }
        }
        $candidates = array_values(array_unique($candidates));

        $s3Disk = Storage::build(config('filesystems.disks.s3', []));
        $foundPath = null;
        foreach ($candidates as $path) {
            if ($s3Disk->exists($path)) {
                $foundPath = $path;
                break;
            }
        }

        if ($foundPath === null) {
            $orderPrefix = $orderNoSafe . '-';
            foreach ($years as $year) {
                $files = $s3Disk->files('tally-invoices/' . $year);
                foreach ($files as $file) {
                    $base = basename($file);
                    if (str_starts_with($base, $orderPrefix) && str_ends_with(strtolower($base), '.pdf')) {
                        $foundPath = $file;
                        break 2;
                    }
                }
            }
        }

        if ($foundPath === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice PDF not found on S3.',
            ], 404);
        }

        $filename = basename($foundPath);

        return response()->stream(function () use ($s3Disk, $foundPath): void {
            $stream = $s3Disk->readStream($foundPath);
            if ($stream === false || $stream === null) {
                echo $s3Disk->get($foundPath);
                return;
            }
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
