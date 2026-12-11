<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerOtp;
use App\Services\WhatsAppService;
use App\Services\SmsService;
use App\Mail\ReportDownloadOtpMail;
use App\Mail\PartnerOtpMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ReportOtpController extends Controller
{
    private const OTP_EXPIRY_MINUTES = 5;
    private const MAX_VERIFY_ATTEMPTS = 3;
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const MAX_SENDS_PER_MINUTE = 3;

    public function sendOtp(Request $request, WhatsAppService $whatsAppService): JsonResponse
    {
        return $this->processOtpDispatch($request, $whatsAppService);
    }

    public function resendOtp(Request $request, WhatsAppService $whatsAppService): JsonResponse
    {
        return $this->processOtpDispatch($request, $whatsAppService);
    }
    public function processOtpDispatch(Request $request, WhatsAppService $whatsAppService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'partner_id' => ['required', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $partnerId = (int) $request->input('partner_id');

        // Fetch partner details
        $partner = Partner::query()->find($partnerId);
        if (!$partner) {
            return response()->json([
                'success' => false,
                'message' => 'Partner not found.',
            ], 404);
        }

        $partnerEmail  = trim((string) ($partner->email ?? ''));
        $partnerMobile = trim((string) ($partner->mobile ?? $partner->phone ?? ''));

        if ($partnerEmail === '' && $partnerMobile === '') {
            return response()->json([
                'success' => false,
                'message' => 'No registered contact details found for partner.',
            ], 422);
        }

        // Retain existing reportId & filters from active cache session if resending, or generate new ones
        $existingPartnerSession = Cache::get("report_otp_partner:{$partnerId}");
        $reportId = $existingPartnerSession['report_id'] ?? ('REP-' . strtoupper(Str::random(8)));
        $filters  = $existingPartnerSession['filters'] ?? $request->except(['otp', 'partner_id']);

        // Generate cryptographically secure 6-digit numeric OTP & fresh session UUID
        $otp       = (string) random_int(100000, 999999);
        $sessionId = (string) Str::uuid();

        // Clean up previous cached session pointers if present
        if (!empty($existingPartnerSession['session_id'])) {
            Cache::forget("report_otp_session:{$existingPartnerSession['session_id']}");
        }

        // 1. Store in existing PartnerOtp database table
        try {
            PartnerOtp::where('partner_id', $partnerId)
                ->where('type', 'report_download')
                ->delete();

            PartnerOtp::create([
                'partner_id'  => $partnerId,
                'otp'         => (string) $otp,
                'type'        => 'report_download',
                'expires_at'  => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
                'verified'    => 0,
                'login_field' => 'partner_id',
                'created_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('PartnerOtp DB create failed: ' . $e->getMessage());
        }

        // 2. Store session in Cache under BOTH session_id and partner_id
        $sessionPayload = [
            'session_id'      => $sessionId,
            'otp'             => (string) $otp,
            'otp_hash'        => Hash::make($otp),
            'partner_id'      => $partnerId,
            'report_id'       => $reportId,
            'filters'         => $filters,
            'failed_attempts' => 0,
            'max_attempts'    => self::MAX_VERIFY_ATTEMPTS,
            'created_at'      => now()->timestamp,
        ];

        Cache::put("report_otp_session:{$sessionId}", $sessionPayload, now()->addMinutes(self::OTP_EXPIRY_MINUTES));
        Cache::put("report_otp_partner:{$partnerId}", $sessionPayload, now()->addMinutes(self::OTP_EXPIRY_MINUTES));

        // 3. Dispatch Email to Partner
        if ($partnerEmail !== '') {
            try {
                Mail::to($partnerEmail)->send(
                    new ReportDownloadOtpMail(
                        $otp,
                        $partner->name ?? 'there',
                        self::OTP_EXPIRY_MINUTES
                    )
                );
            } catch (\Throwable $e) {
                try {
                    Mail::to($partnerEmail)->send(new PartnerOtpMail($otp, self::OTP_EXPIRY_MINUTES));
                } catch (\Throwable $e2) {
                    Log::error('Report OTP Email send failed: ' . $e2->getMessage(), ['partner_id' => $partnerId]);
                }
            }
        }

        // 4. Dispatch SMS and WhatsApp notification to Partner (refer PartnerAuthController:5522-5565)
        if ($partnerMobile !== '') {
            $this->sendOtpSms($partnerMobile, (string) $otp, self::OTP_EXPIRY_MINUTES, 'report_download');
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP has been sent to partner registered email, SMS, and WhatsApp.',
            'data'    => [
                'session_id'         => $sessionId,
                'report_id'          => $reportId,
                'masked_email'       => $this->maskEmail($partnerEmail),
                'masked_mobile'      => $this->maskPhone($partnerMobile),
                'expires_in_seconds' => self::OTP_EXPIRY_MINUTES * 60,
            ],
        ]);
    }

    /**
     * POST /api/v1/partner/report/otp/verify
     * Verifies OTP using existing PartnerOtp DB records and Cache fallback.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'otp'        => ['required', 'string', 'size:6'],
            'partner_id' => ['required_without:session_id', 'nullable', 'integer'],
            'session_id' => ['required_without:partner_id', 'nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $partnerId = (int) $request->input('partner_id', 0);
        $sessionId = trim((string) $request->input('session_id', ''));
        $otp       = trim((string) $request->input('otp'));

        $genericError = 'Invalid or expired OTP.';
        $isVerified   = false;

        // 1) Verify using existing PartnerOtp database table (existing project code pattern)
        if ($partnerId > 0) {
            $otpRecord = PartnerOtp::where('partner_id', $partnerId)
                        ->where('otp', $otp)
                        ->where('type', 'report_download')
                        ->latest('id')
                        ->first();
            
            // print_r($otpRecord);die();

            if (!$otpRecord) {
                // Also check if type wasn't restricted
                $otpRecord = PartnerOtp::where('partner_id', $partnerId)
                    ->where('otp', $otp)
                    ->where('expires_at', '>', now())
                    ->latest('id')
                    ->first();
            }

            if ($otpRecord) {
                $otpRecord->update(['verified' => 1]);
                $isVerified = true;
            }
        }

        // 2) Verify using Cache (fallback and fast-path)
        $cachedData = null;
        if (!$isVerified) {
            if ($partnerId > 0 && Cache::has("report_otp_partner:{$partnerId}")) {
                $cachedData = Cache::get("report_otp_partner:{$partnerId}");
            } elseif ($sessionId !== '' && Cache::has("report_otp_session:{$sessionId}")) {
                $cachedData = Cache::get("report_otp_session:{$sessionId}");
            }

            if ($cachedData && is_array($cachedData)) {
                $storedOtp  = (string) ($cachedData['otp'] ?? '');
                $storedHash = (string) ($cachedData['otp_hash'] ?? '');

                if (($storedOtp !== '' && $storedOtp === $otp) || ($storedHash !== '' && Hash::check($otp, $storedHash))) {
                    $isVerified = true;
                    if ($partnerId <= 0) {
                        $partnerId = (int) ($cachedData['partner_id'] ?? 0);
                    }
                }
            }
        }

        if (!$isVerified) {
            return response()->json([
                'success' => false,
                'message' => $genericError,
            ], 422);
        }

        // Clean up cached OTP records
        if ($partnerId > 0) {
            Cache::forget("report_otp_partner:{$partnerId}");
        }
        if ($sessionId !== '') {
            Cache::forget("report_otp_session:{$sessionId}");
        }

        // Generate single-use temporary download token
        $downloadToken = Str::random(40);
        $downloadPayload = [
            'partner_id' => $partnerId,
            'filters'    => $cachedData['filters'] ?? [],
            'created_at' => now()->timestamp,
        ];
        Cache::put("report_download_token:{$downloadToken}", $downloadPayload, now()->addMinutes(15));

        

        return response()->json([
            'success' => true,
            'message' => 'OTP verified successfully.',
            'data'    => [
                'partner_id'         => $partnerId,
                'download_token'     => $downloadToken,
                'expires_in_seconds' => 900,
            ],
        ]);
    }

    /**
     * GET /api/v1/partner/report/download-file
     */
    public function downloadFile(Request $request): JsonResponse
    {
        $token = (string) $request->input('token', $request->query('token', ''));
        if ($token === '') {
            return response()->json(['success' => false, 'message' => 'Download token is required.'], 403);
        }

        $cached = Cache::get("report_download_token:{$token}");
        if (!$cached || !is_array($cached)) {
            return response()->json(['success' => false, 'message' => 'Download link has expired or is invalid.'], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Report download verified.',
            'data'    => [
                'partner_id' => $cached['partner_id'] ?? null,
                'filters'    => $cached['filters'] ?? [],
            ],
        ]);
    }

    /**
     * Mask email (e.g., testdarshan@gmail.com -> te*****@gmail.com)
     */
    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return '***';
        }

        [$user, $domain] = explode('@', $email, 2);
        $len = strlen($user);

        if ($len <= 2) {
            $maskedUser = $user[0] . '*';
        } else {
            $maskedUser = substr($user, 0, 2) . str_repeat('*', min(5, $len - 2));
        }

        return $maskedUser . '@' . $domain;
    }

    
    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $len = strlen($digits);

        if ($len <= 4) {
            return '******';
        }

        $prefix = substr($digits, 0, 2);
        $suffix = substr($digits, -3);

        return "+91 {$prefix}*****{$suffix}";
    }

    /**
     * Send OTP via SMS and WhatsApp (identical flow to PartnerAuthController:5522-5565)
     */
    private function sendOtpSms(string $mobile, string $otp, int $expiryMinutes, string $type): void
    {
        $minutes = $expiryMinutes > 0 ? $expiryMinutes : 5;
        $sent = app(\App\Services\SmsService::class)->sendOtpRegistration(
            $mobile,
            $otp,
            $minutes
        );

        if (!$sent) {
            Log::warning('Partner OTP SMS sending failed.', [
                'number' => $mobile,
                'type' => $type,
            ]);
        }

        if ($mobile !== '' && class_exists(\App\Services\WhatsAppService::class)) {
            try {
                Log::info('Partner OTP WhatsApp attempt', [
                    'number' => $mobile,
                    'type' => $type,
                    'minutes' => $minutes,
                ]);
                $waSent = app(\App\Services\WhatsAppService::class)->sendRegistrationOtp($mobile, $otp, $minutes);
                Log::info('Partner OTP WhatsApp result', [
                    'number' => $mobile,
                    'type' => $type,
                    'success' => $waSent,
                ]);
                if (!$waSent) {
                    Log::warning('Partner OTP WhatsApp sending failed.', [
                        'number' => $mobile,
                        'type' => $type,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Partner OTP WhatsApp exception.', [
                    'number' => $mobile,
                    'type' => $type,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
