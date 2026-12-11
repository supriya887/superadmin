<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\UserOtpMail;
use App\Models\B2cUser;
use App\Models\B2cVerification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PersonalAccessToken;
use App\Models\Plan;
use App\Models\Promocode;
use App\Models\PvSetting;
use App\Services\SmsService;
use App\Support\OrderPrefixResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class B2cAuthController extends Controller
{
    private const DURATION_MONTHS = 12;
    private const GST_RATE = 0.18; // 18% Standard GST

    public function register(Request $request): JsonResponse
    {
        // 1. Normalize aliases and optional inputs
        if (!$request->filled('company_name') && $request->filled('companyname')) {
            $request->merge(['company_name' => $request->input('companyname')]);
        }
        if (!$request->filled('pincode') && $request->filled('postcode')) {
            $request->merge(['pincode' => $request->input('postcode')]);
        }

        $natureOfBusiness = $request->input('nature_of_business');
        if (is_array($natureOfBusiness)) {
            $natureOfBusiness = implode(', ', array_filter(array_map(static function ($item) {
                return trim((string) $item);
            }, $natureOfBusiness)));
            $request->merge(['nature_of_business' => $natureOfBusiness]);
        }

        $email = strtolower(trim((string) $request->input('email', '')));
        $mobile = $this->normalizeB2cMobile((string) $request->input('mobile', ''));
        $gstin = strtoupper(trim((string) $request->input('gstin', '')));
        
        $request->merge([
            'email' => $email,
            'mobile' => $mobile !== '' ? $mobile : null,
            'gstin' => $gstin !== '' ? $gstin : null,
        ]);

        $resolution = $this->resolveIncompleteB2cRegistration($email, $mobile);
        if ($resolution['error'] !== null) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => $resolution['error'],
                'data' => null,
            ], 422);
        }

        /** @var B2cUser|null $existingUser */
        $existingUser = $resolution['user'];
        $ignoreUserId = $existingUser?->id;

        // 3. Validation
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:150',
            'email' => [
                'required',
                'email',
                'max:191',
                Rule::unique('pgsql_customer.b2c_users', 'email')
                    ->ignore($ignoreUserId),
            ],
            'mobile' => [
                'required',
                'string',
                'max:20',
                Rule::unique('pgsql_customer.b2c_users', 'mobile')
                    ->ignore($ignoreUserId),
            ],
            'gstin' => [
                'nullable',
                'string',
                'size:15',
                'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/',
                Rule::unique('pgsql_customer.b2c_users', 'gstin')
                    ->ignore($ignoreUserId),
            ],
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string',
            'legal_name' => 'nullable|string|max:255',
            'trade_name' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'pincode' => 'nullable|string|max:20',
            'state' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'pan_no' => 'nullable|string|max:10',
            'nature_of_business' => 'nullable|string',
            'gst_status' => 'nullable|string|max:50',
            'constitution' => 'nullable|string|max:100',
            'terms_and_conditions' => 'required|accepted',
        ], [
            'email.unique' => 'This email is already registered.',
            'mobile.unique' => 'This mobile number is already registered.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => $validator->errors()->first(),
                'email' => $validator->errors()->first('email'),
                'mobile' => $validator->errors()->first('mobile'),
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::connection('pgsql_customer')->beginTransaction();

            $payload = [
                'name' => $request->name,
                'email' => $email,
                'mobile' => $mobile,
                'gstin' => $gstin !== '' ? $gstin : null,
                'pan_no' => $request->input('pan_no'),
                'company_name' => $request->company_name,
                'company_address' => $request->company_address,
                'legal_name' => $request->input('legal_name', $request->company_name),
                'trade_name' => $request->input('trade_name', $request->company_name),
                'address' => $request->input('address', $request->company_address),
                'country' => $request->input('country', 'India'),
                'state' => $request->input('state'),
                'city' => $request->input('city'),
                'pincode' => $request->input('pincode'),
                'gst_status' => $request->input('gst_status'),
                'constitution' => $request->input('constitution'),
                'nature_of_business' => $natureOfBusiness,
                'email_verified' => false,
                'status' => 0, // 0 = Pending/Unverified
            ];

            $registrationResumed = false;

            if ($existingUser) {
                $existingUser->update($payload);
                $b2cUser = $existingUser->fresh();
                $registrationResumed = true;

                // Delete old unverified OTPs for this user
                B2cVerification::where('b2c_user_id', $b2cUser->id)
                    ->where('type', 'verify_email')
                    ->delete();
            } else {
                $b2cUser = B2cUser::create($payload);
            }

            // Generate and send OTP
            $this->createAndSendOtp($b2cUser, 'verify_email', 10);

            DB::connection('pgsql_customer')->commit();

            return response()->json([
                'success' => true,
                'error' => false,
                'message' => $registrationResumed
                    ? 'Registration details updated. Verification OTP sent to your email and mobile.'
                    : 'Registration initiated successfully. Verification OTP sent to your email and mobile.',
                'registration_resumed' => $registrationResumed,
                'data' => [
                    'id' => $b2cUser->id,
                    'name' => $b2cUser->name,
                    'email' => $b2cUser->email,
                    'mobile' => $b2cUser->mobile,
                ],
            ], $registrationResumed ? 200 : 201);

        } catch (\Throwable $e) {
            DB::connection('pgsql_customer')->rollBack();
            Log::error('B2C Registration error', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'Registration failed: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $mobile = $this->normalizeB2cMobile((string) $request->input('mobile', ''));

        if ($email === '' && $mobile === '') {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'Email or mobile is required.',
                'data' => null,
            ], 422);
        }

        $user = $email !== ''
            ? $this->findB2cUserByEmail($email)
            : $this->findB2cUserByMobile($mobile);

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'B2C account not found. Please register first.',
                'data' => null,
            ], 404);
        }

        if (!(bool) $user->email_verified) {
            $this->createAndSendOtp($user, 'verify_email', 10);

            return response()->json([
                'success' => true,
                'error' => false,
                'message' => 'Account not verified. OTP sent to your email and mobile.',
                'data' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'type' => PersonalAccessToken::TYPE_B2C,
                    'otp_type' => 'verify_email',
                ],
            ]);
        }

        $this->createAndSendOtp($user, 'login', 10);

        return response()->json([
            'success' => true,
            'error' => false,
            'message' => 'OTP sent to your email and mobile. Verify to login.',
            'data' => [
                'id' => $user->id,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'type' => PersonalAccessToken::TYPE_B2C,
                'otp_type' => 'login',
            ],
        ]);
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $mobile = $this->normalizeB2cMobile((string) $request->input('mobile', ''));
        $type = strtolower(trim((string) $request->input('type', '')));

        $user = $email !== ''
            ? $this->findB2cUserByEmail($email)
            : ($mobile !== '' ? $this->findB2cUserByMobile($mobile) : null);

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'B2C account not found.',
                'data' => null,
            ], 404);
        }

        if ($type === '') {
            $type = (bool) $user->email_verified ? 'login' : 'verify_email';
        }

        if (!in_array($type, ['login', 'verify_email'], true)) {
            $type = 'login';
        }

        $this->createAndSendOtp($user, $type, 10);

        return response()->json([
            'success' => true,
            'error' => false,
            'message' => 'OTP resent to your email and mobile.',
            'data' => [
                'id' => $user->id,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'type' => PersonalAccessToken::TYPE_B2C,
                'otp_type' => $type,
            ],
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $rules = [
            'otp' => 'required|digits:6',
        ];
        if ($request->filled('mobile')) {
            $rules['mobile'] = ['required', 'string'];
        } else {
            $rules['email'] = ['required', 'email'];
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
                'data' => null,
            ], 422);
        }

        $email = strtolower(trim((string) $request->input('email', '')));
        $mobile = $this->normalizeB2cMobile((string) $request->input('mobile', ''));
        $user = $email !== ''
            ? $this->findB2cUserByEmail($email)
            : $this->findB2cUserByMobile($mobile);

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'B2C account not found.',
                'data' => null,
            ], 404);
        }

        $otpRecord = B2cVerification::query()
            ->where('b2c_user_id', $user->id)
            ->where('otp', (string) $request->input('otp'))
            ->where('verified', false)
            ->where('expires_at', '>', now())
            ->whereIn('type', ['login', 'verify_email'])
            ->latest('id')
            ->first();

        if (!$otpRecord) {
            return response()->json([
                'success' => false,
                'error' => true,
                'message' => 'Invalid or expired OTP.',
                'data' => null,
            ], 400);
        }

        $otpRecord->update(['verified' => true]);

        if ($otpRecord->type === 'verify_email' || !(bool) $user->email_verified) {
            $user->email_verified = true;
            $user->status = 1;
            $user->save();
        }

        $tokenPayload = $this->issueB2cToken($user);

        return response()->json([
            'success' => true,
            'error' => false,
            'message' => $otpRecord->type === 'verify_email'
                ? 'Email verified. B2C login successful.'
                : 'B2C login successful.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'type' => PersonalAccessToken::TYPE_B2C,
                'token' => $tokenPayload['token'],
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * @return array{token: string, token_id: int}
     */
    private function issueB2cToken(B2cUser $user): array
    {
        $user->tokens()->delete();
        $newAccessToken = $user->createToken('b2c');
        PersonalAccessToken::stampLoginType($newAccessToken->accessToken, PersonalAccessToken::TYPE_B2C);

        $tokenId = (int) ($newAccessToken->accessToken->id ?? 0);
        if (
            $tokenId > 0
            && Schema::connection($user->getConnectionName())->hasColumn($user->getTable(), 'current_session_token')
        ) {
            $user->forceFill(['current_session_token' => 'api:' . $tokenId])->save();
        }

        return [
            'token' => $newAccessToken->plainTextToken,
            'token_id' => $tokenId,
        ];
    }

    /**
     * Generate OTP, persist to b2c_verifications, and send via email/SMS.
     */
    private function createAndSendOtp(
        B2cUser $user,
        string $type,
        int $ttlMinutes
    ): void {
        B2cVerification::query()
            ->where('b2c_user_id', $user->id)
            ->where('type', $type)
            ->where('verified', false)
            ->delete();

        $otp = random_int(100000, 999999);

        B2cVerification::create([
            'b2c_user_id' => $user->id,
            'email' => $user->email,
            'otp' => (string) $otp,
            'type' => $type,
            'expires_at' => now()->addMinutes($ttlMinutes),
            'verified' => false,
        ]);

        $mailTo = trim((string) $user->email);
        $smsTo = trim((string) ($user->mobile ?? ''));

        if ($mailTo !== '') {
            try {
                Mail::to($mailTo)->send(new UserOtpMail(
                    $otp,
                    (string) ($user->name ?: 'Customer'),
                    $ttlMinutes,
                    $type === 'verify_email' ? 'verify email' : 'sign in'
                ));
            } catch (\Throwable $e) {
                Log::error('Failed to send B2C OTP email', [
                    'email' => $mailTo,
                    'b2c_user_id' => $user->id,
                    'type' => $type,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($smsTo !== '') {
            $this->sendOtpSms($smsTo, (string) $otp, $ttlMinutes, $type);
        }
    }

    /**
     * @return array{user: ?B2cUser, error: ?string}
     */
    private function resolveIncompleteB2cRegistration(string $email, string $mobile): array
    {
        $byEmail = $email !== '' ? $this->findB2cUserByEmail($email) : null;
        $byMobile = $mobile !== '' ? $this->findB2cUserByMobile($mobile) : null;

        if ($byEmail && $this->isVerifiedB2cUser($byEmail)) {
            return ['user' => null, 'error' => 'This email is already registered and verified. Please log in.'];
        }

        if ($byMobile && $this->isVerifiedB2cUser($byMobile)) {
            return ['user' => null, 'error' => 'This mobile number is already registered and verified. Please log in.'];
        }

        if ($byEmail && $byMobile && (int) $byEmail->id !== (int) $byMobile->id) {
            return ['user' => null, 'error' => 'Email and mobile belong to different accounts. Use the same details or log in.'];
        }

        $candidate = $byEmail ?: $byMobile;
        if (!$candidate) {
            return ['user' => null, 'error' => null];
        }

        $candidateEmail = strtolower(trim((string) ($candidate->email ?? '')));
        $candidateMobile = $this->normalizeB2cMobile((string) ($candidate->mobile ?? ''));
        $emailOk = $candidateEmail === '' || $candidateEmail === $email;
        $mobileOk = $candidateMobile === '' || $candidateMobile === $mobile;

        if (!$emailOk || !$mobileOk) {
            return ['user' => null, 'error' => 'Email and mobile must match the pending registration.'];
        }

        return ['user' => $candidate, 'error' => null];
    }

    private function isVerifiedB2cUser(B2cUser $user): bool
    {
        return (bool) $user->email_verified || (int) ($user->status ?? 0) === 1;
    }

    private function findB2cUserByEmail(string $email): ?B2cUser
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        return B2cUser::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();
    }

    private function findB2cUserByMobile(string $mobile): ?B2cUser
    {
        $mobile = $this->normalizeB2cMobile($mobile);
        if ($mobile === '') {
            return null;
        }

        return B2cUser::query()
            ->whereRaw("RIGHT(REGEXP_REPLACE(COALESCE(mobile, ''), '[^0-9]', '', 'g'), 10) = ?", [$mobile])
            ->first();
    }

    private function normalizeB2cMobile(string $mobile): string
    {
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return $digits;
    }

    private function sendOtpSms(string $mobile, string $otp, int $ttlMinutes, string $type): void
    {
        $mobile = trim($mobile);
        if ($mobile === '') {
            return;
        }

        $minutes = $ttlMinutes > 0 ? $ttlMinutes : 10;
        $sent = app(SmsService::class)->sendOtpRegistration($mobile, $otp, $minutes);

        if (!$sent) {
            Log::warning('B2C OTP SMS sending failed.', [
                'number' => $mobile,
                'b2c_type' => $type,
            ]);
        }
    }

    /**
     * GET /api/v1/b2c/plans/{slug} or /api/v1/b2c/cart/plan/{slug}
     */
    public function getPlanDetails(Request $request, string $slug = ''): JsonResponse
    {
        $planSlug = trim((string) ($slug !== '' ? $slug : $request->route('slug', $request->input('slug', ''))));

        $basePlan = Plan::query()
            ->where(function ($q) use ($planSlug) {
                $q->where('slug', $planSlug)
                    ->orWhere('id', is_numeric($planSlug) ? (int) $planSlug : 0);
            })
            ->where('is_active', 1)
            ->first();

        if (!$basePlan) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'Plan not found.',
            ], 404);
        }

        // Fetch duration variants
        $variants = Plan::query()
            ->where('name', $basePlan->name)
            ->where('is_active', 1)
            ->select([
                'id',
                'name',
                'slug',
                'billing_cycle',
                'price',
                'actual_price',
                'discount_percentage',
                'storage',
                'customer_limit',
            ])
            ->orderBy('id', 'asc')
            ->get();

        if ($variants->isEmpty()) {
            $variants = collect([$basePlan]);
        }

        $durations = $variants->map(static function ($p) {
            $cycle = (string) ($p->billing_cycle ?: '12 Month');
            return [
                'plan_id'             => (int) $p->id,
                'duration'            => $cycle,
                'duration_label'      => $cycle,
                'price'               => round((float) $p->price, 2),
                'actual_price'        => round((float) ($p->actual_price ?? $p->price), 2),
                'discount_percentage' => (float) ($p->discount_percentage ?? 0),
                'storage'             => (string) ($p->storage ?? '1 TB'),
            ];
        })->values();

        // Default to 12 Month variant
        $defaultVariant = $variants->first(static fn($v) => stripos($v->billing_cycle ?? '', '12') !== false) ?? $basePlan;
        $defaultQuantity = max(1, (int) ($defaultVariant->customer_limit ?: 1));
        $defaultUnitPrice = round((float) $defaultVariant->price, 2);
        $defaultSubtotal = round($defaultUnitPrice * $defaultQuantity, 2);

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'data'    => [
                'plan_id'          => (int) $defaultVariant->id,
                'name'             => (string) $basePlan->name,
                'slug'             => (string) $basePlan->slug,
                'storage'          => (string) ($basePlan->storage ?? '1 TB'),
                'default_duration' => (string) ($defaultVariant->billing_cycle ?: '12 Month'),
                'default_quantity' => $defaultQuantity,
                'price'            => $defaultUnitPrice,
                'durations'        => $durations,
                'order_summary'    => [
                    'item_name'       => (string) $basePlan->name,
                    'storage'         => (string) ($basePlan->storage ?? '1 TB'),
                    'duration'        => (string) ($defaultVariant->billing_cycle ?: '12 Month'),
                    'quantity'        => $defaultQuantity,
                    'quantity_label'  => "- {$defaultQuantity} Mailbox",
                    'unit_price'      => $defaultUnitPrice,
                    'subtotal'        => $defaultSubtotal,
                    'tax_note'        => 'GST calculated at checkout',
                    'guarantee_badge' => '30 days money back guarantee',
                    'currency'        => 'INR',
                    'currency_symbol' => '₹',
                ],
            ],
        ], 200);
    }

    /**
     * Alias for getPlanDetails
     */
    public function slugCheck(Request $request, string $slug = ''): JsonResponse
    {
        return $this->getPlanDetails($request, $slug);
    }

    /**
     * POST /api/v1/b2c/checkout/calculate or /api/v1/b2c/cart/calculate
     * Recalculates Order Summary for 1 Plan (Strictly 12 Months)
     */
    /**
     * POST /api/v1/b2c/checkout/calculate or /api/v1/b2c/cart/calculate
     * Recalculates Order Summary strictly using plan_id and quantity (12 Months duration)
     */
    public function calculateSummary(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'plan_id'  => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $planId   = (int) $request->input('plan_id');
        $quantity = (int) $request->input('quantity', 1);

        // 1. Fetch the selected plan
        $plan = Plan::query()->find($planId);
        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'Selected plan not found.',
            ], 404);
        }

        // 2. Base price calculation (strictly for 12 months)
        $annualPricePerUnit = (float) ($plan->annual_price ?? $plan->price ?? 0);
        $subtotal = round($annualPricePerUnit * $quantity, 2);

        // 3. Tax calculation (Standard 18% GST: 9% CGST + 9% SGST)
        $taxableAmount = $subtotal;
        $cgstAmount    = round($taxableAmount * 0.09, 2);
        $sgstAmount    = round($taxableAmount * 0.09, 2);
        $totalTax      = round($cgstAmount + $sgstAmount, 2);
        $totalPayable  = round($taxableAmount + $totalTax, 2);

        return response()->json([
            'success' => true,
            'message' => 'Summary calculated successfully.',
            'data'    => [
                'plan' => [
                    'id'                  => $plan->id,
                    'name'                => $plan->name,
                    'billing_period'      => '12 Months',
                    'duration_months'     => self::DURATION_MONTHS,
                    'quantity'            => $quantity,
                    'unit_price_per_year' => $annualPricePerUnit,
                    'total_price'         => $subtotal,
                ],
                'pricing_summary' => [
                    'subtotal'       => $subtotal,
                    'taxable_amount' => $taxableAmount,
                    'tax_breakdown'  => [
                        'cgst_amount' => $cgstAmount,
                        'sgst_amount' => $sgstAmount,
                        'igst_amount' => 0.00,
                        'total_tax'   => $totalTax,
                    ],
                    'total_amount'   => $totalPayable,
                    'currency'       => 'INR',
                ],
            ],
        ]);
    }

    /**
     * Generate sequential order identifier and serial number
     * @return array{order_no:string,sr_no:int}
     */
    private function nextOrderIdentifiers(?string $orderCategory = 'new'): array
    {
        $latestOrder = Order::on('pgsql_billing')
            ->select('sr_no')
            ->orderByDesc('sr_no')
            ->lockForUpdate()
            ->first();

        $nextSrNo = $latestOrder ? ((int) $latestOrder->sr_no + 1) : 1;
        $prefix = OrderPrefixResolver::resolve($orderCategory);
        $orderNo = $prefix . str_pad((string) $nextSrNo, 5, '0', STR_PAD_LEFT);

        while (Order::on('pgsql_billing')->where('order_no', $orderNo)->exists()) {
            $nextSrNo++;
            $orderNo = $prefix . str_pad((string) $nextSrNo, 5, '0', STR_PAD_LEFT);
        }

        return ['order_no' => $orderNo, 'sr_no' => $nextSrNo];
    }

    /**
     * POST /api/v1/b2c/checkout/b2c-order or /api/v1/b2c/checkout/initiate
     */
    public function processB2cCheckout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id'         => ['required', 'integer'],
            'domain_name'     => ['required', 'string', 'max:255'],
            'quantity'        => ['required', 'integer', 'min:1'],
            'duration'        => ['nullable', 'string', 'max:50'],
            'full_name'       => ['required', 'string', 'max:150'],
            'email'           => ['required', 'email', 'max:150'],
            'phone_number'    => ['required', 'string', 'max:20'],
            'add_company'     => ['nullable', 'boolean'],
            'gstin'           => ['nullable', 'required_if:add_company,true', 'string', 'max:15'],
            'company_name'    => ['nullable', 'required_if:add_company,true', 'string', 'max:255'],
            'company_address' => ['nullable', 'required_if:add_company,true', 'string'],
            'promo_code'      => ['nullable', 'string', 'max:50'],
        ]);

        $plan = Plan::query()->where('is_active', 1)->find((int) $validated['plan_id']);
        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'Selected plan not found or inactive.',
            ], 404);
        }

        $hasCompany     = !empty($validated['add_company']);
        $gstin          = $hasCompany ? strtoupper(trim((string) $validated['gstin'])) : null;
        $companyName    = $hasCompany ? trim((string) $validated['company_name']) : null;
        $companyAddress = $hasCompany ? trim((string) $validated['company_address']) : null;

        try {
            $user = B2cUser::query()->where('email', strtolower(trim($validated['email'])))->first();

            $userData = [
                'name'            => trim($validated['full_name']),
                'mobile'          => trim($validated['phone_number']),
                'gstin'           => $gstin,
                'company_name'    => $companyName,
                'company_address' => $companyAddress,
                'status'          => 1,
            ];

            if ($user) {
                $user->update(array_filter($userData, static fn($v) => !is_null($v)));
            } else {
                $userData['email'] = strtolower(trim($validated['email']));
                $user = B2cUser::query()->create($userData);
            }
        } catch (\Throwable $e) {
            Log::error('b2c_user_creation_failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to process user profile. ' . $e->getMessage(),
            ], 500);
        }

        $quantity       = max(1, (int) $validated['quantity']);
        $unitPrice      = round((float) $plan->price, 2);
        $subtotal       = round($unitPrice * $quantity, 2);
        $discountAmount = 0.00;

        $promoCode = strtoupper(trim((string) ($validated['promo_code'] ?? '')));
        if ($promoCode !== '') {
            $promo = Promocode::query()
                ->whereRaw('UPPER(TRIM(code)) = ?', [$promoCode])
                ->where('status', 1)
                ->first();
            if ($promo) {
                $discountPercent = (float) ($promo->discount_percent ?? $promo->discount ?? 0);
                if ($discountPercent > 0) {
                    $discountAmount = round(($subtotal * $discountPercent) / 100, 2);
                }
            }
        }

        $taxableAmount = max(0, round($subtotal - $discountAmount, 2));
        $applyGst      = true;
        $gstRate       = 18.00;
        $gstAmount     = round(($taxableAmount * $gstRate) / 100, 2);
        $totalAmount   = round($taxableAmount + $gstAmount, 2);

        $durationLabel = !empty($validated['duration']) ? $validated['duration'] : ($plan->billing_cycle ?? '12 Month');
        $startDate     = Carbon::now()->startOfDay()->toDateString();
        $months        = preg_match('/\d+/', $durationLabel, $m) ? (int) $m[0] : 12;
        $endDate       = Carbon::parse($startDate)->addMonths($months)->toDateString();

        try {
            $order = DB::connection('pgsql_billing')->transaction(function () use (
                $validated, $user, $plan, $unitPrice, $quantity, $durationLabel,
                $subtotal, $discountAmount, $applyGst, $gstRate, $gstAmount, 
                $totalAmount, $startDate, $endDate
            ) {
                $identifiers = $this->nextOrderIdentifiers();

                $order = Order::query()->create([
                    'order_no'                => $identifiers['order_no'],
                    'sr_no'                   => $identifiers['sr_no'],
                    'user_id'                 => $user->id,
                    'partner_id'              => null,
                    'plan_id'                 => $plan->id,
                    'domain_name'             => strtolower(trim($validated['domain_name'])),
                    'price'                   => $unitPrice,
                    'quantity'                => $quantity,
                    'duration'                => $durationLabel,
                    'subtotal'                => $subtotal,
                    'discount_amount'         => $discountAmount,
                    'promo_code'              => $validated['promo_code'] ?? null,
                    'apply_gst'               => $applyGst ? 1 : 0,
                    'gst_rate'                => $gstRate,
                    'gst_amount'              => $gstAmount,
                    'tax_amount'              => $gstAmount,
                    'total_amount'            => $totalAmount,
                    'subscription_start_date' => $startDate,
                    'subscription_end_date'   => $endDate,
                    'renewal_at'              => $endDate,
                    'status'                  => 'in_cart',
                    'order_type'              => 'b2c',
                    'order_category'          => 'domain_email',
                    'order_note'              => "Direct B2C Checkout: {$validated['full_name']} ({$validated['phone_number']})",
                ]);

                $orderItem = OrderItem::query()->create([
                    'order_id'                => $order->id,
                    'plan_id'                 => $plan->id,
                    'item_name'               => (string) ($plan->name ?? 'Plan'),
                    'quantity'                => $quantity,
                    'unit_price'              => $unitPrice,
                    'discount_amount'         => $discountAmount,
                    'tax_rate'                => $gstRate,
                    'tax_amount'              => $gstAmount,
                    'total_amount'            => $totalAmount,
                    'subscription_start_date' => $startDate,
                    'subscription_end_date'   => $endDate,
                ]);

                $orderItem->subscription_id = 'SUB-' . str_pad((string) $orderItem->id, 6, '0', STR_PAD_LEFT);
                $orderItem->save();

                return $order;
            });

            // Initiate Razorpay Order
            $razorpayOrder = null;
            $razorpayKey = '';
            $razorpayAmountPaise = (int) round($totalAmount * 100);

            try {
                $candidates = class_exists(PvSetting::class) && method_exists(PvSetting::class, 'razorpayCredentialCandidates')
                    ? PvSetting::razorpayCredentialCandidates()
                    : [[config('services.razorpay.key', env('RAZORPAY_KEY', '')), config('services.razorpay.secret', env('RAZORPAY_SECRET', ''))]];

                foreach ($candidates as [$tryKey, $trySecret]) {
                    if (empty($tryKey) || empty($trySecret)) {
                        continue;
                    }

                    $rzpResponse = Http::withBasicAuth($tryKey, $trySecret)
                        ->post('https://api.razorpay.com/v1/orders', [
                            'amount'   => $razorpayAmountPaise,
                            'currency' => 'INR',
                            'receipt'  => (string) $order->order_no,
                            'notes'    => [
                                'order_id'    => (string) $order->id,
                                'order_no'    => (string) $order->order_no,
                                'domain_name' => (string) $order->domain_name,
                                'email'       => (string) $user->email,
                            ],
                        ]);

                    if ($rzpResponse->successful()) {
                        $razorpayKey = $tryKey;
                        $razorpayOrder = $rzpResponse->json();
                        break;
                    }

                    Log::warning('b2c_razorpay_order_attempt_failed', [
                        'order_id' => $order->id,
                        'key'      => substr($tryKey, 0, 12),
                        'status'   => $rzpResponse->status(),
                        'body'     => $rzpResponse->json(),
                    ]);
                }

                if ($razorpayOrder && !empty($razorpayOrder['id'])) {
                    $order->update([
                        'razorpay_order_id' => $razorpayOrder['id'],
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('b2c_razorpay_order_exception', [
                    'order_id' => $order->id,
                    'error'    => $e->getMessage(),
                ]);
            }

        } catch (\Throwable $e) {
            Log::error('b2c_order_creation_failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create order. ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'status'  => 'in_cart',
            'message' => 'Order created in cart. Proceed with Razorpay payment.',
            'data'    => [
                'order_id'     => $order->id,
                'order_no'     => $order->order_no,
                'user_id'      => $user->id,
                'domain_name'  => $order->domain_name,
                'company_name' => $user->company_name,
                'gstin'        => $user->gstin,
                'subtotal'     => (float) $order->subtotal,
                'gst_amount'   => (float) $order->gst_amount,
                'total_amount' => (float) $order->total_amount,
                'status'       => 'in_cart',
                'razorpay'     => [
                    'key'         => $razorpayKey,
                    'order_id'    => $razorpayOrder['id'] ?? null,
                    'amount'      => $razorpayAmountPaise,
                    'currency'    => 'INR',
                    'name'        => 'Tizzy Cloud',
                    'description' => "Payment for {$order->domain_name} ({$durationLabel})",
                    'prefill'     => [
                        'name'    => $user->name,
                        'email'   => $user->email,
                        'contact' => $user->mobile,
                    ],
                    'notes'       => [
                        'order_id' => (string) $order->id,
                        'order_no' => (string) $order->order_no,
                    ],
                ],
            ]
        ], 201);
    }

    /**
     * POST /api/v1/b2c/checkout/verify-payment
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id'            => ['required', 'integer'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_order_id'   => ['required', 'string'],
            'razorpay_signature'  => ['required', 'string'],
        ]);

        $order = Order::query()->find($validated['order_id']);
        if (!$order) {
            return response()->json([
                'success' => false,
                'status'  => 'in_cart',
                'message' => 'Order not found.',
            ], 404);
        }

        $razorpayOrderId   = trim($validated['razorpay_order_id']);
        $razorpayPaymentId = trim($validated['razorpay_payment_id']);
        $razorpaySignature = trim($validated['razorpay_signature']);

        $candidates = class_exists(PvSetting::class) && method_exists(PvSetting::class, 'razorpayCredentialCandidates')
            ? PvSetting::razorpayCredentialCandidates()
            : [[config('services.razorpay.key', env('RAZORPAY_KEY', '')), config('services.razorpay.secret', env('RAZORPAY_SECRET', ''))]];

        $signatureVerified = false;

        foreach ($candidates as [$tryKey, $trySecret]) {
            if (empty($trySecret)) {
                continue;
            }

            $expectedSignature = hash_hmac(
                'sha256',
                $razorpayOrderId . '|' . $razorpayPaymentId,
                $trySecret
            );

            if (hash_equals($expectedSignature, $razorpaySignature)) {
                $signatureVerified = true;
                break;
            }
        }

        if ($signatureVerified) {
            $order->update([
                'status'              => 'processing',
                'razorpay_order_id'   => $razorpayOrderId,
                'razorpay_payment_id' => $razorpayPaymentId,
                'razorpay_signature'  => $razorpaySignature,
                'payment_method'      => 'razorpay',
            ]);

            return response()->json([
                'success' => true,
                'status'  => 'processing',
                'message' => 'Payment successful. Order is now processing.',
                'data'    => [
                    'order_id'            => $order->id,
                    'order_no'            => $order->order_no,
                    'domain_name'         => $order->domain_name,
                    'status'              => 'processing',
                    'razorpay_payment_id' => $razorpayPaymentId,
                    'total_amount'        => (float) $order->total_amount,
                ],
            ], 200);
        }

        $order->update([
            'status' => 'in_cart',
        ]);

        return response()->json([
            'success' => false,
            'status'  => 'in_cart',
            'message' => 'Payment verification failed. Your order remains saved in your cart.',
            'data'    => [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'status'   => 'in_cart',
            ],
        ], 422);
    }

    public function paymentFailed(Request $request): JsonResponse
    {
        $orderId = (int) $request->input('order_id');
        $order = Order::query()->find($orderId);

        if ($order) {
            $order->update(['status' => 'in_cart']);
        }

        return response()->json([
            'success' => true,
            'status'  => 'in_cart',
            'message' => 'Payment was cancelled or failed. Your item is saved in your cart.',
            'data'    => [
                'order_id' => $order?->id,
                'order_no' => $order?->order_no,
                'status'   => 'in_cart',
            ],
        ], 200);
    }

    /**
     * GET /api/v1/b2c/cart
     */
    public function getCart(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', $request->query('email', ''))));
        $userId = (int) $request->input('user_id', $request->query('user_id', 0));

        $query = Order::query()
            ->with(['orderItems'])
            ->where('order_type', 'b2c')
            ->where('status', 'in_cart');

        if ($userId > 0) {
            $query->where('user_id', $userId);
        } elseif ($email !== '') {
            $user = B2cUser::query()->where('email', $email)->first();
            if ($user) {
                $query->where('user_id', $user->id);
            } else {
                return response()->json([
                    'success' => true,
                    'status'  => 'success',
                    'data'    => [],
                    'count'   => 0,
                ]);
            }
        } else {
            return response()->json([
                'success' => false,
                'message' => 'email or user_id is required to fetch cart.',
            ], 422);
        }

        $orders = $query->orderByDesc('id')->get();

        $cartItems = $orders->map(static function ($ord) {
            return [
                'order_id'     => $ord->id,
                'order_no'     => $ord->order_no,
                'domain_name'  => $ord->domain_name,
                'duration'     => $ord->duration,
                'quantity'     => $ord->quantity,
                'unit_price'   => (float) $ord->price,
                'subtotal'     => (float) $ord->subtotal,
                'gst_amount'   => (float) $ord->gst_amount,
                'total_amount' => (float) $ord->total_amount,
                'status'       => 'in_cart',
                'created_at'   => optional($ord->created_at)->toDateTimeString(),
            ];
        });

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'data'    => $cartItems,
            'count'   => $cartItems->count(),
        ]);
    }
}