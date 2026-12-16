<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class SmsDemoController extends Controller
{
    /**
     * POST/GET /api/v1/test/sms-otp
     *
     * mobile (required)
     * otp, minutes (optional)
     * with_hash=1|0  — set 0 to A/B test without app hash (old 2-var body)
     */
    public function sendDemoSms(Request $request): JsonResponse
    {
        $mobile = trim((string) $request->input('mobile', ''));
        if ($mobile === '') {
            return response()->json([
                'success' => false,
                'message' => 'mobile is required',
            ], 422);
        }

        $otp = (string) $request->input('otp', (string) random_int(100000, 999999));
        $minutes = (int) $request->input('minutes', 5);
        $minutes = $minutes > 0 ? $minutes : 5;
        $withHash = filter_var($request->input('with_hash', true), FILTER_VALIDATE_BOOLEAN);

        $result = app(SmsService::class)->sendOtpRegistrationDebug($mobile, $otp, $minutes, $withHash);

        $text = (string) ($result['text'] ?? '');
        $len = strlen($text);
        $segments = $len <= 0 ? 0 : ($len <= 160 ? 1 : (int) ceil($len / 153));

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => ($result['ok'] ?? false)
                ? 'Accepted by gateway (000). If panel still shows Dropped, this is DLT/template mapping — not app length.'
                : ('SMS failed: ' . ($result['error'] ?? 'unknown')),
            'data' => [
                'otp' => $otp,
                'minutes' => $minutes,
                'with_hash' => $withHash,
                'app_hash' => null, // portal OTP template has no trailing hash var
                'mobile_normalized' => $result['mobile'] ?? null,
                'text' => $text,
                'sms_length' => $len,
                'sms_segments' => $segments,
                'multipart_will_drop_on_dlt' => $segments > 1,
                'dlt_template_id' => $result['template_id'] ?? null,
                'settings' => $result['settings'] ?? null,
                'http_status' => $result['http_status'] ?? null,
                'gateway_body' => $result['gateway_body'] ?? null,
                'gateway_json' => $result['gateway_json'] ?? null,
                'delivery_report' => $result['delivery_report'] ?? null,
                'error' => $result['error'] ?? null,
                'diagnosis' => $segments === 1
                    ? 'Single-segment OK. Dropped status = JMD/DLT rejected this template for sender TIZZYG (not character length). Ask JMD: is template 1707177650708988480 linked to header TIZZYG and fully live on DLT scrubbing?'
                    : 'Multipart (>160) — shorten template.',
            ],
        ], ($result['ok'] ?? false) ? 200 : 502);
    }

    /**
     * POST/GET /api/v1/test/sms-partner-approved
     *
     * mobile (required), name (optional) — partner display name for {#var#}
     */
    

    public function sendPartnerApprovedSms(Request $request): JsonResponse
    {
        $mobile = trim((string) $request->input('mobile', ''));
    
        if ($mobile === '') {
            return response()->json([
                'success' => false,
                'message' => 'mobile is required',
            ], 422);
        }
    
        $name = trim((string) $request->input(
            'name',
            $request->input('partner_name', 'Partner')
        ));
    
        if ($name === '') {
            $name = 'Partner';
        }
    
        Log::info('PARTNER APPROVED SMS: Request received', [
            'mobile' => $mobile,
            'name' => $name,
        ]);
    
        try {
            $result = app(SmsService::class)
                ->sendPartnerApprovedDebug($mobile, $name);
    
            $text = (string) ($result['text'] ?? '');
            $len = strlen($text);
            $segments = $len <= 0
                ? 0
                : ($len <= 160 ? 1 : (int) ceil($len / 153));
    
            Log::info('PARTNER APPROVED SMS: Gateway response', [
                'success' => (bool) ($result['ok'] ?? false),
                'mobile' => $result['mobile'] ?? null,
                'template_id' => $result['template_id'] ?? null,
                'sms_text' => $text,
                'sms_length' => $len,
                'sms_segments' => $segments,
                'http_status' => $result['http_status'] ?? null,
                'gateway_body' => $result['gateway_body'] ?? null,
                'gateway_json' => $result['gateway_json'] ?? null,
                'delivery_report' => $result['delivery_report'] ?? null,
                'error' => $result['error'] ?? null,
            ]);
    
            if (!($result['ok'] ?? false)) {
                Log::error('PARTNER APPROVED SMS: Gateway sending failed', [
                    'error' => $result['error'] ?? 'Unknown error',
                    'http_status' => $result['http_status'] ?? null,
                    'gateway_body' => $result['gateway_body'] ?? null,
                ]);
            }
    
            return response()->json([
                'success' => (bool) ($result['ok'] ?? false),
                'message' => ($result['ok'] ?? false)
                    ? 'Partner-approved SMS accepted by gateway. Check JMD delivery status.'
                    : ('SMS failed: ' . ($result['error'] ?? 'unknown')),
                'data' => [
                    'name' => $name,
                    'mobile_normalized' => $result['mobile'] ?? null,
                    'text' => $text,
                    'sms_length' => $len,
                    'sms_segments' => $segments,
                    'multipart_will_drop_on_dlt' => $segments > 1,
                    'dlt_template_id' => $result['template_id'] ?? null,
                    'settings' => $result['settings'] ?? null,
                    'http_status' => $result['http_status'] ?? null,
                    'gateway_body' => $result['gateway_body'] ?? null,
                    'gateway_json' => $result['gateway_json'] ?? null,
                    'delivery_report' => $result['delivery_report'] ?? null,
                    'error' => $result['error'] ?? null,
                ],
            ], ($result['ok'] ?? false) ? 200 : 502);
    
        } catch (\Throwable $e) {
            Log::error('PARTNER APPROVED SMS: Exception occurred', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
    
            return response()->json([
                'success' => false,
                'message' => 'SMS sending exception occurred.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    

}
