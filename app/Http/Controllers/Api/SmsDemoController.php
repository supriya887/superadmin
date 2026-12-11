<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmsDemoController extends Controller
{
    /**
     * POST/GET /api/v1/test/sms-otp
     *
     * mobile (required), otp, minutes (optional)
     *
     * SMS text (no FK9vgGzOcjN hash):
     * Dear Customer, your OTP to complete registration on Tizzy Group is {otp}.
     * It is valid for {minutes} minutes. Do not share this OTP with anyone. - Tizzy Group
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

        $result = app(SmsService::class)->sendOtpRegistrationDebug($mobile, $otp, $minutes);

        $text = (string) ($result['text'] ?? '');
        $len = strlen($text);
        $segments = $len <= 0 ? 0 : ($len <= 160 ? 1 : (int) ceil($len / 153));

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => ($result['ok'] ?? false)
                ? 'OTP SMS accepted by gateway (000). No app hash in template.'
                : ('SMS failed: ' . ($result['error'] ?? 'unknown')),
            'data' => [
                'otp' => $otp,
                'minutes' => $minutes,
                'with_hash' => false,
                'app_hash' => null,
                'mobile_normalized' => $result['mobile'] ?? null,
                'text' => $text,
                'sms_length' => $len,
                'sms_segments' => $segments,
                'multipart_will_drop_on_dlt' => $segments > 1,
                'dlt_template_id' => $result['template_id'] ?? null,
                'settings' => $result['settings'] ?? null,
                'request_url' => $result['request_url'] ?? null,
                'http_status' => $result['http_status'] ?? null,
                'gateway_body' => $result['gateway_body'] ?? null,
                'gateway_json' => $result['gateway_json'] ?? null,
                'delivery_report' => $result['delivery_report'] ?? null,
                'error' => $result['error'] ?? null,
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

        $name = trim((string) $request->input('name', $request->input('partner_name', 'Partner')));
        if ($name === '') {
            $name = 'Partner';
        }

        $result = app(SmsService::class)->sendPartnerApprovedDebug($mobile, $name);
        $text = (string) ($result['text'] ?? '');
        $len = strlen($text);
        $segments = $len <= 0 ? 0 : ($len <= 160 ? 1 : (int) ceil($len / 153));

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => ($result['ok'] ?? false)
                ? 'Partner-approved SMS accepted by gateway (000). Check JMD panel Delivered vs Dropped.'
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
                'request_url' => $result['request_url'] ?? null,
                'http_status' => $result['http_status'] ?? null,
                'gateway_body' => $result['gateway_body'] ?? null,
                'gateway_json' => $result['gateway_json'] ?? null,
                'delivery_report' => $result['delivery_report'] ?? null,
                'error' => $result['error'] ?? null,
            ],
        ], ($result['ok'] ?? false) ? 200 : 502);
    }
}
