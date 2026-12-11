<?php

namespace App\Services;

use App\Models\SmsObject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Centralized SMS sender for Tizzy Group.
 *
 * DLT template IDs + bodies are hardcoded from the JMD SMS portal (Approved list).
 * NEVER uses sms_settings.template_id or sms_templates DB rows.
 * sms_settings is used only for gateway credentials (user/password/sender/peid/etc).
 */
class SmsService
{
    /* ---------- Type constants ---------- */
    public const TYPE_OTP_REGISTRATION     = 'OTP_REGISTRATION';
    public const TYPE_FORGOT_PASSWORD      = 'FORGOT_PASSWORD';
    public const TYPE_PAYMENT_CONFIRMATION = 'PAYMENT_CONFIRMATION';
    public const TYPE_RENEW_PLAN           = 'RENEW_PLAN';
    public const TYPE_UPGRADE_PLATFORM     = 'UPGRADE_PLATFORM';
    public const TYPE_ORDER_PROCESSING     = 'ORDER_PROCESSING';
    public const TYPE_ORDER_CONFIRMATION   = 'ORDER_CONFIRMATION';
    public const TYPE_ORDER_CANCEL         = 'ORDER_CANCEL';
    public const TYPE_PARTNER_APPROVED     = 'PARTNER_APPROVED';
    public const TYPE_CREDIT_NOTE          = 'CREDIT_NOTE';
    public const TYPE_ADD_LICENCE_ACTIVE   = 'ADD_LICENCE_ACTIVE';

    /**
     * Trailing var for payment DLT template only (not used on OTP SMS).
     * OTP registration/forgot use the 2-var portal body with no hash.
     */
    public const OTP_APP_HASH = 'FK9vgGzOcjN';

    /** Portal DLT IDs (Approved). */
    public const DLT_TEMPLATE_OTP                = '1707177650708988480';
    public const DLT_TEMPLATE_FORGOT_PASSWORD    = '1707177650759887330';
    public const DLT_TEMPLATE_PAYMENT            = '1707177650912852063';
    public const DLT_TEMPLATE_RENEW              = '1707177650891627520';
    public const DLT_TEMPLATE_UPGRADE            = '1707177650875511604';
    public const DLT_TEMPLATE_ORDER_PROCESSING   = '1777179518091786573';
    public const DLT_TEMPLATE_ORDER_CONFIRMATION = '1777179517945333735';
    public const DLT_TEMPLATE_ORDER_CANCEL       = '1777179518083994820';
    public const DLT_TEMPLATE_PARTNER_APPROVED   = '1777179506727992716';
    public const DLT_TEMPLATE_CREDIT_NOTE        = '1777179517272630646';
    public const DLT_TEMPLATE_ADD_LICENCE        = '1777179517391352274';

    /* ---------- DLT template-id map (portal only — never DB) ---------- */
    private const DLT_TEMPLATE_IDS = [
        self::TYPE_OTP_REGISTRATION     => self::DLT_TEMPLATE_OTP,
        self::TYPE_FORGOT_PASSWORD      => self::DLT_TEMPLATE_FORGOT_PASSWORD,
        self::TYPE_PAYMENT_CONFIRMATION => self::DLT_TEMPLATE_PAYMENT,
        self::TYPE_RENEW_PLAN           => self::DLT_TEMPLATE_RENEW,
        self::TYPE_UPGRADE_PLATFORM     => self::DLT_TEMPLATE_UPGRADE,
        self::TYPE_ORDER_PROCESSING     => self::DLT_TEMPLATE_ORDER_PROCESSING,
        self::TYPE_ORDER_CONFIRMATION   => self::DLT_TEMPLATE_ORDER_CONFIRMATION,
        self::TYPE_ORDER_CANCEL         => self::DLT_TEMPLATE_ORDER_CANCEL,
        self::TYPE_PARTNER_APPROVED     => self::DLT_TEMPLATE_PARTNER_APPROVED,
        self::TYPE_CREDIT_NOTE          => self::DLT_TEMPLATE_CREDIT_NOTE,
        self::TYPE_ADD_LICENCE_ACTIVE   => self::DLT_TEMPLATE_ADD_LICENCE,
    ];

    /* ---------- Exact approved portal template bodies ---------- */
    private const FALLBACK_TEMPLATES = [
        self::TYPE_OTP_REGISTRATION =>
            'Dear Customer, your OTP to complete registration on Tizzy Group is {#var#}. It is valid for {#var#} minutes. Do not share this OTP with anyone. - Tizzy Group',

        self::TYPE_FORGOT_PASSWORD =>
            'Dear Customer, your OTP to reset your Tizzy Group password is {#var#}. It is valid for {#var#} minutes. Do not share this OTP with anyone. - Tizzy Group',

        self::TYPE_PAYMENT_CONFIRMATION =>
            'Dear Customer, we have received your payment of Rs {#var#} for {#var#} on Tizzy Group. Transaction ID: {#var#}. Thank you. - Tizzy Group {#var#}',

        self::TYPE_RENEW_PLAN =>
            'Dear Customer, your plan has been successfully renewed on Tizzy Group. Valid till {#var#}. Amount paid: Rs {#var#}. Thank you. - Tizzy Group',

        self::TYPE_UPGRADE_PLATFORM =>
            'Dear Customer, your plan has been successfully upgraded on Tizzy Group. Plan: {#var#}. Amount paid: Rs {#var#}. Thank you. - Tizzy Group',

        self::TYPE_ORDER_PROCESSING =>
            'Dear Customer, your order {#var#} is being processed. Amount: Rs {#var#}. We will notify you once completed. Thank you. - TIZZY CLOUD COMPUTING PRIVATE LIMITED',

        self::TYPE_ORDER_CONFIRMATION =>
            'Dear Customer, your order {#var#} has been successfully confirmed. Credit used:{#var#}. Thank you. - TIZZY CLOUD COMPUTING PRIVATE LIMITED',

        self::TYPE_ORDER_CANCEL =>
            'Dear Customer, your order {#var#} has been cancelled. Reason: {#var#}. Thank you. - TIZZY CLOUD COMPUTING PRIVATE LIMITED',

        self::TYPE_PARTNER_APPROVED =>
            'Dear {#var#}, your partner registration on Tizzy Group has been approved. You can now login and continue. Thank you. - Tizzy Group',

        self::TYPE_CREDIT_NOTE =>
            'Dear Customer, credit note {#var#} of Rs {#var#} has been issued for order {#var#} on Tizzy Group. Thank you. - TIZZY CLOUD COMPUTING PRIVATE LIMITED',

        self::TYPE_ADD_LICENCE_ACTIVE =>
            'Dear Customer, Licences have been added successfully. Order: {#var#}. Plan: {#var#}. Licences added: {#var#}. Amount: Rs {#var#}. Thank you - TIZZY CLOUD COMPUTING PRIVATE LIMITED',
    ];

    /* ====================================================================
     * Public API
     * ================================================================== */

    /**
     * Send a templated SMS.
     *
     * @param  string $mobile     Indian mobile (any common format; auto-normalised to 91XXXXXXXXXX).
     * @param  string $type       One of the SmsService::TYPE_* constants.
     * @param  array<int|string,scalar|null> $variables  Values that will replace each {#var#} placeholder, IN ORDER.
     *                                                   Keys are ignored — only the order matters.
     * @return bool               true if the gateway returned success; false otherwise (also false on local issues).
     */
    public function send(string $mobile, string $type, array $variables = []): bool
    {
        $normalized = $this->normalizeIndianMobile($mobile);
        if ($normalized === null) {
            Log::warning('SmsService: invalid mobile number', ['mobile' => $mobile, 'type' => $type]);
            return false;
        }

        if (!array_key_exists($type, self::DLT_TEMPLATE_IDS) && !isset(self::FALLBACK_TEMPLATES[$type])) {
            Log::warning('SmsService: unknown SMS type', ['type' => $type]);
            return false;
        }

        $templateBody = $this->resolveTemplateBody($type);
        if ($templateBody === '') {
            Log::warning('SmsService: empty template body', ['type' => $type]);
            return false;
        }

        $smsText = $this->fillPlaceholders($templateBody, array_values($variables));

        // Per-type DLT template id wins over whatever sms_settings has.
        $templateId = (string) (self::DLT_TEMPLATE_IDS[$type] ?? '');
        if ($templateId === '') {
            Log::warning('SmsService: missing DLT template id', ['type' => $type]);
            return false;
        }

        return $this->dispatchToGateway($normalized, $smsText, $templateId, $type);
    }

    /**
     * JMD route confirmed working in Postman (Delivered, not Dropped): 07
     */
    private function resolveRouteForType(string $type): string
    {
        return '07';
    }

    /* -------- Convenience wrappers (one-liner per use case) -------- */

    public function sendOtpRegistration(string $mobile, string|int $otp, int $expiryMinutes = 10): bool
    {
        $minutes = $expiryMinutes > 0 ? (int) $expiryMinutes : 5;

        // Portal OTP: 2 vars only (otp, minutes) — never append FK9vgGzOcjN
        return $this->send($mobile, self::TYPE_OTP_REGISTRATION, [
            (string) $otp,
            (string) $minutes,
        ]);
    }

    public function sendForgotPasswordOtp(string $mobile, string|int $otp, int $expiryMinutes = 10): bool
    {
        $minutes = $expiryMinutes > 0 ? (int) $expiryMinutes : 5;

        // Portal forgot OTP: 2 vars only — no app hash
        return $this->send($mobile, self::TYPE_FORGOT_PASSWORD, [
            (string) $otp,
            (string) $minutes,
        ]);
    }

    /**
     * Debug/test OTP send for /api/v1/test/sms-otp.
     * Portal body (no FK9vgGzOcjN):
     * "Dear Customer, your OTP to complete registration on Tizzy Group is {#var#}.
     *  It is valid for {#var#} minutes. Do not share this OTP with anyone. - Tizzy Group"
     *
     * @return array{ok:bool,mobile:?string,text:string,template_id:string,settings:array,request_url:?string,http_status:?int,gateway_body:?string,gateway_json:mixed,delivery_report:mixed,error:?string}
     */
    public function sendOtpRegistrationDebug(
        string $mobile,
        string|int $otp,
        int $expiryMinutes = 10
    ): array {
        $minutes = $expiryMinutes > 0 ? (int) $expiryMinutes : 5;
        $normalized = $this->normalizeIndianMobile($mobile);

        $text = $this->fillPlaceholders(
            self::FALLBACK_TEMPLATES[self::TYPE_OTP_REGISTRATION],
            [(string) $otp, (string) $minutes]
        );

        $templateId = (string) self::DLT_TEMPLATE_IDS[self::TYPE_OTP_REGISTRATION];
        $cfg = $this->getSmsGatewaySettings();

        $otpRoute = $this->resolveRouteForType(self::TYPE_OTP_REGISTRATION);
        $settingsSafe = [
            'base_url' => $cfg['base_url'] ?? '',
            'user' => $cfg['user'] ?? '',
            'senderid' => $cfg['senderid'] ?? '',
            'channel' => $cfg['channel'] ?? '',
            'dcs' => $cfg['dcs'] ?? '',
            'route' => $otpRoute,
            'peid' => $cfg['peid'] ?? '',
            'password_set' => trim((string) ($cfg['password'] ?? '')) !== '',
        ];

        if ($normalized === null) {
            return [
                'ok' => false,
                'mobile' => null,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => null,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => 'Invalid mobile number',
            ];
        }

        if (empty($cfg['base_url'])) {
            return [
                'ok' => false,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => null,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => 'sms_settings not configured (provider=jmd_sms)',
            ];
        }

        // Same Postman GET that delivers: no PEId / DLTTemplateId (those → Dropped).
        $query = [
            'user'     => $cfg['user'],
            'password' => $cfg['password'],
            'senderid' => $cfg['senderid'],
            'channel'  => $cfg['channel'],
            'DCS'      => $cfg['dcs'] !== '' ? $cfg['dcs'] : '0',
            'flashsms' => '0',
            'number'   => $normalized,
            'text'     => $text,
            'route'    => $otpRoute,
        ];

        $requestUrlMasked = (string) $cfg['base_url'] . '?' . http_build_query(array_merge($query, [
            'password' => '***',
        ]));

        try {
            $response = Http::timeout(20)->get((string) $cfg['base_url'], $query);
            $body = (string) $response->body();
            $json = $response->json();
            $errorCode = is_array($json) ? (string) ($json['ErrorCode'] ?? '') : '';
            $ok = $response->successful() && ($errorCode === '' || $errorCode === '000');
            $jobId = is_array($json) ? (string) ($json['JobId'] ?? '') : '';

            $delivery = null;
            if ($ok && $jobId !== '') {
                usleep(2_500_000);
                $delivery = $this->fetchDeliveryReport($cfg, $jobId);
            }

            return [
                'ok' => $ok,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => $requestUrlMasked,
                'http_status' => $response->status(),
                'gateway_body' => $body,
                'gateway_json' => $json,
                'delivery_report' => $delivery,
                'error' => $ok ? null : ('Gateway ErrorCode=' . ($errorCode !== '' ? $errorCode : 'n/a')),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => $requestUrlMasked,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Poll JMD GetDelivery for a JobId (same host as SendSMS).
     *
     * @param  array<string,string>  $cfg
     * @return array{ok:bool,url:string,http_status:?int,body:?string,json:mixed,error:?string}
     */
    public function fetchDeliveryReport(array $cfg, string $jobId): array
    {
        $base = (string) ($cfg['base_url'] ?? '');
        $url = preg_replace('#/SendSMS/?$#i', '/GetDelivery', $base) ?: $base;
        if (!str_contains(strtolower($url), 'getdelivery')) {
            $url = rtrim(preg_replace('#/api/mt/.*$#i', '/api/mt', $base) ?: $base, '/') . '/GetDelivery';
        }

        try {
            $response = Http::timeout(20)->get($url, [
                'user'     => $cfg['user'] ?? '',
                'password' => $cfg['password'] ?? '',
                'jobid'    => $jobId,
            ]);
            $body = (string) $response->body();

            return [
                'ok' => $response->successful(),
                'url' => $url,
                'http_status' => $response->status(),
                'body' => $body,
                'json' => $response->json(),
                'error' => $response->successful() ? null : 'GetDelivery HTTP ' . $response->status(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'url' => $url,
                'http_status' => null,
                'body' => null,
                'json' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Payment: Rs {amount} for {details}, Transaction ID: {txn}, trailing app hash.
     */
    public function sendPaymentConfirmation(
        string $mobile,
        float|string $amount,
        string $orderNo,
        ?string $transactionId = null
    ): bool {
        $txn = trim((string) ($transactionId ?? $orderNo));

        return $this->send($mobile, self::TYPE_PAYMENT_CONFIRMATION, [
            $this->money($amount),
            $orderNo,
            $txn !== '' ? $txn : $orderNo,
            self::OTP_APP_HASH,
        ]);
    }

    public function sendRenewPlan(string $mobile, string $expiryDate, float|string $amount): bool
    {
        return $this->send($mobile, self::TYPE_RENEW_PLAN, [
            $expiryDate,
            $this->money($amount),
        ]);
    }

    public function sendUpgradePlatform(string $mobile, string $newPlanName, float|string $amount): bool
    {
        return $this->send($mobile, self::TYPE_UPGRADE_PLATFORM, [
            (string) $newPlanName,
            $this->money($amount),
        ]);
    }

    public function sendOrderProcessing(string $mobile, string $orderNo, float|string $amount): bool
    {
        return $this->send($mobile, self::TYPE_ORDER_PROCESSING, [
            $orderNo,
            $this->money($amount),
        ]);
    }

    /** Order confirmation — order no + credit used. */
    public function sendOrderConfirmation(string $mobile, string $orderNo, float|string $creditUsed): bool
    {
        return $this->send($mobile, self::TYPE_ORDER_CONFIRMATION, [
            $orderNo,
            $this->money($creditUsed),
        ]);
    }

    public function sendOrderCancelled(string $mobile, string $orderNo, string $reason = 'Order cancelled'): bool
    {
        $reason = trim($reason) !== '' ? trim($reason) : 'Order cancelled';

        return $this->send($mobile, self::TYPE_ORDER_CANCEL, [
            $orderNo,
            $reason,
        ]);
    }

    public function sendPartnerApproved(string $mobile, string $partnerName): bool
    {
        $name = trim($partnerName) !== '' ? trim($partnerName) : 'Partner';
        if (strlen($name) > 30) {
            $name = substr($name, 0, 30);
        }

        return $this->send($mobile, self::TYPE_PARTNER_APPROVED, [$name]);
    }

    public function sendCreditNote(string $mobile, string $creditNoteNo, float|string $amount, string $orderNo): bool
    {
        return $this->send($mobile, self::TYPE_CREDIT_NOTE, [
            $creditNoteNo,
            $this->money($amount),
            $orderNo,
        ]);
    }

    public function sendAddLicenceActive(
        string $mobile,
        string $orderNo,
        string $planName,
        int|string $licencesAdded,
        float|string $amount
    ): bool {
        return $this->send($mobile, self::TYPE_ADD_LICENCE_ACTIVE, [
            $orderNo,
            $planName,
            (string) $licencesAdded,
            $this->money($amount),
        ]);
    }

    /**
     * Debug/test send for partner-approved SMS (returns gateway diagnostics).
     *
     * @return array{ok:bool,mobile:?string,text:string,template_id:string,settings:array,http_status:?int,gateway_body:?string,gateway_json:mixed,delivery_report:mixed,error:?string}
     */
    public function sendPartnerApprovedDebug(string $mobile, string $partnerName = 'Partner'): array
    {
        $name = trim($partnerName) !== '' ? trim($partnerName) : 'Partner';
        // Keep name short enough that full SMS stays ≤160 chars
        if (strlen($name) > 30) {
            $name = substr($name, 0, 30);
        }

        $text = $this->fillPlaceholders(
            self::FALLBACK_TEMPLATES[self::TYPE_PARTNER_APPROVED],
            [$name]
        );
        $templateId = (string) self::DLT_TEMPLATE_IDS[self::TYPE_PARTNER_APPROVED];
        $cfg = $this->getSmsGatewaySettings();
        $normalized = $this->normalizeIndianMobile($mobile);
        $txRoute = $this->resolveRouteForType(self::TYPE_PARTNER_APPROVED);

        $settingsSafe = [
            'base_url' => $cfg['base_url'] ?? '',
            'user' => $cfg['user'] ?? '',
            'senderid' => $cfg['senderid'] ?? '',
            'channel' => $cfg['channel'] ?? '',
            'dcs' => $cfg['dcs'] ?? '',
            'route' => $txRoute,
            'peid' => $cfg['peid'] ?? '',
            'password_set' => trim((string) ($cfg['password'] ?? '')) !== '',
        ];

        if ($normalized === null) {
            return [
                'ok' => false,
                'mobile' => null,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => 'Invalid mobile number',
            ];
        }

        if (empty($cfg['base_url'])) {
            return [
                'ok' => false,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => 'sms_settings not configured (provider=jmd_sms)',
            ];
        }

        // Exact working Postman GET shape (no PEId / DLTTemplateId — those caused Dropped).
        $query = [
            'user'     => $cfg['user'],
            'password' => $cfg['password'],
            'senderid' => $cfg['senderid'],
            'channel'  => $cfg['channel'],
            'DCS'      => $cfg['dcs'] !== '' ? $cfg['dcs'] : '0',
            'flashsms' => '0',
            'number'   => $normalized,
            'text'     => $text,
            'route'    => $txRoute,
        ];

        $requestUrlMasked = (string) $cfg['base_url'] . '?' . http_build_query(array_merge($query, [
            'password' => '***',
        ]));

        try {
            $response = Http::timeout(20)->get((string) $cfg['base_url'], $query);
            $body = (string) $response->body();
            $json = $response->json();
            $errorCode = is_array($json) ? (string) ($json['ErrorCode'] ?? '') : '';
            $ok = $response->successful() && ($errorCode === '' || $errorCode === '000');
            $jobId = is_array($json) ? (string) ($json['JobId'] ?? '') : '';

            $delivery = null;
            if ($ok && $jobId !== '') {
                usleep(2_500_000);
                $delivery = $this->fetchDeliveryReport($cfg, $jobId);
            }

            return [
                'ok' => $ok,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => $requestUrlMasked,
                'http_status' => $response->status(),
                'gateway_body' => $body,
                'gateway_json' => $json,
                'delivery_report' => $delivery,
                'error' => $ok ? null : ('Gateway ErrorCode=' . ($errorCode !== '' ? $errorCode : 'n/a')),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'mobile' => $normalized,
                'text' => $text,
                'template_id' => $templateId,
                'settings' => $settingsSafe,
                'request_url' => $requestUrlMasked,
                'http_status' => null,
                'gateway_body' => null,
                'gateway_json' => null,
                'delivery_report' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send "plan renewed" SMS to user.
     *
     * @param string $mobile User's mobile number
     * @param string $subscription_end_date Plan validity end date (format as needed)
     * @param float|string $amount Paid amount
     */
    public function sendPlanRenewed(string $mobile, string $subscription_end_date, float|string $amount): bool
    {
        $normalized = $this->normalizeIndianMobile($mobile);
        if ($normalized === null) {
            Log::warning('SmsService: invalid mobile number', [
                'mobile' => $mobile,
                'type' => self::TYPE_RENEW_PLAN
            ]);
            return false;
        }

        $msg = "Dear Customer, your plan has been successfully renewed on Tizzy Group. Valid till {$subscription_end_date}. Amount paid: Rs "
            . $this->money($amount) . '. Thank you. - Tizzy Group';

        return $this->dispatchToGateway(
            $normalized,
            $msg,
            self::DLT_TEMPLATE_RENEW,
            self::TYPE_RENEW_PLAN
        );
    }

    /* ====================================================================
     * Internals
     * ================================================================== */

    /**
     * Replace each `{#var#}` placeholder, in order, with the supplied values.
     * Extra placeholders without a matching value are left as-is so that
     * truncation issues are obvious during testing.
     *
     * @param array<int,scalar|null> $values
     */
    private function fillPlaceholders(string $template, array $values): string
    {
        $i = 0;
        return preg_replace_callback('/\{#var#\}/', function () use ($values, &$i) {
            $val = $values[$i] ?? null;
            $i++;
            return $val === null ? '{#var#}' : (string) $val;
        }, $template) ?? $template;
    }

    /**
     * Always use portal-approved bodies from FALLBACK_TEMPLATES.
     * Never read sms_templates / sms_settings.template_id.
     */
    private function resolveTemplateBody(string $type): string
    {
        return self::FALLBACK_TEMPLATES[$type] ?? '';
    }

    /**
     * Push the prepared text to the JMD SMS gateway using the saved
     * sms_settings row (same row OTP code reads from).
     */
    private function sanitizeSmsText(string $text): string
    {
        return trim($text);
    }

    private function dispatchToGateway(string $number, string $text, string $templateId, string $type): bool
    {
        $cfg = $this->getSmsGatewaySettings();
        if (empty($cfg['base_url'])) {
            Log::warning('SmsService: sms_settings not configured', ['type' => $type]);
            return false;
        }

        $text = $this->sanitizeSmsText($text);

        // Match working Postman GET (route=07, no PEId/DLT — those caused Dropped in panel).
        $query = [
            'user'     => $cfg['user'],
            'password' => $cfg['password'],
            'senderid' => $cfg['senderid'],
            'channel'  => $cfg['channel'],
            'DCS'      => $cfg['dcs'] !== '' ? $cfg['dcs'] : '0',
            'flashsms' => '0',
            'number'   => $number,
            'text'     => $text,
            'route'    => $this->resolveRouteForType($type),
        ];

        try {
            Log::info('SmsService: dispatching SMS', [
                'type' => $type,
                'number' => $number,
                'route' => $query['route'],
                'dlt_template_id' => $templateId,
                'text' => $text,
            ]);

            $response = Http::timeout(15)->get((string) $cfg['base_url'], $query);
            $body = (string) $response->body();
            $payload = $response->json();

            if (!$response->successful()) {
                Log::warning('SmsService: gateway HTTP error', [
                    'status' => $response->status(),
                    'body'   => $body,
                    'type'   => $type,
                    'number' => $number,
                ]);
                return false;
            }

            // Only trust ErrorCode when present. Do NOT str_contains("error") on body —
            // successful JSON always contains keys like "ErrorCode" / "ErrorMessage".
            if (is_array($payload) && array_key_exists('ErrorCode', $payload)) {
                if ((string) $payload['ErrorCode'] !== '000') {
                    Log::warning('SmsService: gateway business error', [
                        'response' => $payload,
                        'type'     => $type,
                        'number'   => $number,
                        'text'     => $text,
                    ]);
                    return false;
                }

                Log::info('SmsService: SMS accepted by gateway', [
                    'type' => $type,
                    'number' => $number,
                    'body' => $body,
                ]);

                return true;
            }

            Log::info('SmsService: SMS gateway HTTP OK (no ErrorCode field)', [
                'type' => $type,
                'number' => $number,
                'body' => $body,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('SmsService: dispatch exception', [
                'message' => $e->getMessage(),
                'type'    => $type,
                'number'  => $number,
            ]);
            return false;
        }
    }

    /**
     * @return array{base_url:string,user:string,password:string,senderid:string,channel:string,dcs:string,flashsms:string,route:string,peid:string}
     */
    private function getSmsGatewaySettings(): array
    {
        try {
            $row = SmsObject::query()
                ->where('provider', 'jmd_sms')
                ->orderByDesc('id')
                ->first();
        } catch (\Throwable $e) {
            Log::warning('SmsService: sms_settings fetch failed', [
                'error' => $e->getMessage(),
            ]);
            return [];
        }

        if (!$row) {
            return [];
        }

        return [
            'base_url' => (string) ($row->base_url ?? ''),
            'user'     => (string) ($row->user ?? ''),
            'password' => (string) ($row->password ?? ''),
            'senderid' => (string) ($row->senderid ?? $row->sender_id ?? ''),
            'channel'  => (string) ($row->channel ?? ''),
            'dcs'      => (string) ($row->dcs ?? ''),
            'flashsms' => (string) ($row->flashsms ?? ''),
            // Stored for reference; actual send uses resolveRouteForType()
            'route'    => (string) ($row->route ?? '1'),
            'peid'     => (string) ($row->peid ?? $row->PEId ?? ''),
        ];
    }

    /**
     * Normalise common Indian mobile inputs to the `91XXXXXXXXXX` format
     * that JMD's SendSMS endpoint expects.
     */
    private function normalizeIndianMobile(string $mobile): ?string
    {
        $digits = preg_replace('/\D+/', '', $mobile);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        if (strlen($digits) >= 11 && strlen($digits) <= 15) {
            return $digits;
        }
        return null;
    }

    private function money(float|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}