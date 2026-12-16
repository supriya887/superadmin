<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\UserOtpMail;
use App\Models\B2cConnectRequest;
use App\Models\B2cUser;
use App\Models\B2cVerification;
use App\Models\Cart;
use App\Models\CartItem;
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
        $tokenPayload = $this->issueB2cToken($user);

        return response()->json([
            'success' => true,
            'error' => false,
            'message' => 'OTP sent to your email and mobile. Verify to login.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'type' => PersonalAccessToken::TYPE_B2C,
                'otp_type' => 'login',
                'token' => $tokenPayload['token'],
                'token_type' => 'Bearer',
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
     * POST /api/v1/b2c/connect
     * Public "Connect with us" form — name, email, phone, message.
     */
    public function connectWithUs(Request $request): JsonResponse
    {
        if (!$request->filled('phone') && $request->filled('phone_number')) {
            $request->merge(['phone' => $request->input('phone_number')]);
        }
        if (!$request->filled('message') && $request->filled('requirement')) {
            $request->merge(['message' => $request->input('requirement')]);
        }

        $validated = $request->validate([
            'name'    => ['required', 'string', 'max:150'],
            'email'   => ['required', 'email', 'max:150'],
            'phone'   => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $row = B2cConnectRequest::query()->create([
                'name'    => trim((string) $validated['name']),
                'email'   => strtolower(trim((string) $validated['email'])),
                'phone'   => trim((string) $validated['phone']),
                'message' => trim((string) $validated['message']),
                'status'  => 'new',
                'source'  => 'website',
            ]);
        } catch (\Throwable $e) {
            Log::error('b2c_connect_submit_failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to submit right now. Please try again.',
                'data'    => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thank you. We will connect with you shortly.',
            'data'    => [
                'id'    => (int) $row->id,
                'name'  => (string) $row->name,
                'email' => (string) $row->email,
                'phone' => (string) $row->phone,
            ],
        ], 201);
    }

    /**
     * POST /api/v1/b2c/logout
     * Auth: Bearer token — revoke current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $currentToken = $user->currentAccessToken();
        if ($currentToken) {
            $currentToken->delete();
        } else {
            $user->tokens()->delete();
        }

        if (Schema::connection($user->getConnectionName())->hasColumn($user->getTable(), 'current_session_token')) {
            $user->forceFill(['current_session_token' => null])->save();
        }

        return response()->json([
            'success' => true,
            'error'   => false,
            'message' => 'Logged out successfully.',
            'data'    => null,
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
     * POST /api/v1/b2c/buy-now
     * Auth required. Body: { "plan_id": 12 }
     * Saves plan into carts/cart_items so GET /cart shows it.
     */
    public function buyNow(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $id = (int) $request->input('plan_id', $request->input('id', 0));
        if ($id <= 0) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'plan_id is required.',
            ], 422);
        }

        $basePlan = Plan::query()
            ->where('id', $id)
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhere('status', 1);
            })
            ->first();

        if (!$basePlan) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'Plan not found.',
            ], 404);
        }

        $variants = Plan::query()
            ->where('name', $basePlan->name)
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhere('status', 1);
            })
            ->select([
                'id', 'name', 'slug', 'billing_cycle', 'price',
                'actual_price', 'discount_percentage', 'storage',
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

        // Prefer the clicked plan id; else 12-month variant
        $defaultVariant = $variants->first(static fn ($v) => (int) $v->id === (int) $id)
            ?? $variants->first(static fn ($v) => stripos((string) ($v->billing_cycle ?? ''), '12') !== false)
            ?? $basePlan;

        $qty = max(1, (int) $request->input('quantity', 1));
        $duration = trim((string) $request->input('duration', ''));
        if ($duration === '') {
            $duration = (string) ($defaultVariant->billing_cycle ?: '12 Month');
        }
        $limit = max(1, (int) ($defaultVariant->customer_limit ?: 1));

        $pricing = $this->buildB2cPricing($defaultVariant, $qty);
        $cart = $this->upsertB2cCart(
            $user,
            $defaultVariant,
            $qty,
            $duration,
            '',
            '',
            $pricing
        );
        $cartPayload = $this->formatB2cCartPayload($cart, $defaultVariant);

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'message' => 'Plan added to cart.',
            'data'    => [
                'plan_id'          => (int) $defaultVariant->id,
                'cart_id'          => (int) $cart->id,
                'name'             => (string) $basePlan->name,
                'storage'          => (string) ($basePlan->storage ?? '1 TB'),
                'default_duration' => $duration,
                'price'            => $pricing['unit_price'],
                'durations'        => $durations,
                'limit'            => $limit,
                'cart'             => $cartPayload,
                'order_summary'    => [
                    'item_name'       => (string) $basePlan->name,
                    'storage'         => (string) ($basePlan->storage ?? '1 TB'),
                    'duration'        => $duration,
                    'quantity'        => $qty,
                    'quantity_label'  => "- {$qty} Mailbox",
                    'unit_price'      => $pricing['unit_price'],
                    'subtotal'        => $pricing['subtotal'],
                    'tax_note'        => 'GST calculated at checkout',
                    'guarantee_badge' => '30 days money back guarantee',
                    'currency'        => 'INR',
                    'currency_symbol' => '₹',
                ],
            ],
        ], 200);
    }

    /**
     * @deprecated Use buyNow($id) — kept for any old callers
     */
    public function getPlanDetails(Request $request, string $slug = ''): JsonResponse
    {
        $planSlug = trim((string) ($slug !== '' ? $slug : $request->route('slug', $request->input('slug', $request->input('id', '')))));

        if (is_numeric($planSlug)) {
            $request->merge(['plan_id' => (int) $planSlug]);
            return $this->buyNow($request);
        }

        $basePlan = Plan::query()
            ->where('slug', $planSlug)
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhere('status', 1);
            })
            ->first();

        if (!$basePlan) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'Plan not found.',
            ], 404);
        }

        $request->merge(['plan_id' => (int) $basePlan->id]);
        return $this->buyNow($request);
    }

    /**
     * POST /api/v1/b2c/checkout/calculate or /api/v1/b2c/cart-update
     * Upserts B2C cart (carts table) — does NOT create an Order / order_no.
     */
    public function calculateSummary(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $validator = Validator::make($request->all(), [
            'plan_id'     => ['required', 'integer'],
            'quantity'    => ['required', 'integer', 'min:1'],
            'duration'    => ['nullable', 'string', 'max:50'],
            'domain_name' => ['nullable', 'string', 'max:255'],
            'promo_code'  => ['nullable', 'string', 'max:50'],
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

        $plan = Plan::query()->find($planId);
        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'Selected plan not found.',
            ], 404);
        }

        $duration = trim((string) $request->input('duration', ''));
        if ($duration === '') {
            $duration = (string) ($plan->billing_cycle ?: '12 Month');
        }

        $domainName = strtolower(trim((string) $request->input('domain_name', '')));
        $promoCode  = strtoupper(trim((string) $request->input('promo_code', '')));

        $pricing = $this->buildB2cPricing($plan, $quantity, $promoCode);
        $cart = $this->upsertB2cCart($user, $plan, $quantity, $duration, $domainName, $promoCode, $pricing);

        return response()->json([
            'success' => true,
            'message' => 'Cart updated successfully.',
            'data'    => [
                'cart' => $this->formatB2cCartPayload($cart, $plan),
                'plan' => [
                    'id'                  => $plan->id,
                    'name'                => $plan->name,
                    'billing_period'      => $duration,
                    'duration_months'     => self::DURATION_MONTHS,
                    'quantity'            => $quantity,
                    'unit_price_per_year' => $pricing['unit_price'],
                    'total_price'         => $pricing['subtotal'],
                ],
                'pricing_summary' => [
                    'subtotal'       => $pricing['subtotal'],
                    'discount_amount'=> $pricing['discount_amount'],
                    'taxable_amount' => $pricing['taxable_amount'],
                    'tax_breakdown'  => [
                        'cgst_amount' => $pricing['cgst_amount'],
                        'sgst_amount' => $pricing['sgst_amount'],
                        'igst_amount' => 0.00,
                        'total_tax'   => $pricing['gst_amount'],
                    ],
                    'total_amount'   => $pricing['total_amount'],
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
     * Creates Order + order_no from cart and starts Razorpay — only at payment step.
     */
    public function processB2cCheckout(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $validated = $request->validate([
            'cart_id'         => ['nullable', 'integer', 'min:1'],
            'plan_id'         => ['nullable', 'integer'],
            'domain_name'     => ['required', 'string', 'max:255'],
            'quantity'        => ['nullable', 'integer', 'min:1'],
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

        $cart = $this->findOpenB2cCart((int) $user->id, (int) ($validated['cart_id'] ?? 0));
        if (!$cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart is empty. Add a plan via cart-update before payment.',
            ], 422);
        }

        $cartLine = $this->b2cCartLine($cart);
        $planId = (int) ($validated['plan_id'] ?? $cartLine->plan_id ?? 0);
        $plan = Plan::query()->where(function ($q) {
            $q->where('is_active', 1)->orWhere('status', 1);
        })->find($planId);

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
            $user->update(array_filter([
                'name'            => trim($validated['full_name']),
                'mobile'          => trim($validated['phone_number']),
                'gstin'           => $gstin,
                'company_name'    => $companyName,
                'company_address' => $companyAddress,
                'status'          => 1,
            ], static fn ($v) => !is_null($v)));
        } catch (\Throwable $e) {
            Log::error('b2c_user_update_failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update user profile. ' . $e->getMessage(),
            ], 500);
        }

        $quantity = max(1, (int) ($validated['quantity'] ?? $cartLine->licenses ?? 1));
        $durationLabel = trim((string) ($validated['duration'] ?? ''));
        if ($durationLabel === '') {
            $durationLabel = $this->durationFromCartItemType((string) ($cart->item_type ?? ''))
                ?: (string) ($plan->billing_cycle ?? '12 Month');
        }
        $domainName = strtolower(trim((string) $validated['domain_name']));
        $promoCode = strtoupper(trim((string) ($validated['promo_code'] ?? $cart->coupon ?? $cart->coupen ?? '')));

        $pricing = $this->buildB2cPricing($plan, $quantity, $promoCode);
        $cart = $this->upsertB2cCart($user, $plan, $quantity, $durationLabel, $domainName, $promoCode, $pricing);

        $startDate = Carbon::now()->startOfDay()->toDateString();
        $months = preg_match('/\d+/', $durationLabel, $m) ? (int) $m[0] : 12;
        if (stripos($durationLabel, 'year') !== false && $months < 12) {
            $months = 12;
        }
        $endDate = Carbon::parse($startDate)->addMonths($months)->toDateString();

        try {
            $order = DB::connection('pgsql_billing')->transaction(function () use (
                $validated, $user, $plan, $cart, $pricing, $quantity, $durationLabel,
                $domainName, $promoCode, $startDate, $endDate
            ) {
                // Legacy draft rows in orders.in_cart — abandon (cart lives in carts now)
                Order::query()
                    ->where('order_type', 'b2c')
                    ->where('status', 'in_cart')
                    ->where('user_id', (int) $user->id)
                    ->update([
                        'status' => 'abandoned',
                        'updated_at' => now(),
                    ]);

                $identifiers = $this->nextOrderIdentifiers();

                $order = Order::query()->create([
                    'order_no'                => $identifiers['order_no'],
                    'sr_no'                   => $identifiers['sr_no'],
                    'user_id'                 => $user->id,
                    'partner_id'              => null,
                    'plan_id'                 => $plan->id,
                    'domain_name'             => $domainName,
                    'price'                   => $pricing['unit_price'],
                    'quantity'                => $quantity,
                    'duration'                => $durationLabel,
                    'subtotal'                => $pricing['subtotal'],
                    'discount_amount'         => $pricing['discount_amount'],
                    'promo_code'              => $promoCode !== '' ? $promoCode : null,
                    'apply_gst'               => 1,
                    'gst_rate'                => 18.00,
                    'gst_amount'              => $pricing['gst_amount'],
                    'tax_amount'              => $pricing['gst_amount'],
                    'total_amount'            => $pricing['total_amount'],
                    'subscription_start_date' => $startDate,
                    'subscription_end_date'   => $endDate,
                    'renewal_at'              => $endDate,
                    'status'                  => 'pending',
                    'order_type'              => 'b2c',
                    'order_category'          => 'domain_email',
                    'order_note'              => "Direct B2C Checkout: {$validated['full_name']} ({$validated['phone_number']})",
                ]);

                $orderItem = OrderItem::query()->create([
                    'order_id'                => $order->id,
                    'plan_id'                 => $plan->id,
                    'item_name'               => (string) ($plan->name ?? 'Plan'),
                    'quantity'                => $quantity,
                    'unit_price'              => $pricing['unit_price'],
                    'discount_amount'         => $pricing['discount_amount'],
                    'tax_rate'                => 18.00,
                    'tax_amount'              => $pricing['gst_amount'],
                    'total_amount'            => $pricing['total_amount'],
                    'subscription_start_date' => $startDate,
                    'subscription_end_date'   => $endDate,
                ]);

                $orderItem->subscription_id = 'SUB-' . str_pad((string) $orderItem->id, 6, '0', STR_PAD_LEFT);
                $orderItem->save();

                $cart->status = Cart::STATUS_CONVERTED;
                $cart->order_id = $order->id;
                $cart->save();

                return $order;
            });

            $razorpayOrder = null;
            $razorpayKey = '';
            $razorpayAmountPaise = (int) round((float) $order->total_amount * 100);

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
                                'cart_id'     => (string) $cart->id,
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
                    $order->update(['razorpay_order_id' => $razorpayOrder['id']]);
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
            'status'  => 'pending',
            'message' => 'Order created. Proceed with Razorpay payment.',
            'data'    => [
                'cart_id'      => $cart->id,
                'order_id'     => $order->id,
                'order_no'     => $order->order_no,
                'user_id'      => $user->id,
                'domain_name'  => $order->domain_name,
                'company_name' => $user->company_name,
                'gstin'        => $user->gstin,
                'subtotal'     => (float) $order->subtotal,
                'gst_amount'   => (float) $order->gst_amount,
                'total_amount' => (float) $order->total_amount,
                'status'       => 'pending',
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
            ],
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

        $this->reopenB2cCartFromOrder($order);
        $order->update(['status' => 'abandoned']);

        return response()->json([
            'success' => false,
            'status'  => 'cart',
            'message' => 'Payment verification failed. Item restored to cart.',
            'data'    => [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'status'   => 'abandoned',
            ],
        ], 422);
    }

    public function paymentFailed(Request $request): JsonResponse
    {
        $orderId = (int) $request->input('order_id');
        $order = Order::query()->find($orderId);
        $cartId = null;

        if ($order) {
            $cart = $this->reopenB2cCartFromOrder($order);
            $cartId = $cart?->id;
            $order->update(['status' => 'abandoned']);
        }

        return response()->json([
            'success' => true,
            'status'  => 'cart',
            'message' => 'Payment was cancelled or failed. Your item is saved in your cart.',
            'data'    => [
                'cart_id'  => $cartId,
                'order_id' => $order?->id,
                'status'   => 'in_cart',
            ],
        ], 200);
    }

    /**
     * GET /api/v1/b2c/cart
     * Auth: Bearer token — returns carts table payload (no order_no).
     */
    public function getCart(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $cart = $this->findOpenB2cCart((int) $user->id);
        if (!$cart) {
            return response()->json([
                'success' => true,
                'status'  => 'success',
                'data'    => [],
                'count'   => 0,
            ]);
        }

        $cart->loadMissing('items');
        $line = $this->b2cCartLine($cart);
        $plan = Plan::query()->find((int) ($line->plan_id ?? 0));
        $payload = $this->formatB2cCartPayload($cart, $plan);

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'data'    => [$payload],
            'count'   => 1,
        ]);
    }

    /**
     * GET /api/v1/b2c/checkout
     * Auth: Bearer token — cart + prefilled user for checkout step (no order_no).
     */
    public function getCheckout(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $cart = $this->findOpenB2cCart((int) $user->id);
        if (!$cart) {
            return response()->json([
                'success' => false,
                'status'  => 'empty',
                'message' => 'Cart is empty. Add a plan before checkout.',
                'data'    => null,
            ], 404);
        }

        $cart->loadMissing('items');
        $line = $this->b2cCartLine($cart);
        $plan = Plan::query()->find((int) ($line->plan_id ?? 0));
        $cartPayload = $this->formatB2cCartPayload($cart, $plan);

        $hasCompany = trim((string) ($user->company_name ?? '')) !== ''
            || trim((string) ($user->gstin ?? '')) !== '';

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'message' => 'Checkout loaded.',
            'data'    => [
                'step' => 'checkout',
                'cart' => $cartPayload,
                'user' => [
                    'id'              => (int) $user->id,
                    'full_name'       => (string) ($user->name ?? ''),
                    'email'           => (string) ($user->email ?? ''),
                    'phone_number'    => (string) ($user->mobile ?? ''),
                    'add_company'     => $hasCompany,
                    'gstin'           => (string) ($user->gstin ?? ''),
                    'company_name'    => (string) ($user->company_name ?? ''),
                    'company_address' => (string) ($user->company_address ?? ''),
                ],
                'order_summary' => [
                    'item_name'       => $cartPayload['plan_name'] ?? '',
                    'storage'         => $cartPayload['storage'] ?? '',
                    'duration'        => $cartPayload['duration'] ?? '',
                    'quantity'        => $cartPayload['quantity'] ?? 1,
                    'quantity_label'  => $cartPayload['quantity_label'] ?? '',
                    'unit_price'      => $cartPayload['unit_price'] ?? 0,
                    'subtotal'        => $cartPayload['subtotal'] ?? 0,
                    'discount_amount' => $cartPayload['discount_amount'] ?? 0,
                    'gst_amount'      => $cartPayload['gst_amount'] ?? 0,
                    'total_amount'    => $cartPayload['total_amount'] ?? 0,
                    'tax_note'        => 'Taxes (GST 18%) calculated at payment',
                    'currency'        => 'INR',
                    'currency_symbol' => '₹',
                    'guarantee_badge' => '30 days money back guarantee',
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/b2c/checkout/update
     * Auth: Bearer token — update domain + checkout user fields on open cart.
     * Body: domain_name, name/full_name, email, phone/phone_number, gstin
     */
    public function updateCheckout(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        // Aliases: name → full_name, phone → phone_number
        if (!$request->filled('full_name') && $request->filled('name')) {
            $request->merge(['full_name' => $request->input('name')]);
        }
        if (!$request->filled('phone_number') && $request->filled('phone')) {
            $request->merge(['phone_number' => $request->input('phone')]);
        }

        $validated = $request->validate([
            'domain_name'     => ['nullable', 'string', 'max:255'],
            'cart_id'         => ['nullable', 'integer', 'min:1'],
            'full_name'       => ['nullable', 'string', 'max:150'],
            'name'            => ['nullable', 'string', 'max:150'],
            'email'           => ['nullable', 'email', 'max:150'],
            'phone_number'    => ['nullable', 'string', 'max:20'],
            'phone'           => ['nullable', 'string', 'max:20'],
            'gstin'           => ['nullable', 'string', 'max:15'],
            'company_name'    => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string'],
            'add_company'     => ['nullable', 'boolean'],
        ]);

        $cart = $this->findOpenB2cCart((int) $user->id, (int) ($validated['cart_id'] ?? 0));
        if (!$cart) {
            return response()->json([
                'success' => false,
                'status'  => 'empty',
                'message' => 'Cart is empty. Add a plan before checkout.',
                'data'    => null,
            ], 404);
        }

        $domainProvided = array_key_exists('domain_name', $validated) && $validated['domain_name'] !== null;
        if ($domainProvided) {
            $domainName = strtolower(trim((string) $validated['domain_name']));
            $domainName = preg_replace('#^https?://#i', '', $domainName) ?? $domainName;
            $domainName = rtrim($domainName, '/');

            if ($domainName !== '' && !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $domainName)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid domain name (e.g. example.com).',
                    'data'    => null,
                ], 422);
            }

            if ($this->cartsHasColumn('domain_name')) {
                $cart->domain_name = $domainName !== '' ? $domainName : null;
                $cart->save();
            }
        }

        $fullName = trim((string) ($validated['full_name'] ?? $validated['name'] ?? ''));
        $email = strtolower(trim((string) ($validated['email'] ?? '')));
        $phone = trim((string) ($validated['phone_number'] ?? $validated['phone'] ?? ''));
        $gstin = strtoupper(trim((string) ($validated['gstin'] ?? '')));
        $companyName = trim((string) ($validated['company_name'] ?? ''));
        $companyAddress = trim((string) ($validated['company_address'] ?? ''));

        $profile = [];
        if ($fullName !== '') {
            $profile['name'] = $fullName;
        }
        if ($email !== '') {
            $profile['email'] = $email;
        }
        if ($phone !== '') {
            $profile['mobile'] = $phone;
        }
        if (array_key_exists('gstin', $validated)) {
            $profile['gstin'] = $gstin !== '' ? $gstin : null;
        }
        if (array_key_exists('company_name', $validated) || $companyName !== '') {
            $profile['company_name'] = $companyName !== '' ? $companyName : null;
        }
        if (array_key_exists('company_address', $validated) || $companyAddress !== '') {
            $profile['company_address'] = $companyAddress !== '' ? $companyAddress : null;
        }

        if ($profile !== []) {
            $user->update($profile);
            $user->refresh();
        }

        $cart->loadMissing('items');
        $line = $this->b2cCartLine($cart);
        $plan = Plan::query()->find((int) ($line->plan_id ?? 0));
        $cartPayload = $this->formatB2cCartPayload($cart->fresh(), $plan);

        $hasCompany = trim((string) ($user->company_name ?? '')) !== ''
            || trim((string) ($user->gstin ?? '')) !== '';

        return response()->json([
            'success' => true,
            'status'  => 'success',
            'message' => 'Checkout updated.',
            'data'    => [
                'step' => 'checkout',
                'cart' => $cartPayload,
                'user' => [
                    'id'              => (int) $user->id,
                    'full_name'       => (string) ($user->name ?? ''),
                    'name'            => (string) ($user->name ?? ''),
                    'email'           => (string) ($user->email ?? ''),
                    'phone_number'    => (string) ($user->mobile ?? ''),
                    'phone'           => (string) ($user->mobile ?? ''),
                    'add_company'     => $hasCompany,
                    'gstin'           => (string) ($user->gstin ?? ''),
                    'company_name'    => (string) ($user->company_name ?? ''),
                    'company_address' => (string) ($user->company_address ?? ''),
                ],
                'order_summary' => [
                    'item_name'       => $cartPayload['plan_name'] ?? '',
                    'storage'         => $cartPayload['storage'] ?? '',
                    'duration'        => $cartPayload['duration'] ?? '',
                    'quantity'        => $cartPayload['quantity'] ?? 1,
                    'quantity_label'  => $cartPayload['quantity_label'] ?? '',
                    'unit_price'      => $cartPayload['unit_price'] ?? 0,
                    'subtotal'        => $cartPayload['subtotal'] ?? 0,
                    'discount_amount' => $cartPayload['discount_amount'] ?? 0,
                    'gst_amount'      => $cartPayload['gst_amount'] ?? 0,
                    'total_amount'    => $cartPayload['total_amount'] ?? 0,
                    'tax_note'        => 'Taxes (GST 18%) calculated at payment',
                    'currency'        => 'INR',
                    'currency_symbol' => '₹',
                    'guarantee_badge' => '30 days money back guarantee',
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/b2c/apply-coupon
     * Body: { "coupon_code": "SAVE10" } or { "promo_code": "SAVE10" }
     */
    public function applyCoupon(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        if (!$request->filled('coupon_code') && $request->filled('promo_code')) {
            $request->merge(['coupon_code' => $request->input('promo_code')]);
        }
        if (!$request->filled('coupon_code') && $request->filled('coupon')) {
            $request->merge(['coupon_code' => $request->input('coupon')]);
        }

        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:50'],
            'cart_id'     => ['nullable', 'integer', 'min:1'],
        ]);

        $promoCode = strtoupper(trim((string) $validated['coupon_code']));
        $promo = Promocode::query()
            ->active()
            ->whereRaw('UPPER(TRIM(code)) = ?', [$promoCode])
            ->first();

        if (!$promo) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or inactive coupon code.',
                'data'    => null,
            ], 422);
        }

        $today = Carbon::now()->startOfDay();
        if ($promo->start_date && $today->lt(Carbon::parse($promo->start_date)->startOfDay())) {
            return response()->json([
                'success' => false,
                'message' => 'This coupon is not active yet.',
                'data'    => null,
            ], 422);
        }
        if ($promo->end_date && $today->gt(Carbon::parse($promo->end_date)->endOfDay())) {
            return response()->json([
                'success' => false,
                'message' => 'This coupon has expired.',
                'data'    => null,
            ], 422);
        }

        $discountPercent = (float) ($promo->discount_percent ?? 0);
        if ($discountPercent <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Coupon has no discount configured.',
                'data'    => null,
            ], 422);
        }

        $result = $this->repriceOpenB2cCart($user, $promoCode, (int) ($validated['cart_id'] ?? 0));
        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'message' => 'Coupon applied successfully.',
            'data'    => array_merge($result, [
                'coupon' => [
                    'code'              => $promoCode,
                    'discount_percent'  => $discountPercent,
                    'discount_amount'   => $result['cart']['discount_amount'] ?? 0,
                ],
            ]),
        ]);
    }

    /**
     * POST /api/v1/b2c/remove-coupon
     */
    public function removeCoupon(Request $request): JsonResponse
    {
        $user = $this->requireB2cUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $validated = $request->validate([
            'cart_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $this->repriceOpenB2cCart($user, '', (int) ($validated['cart_id'] ?? 0));
        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'message' => 'Coupon removed.',
            'data'    => $result,
        ]);
    }

    /**
     * Reprice open B2C cart with/without coupon. Returns payload array or JsonResponse error.
     *
     * @return array{cart:array,order_summary:array}|JsonResponse
     */
    private function repriceOpenB2cCart(B2cUser $user, string $promoCode, int $cartId = 0)
    {
        $cart = $this->findOpenB2cCart((int) $user->id, $cartId);
        if (!$cart) {
            return response()->json([
                'success' => false,
                'status'  => 'empty',
                'message' => 'Cart is empty. Add a plan before applying coupon.',
                'data'    => null,
            ], 404);
        }

        $cart->loadMissing('items');
        $line = $this->b2cCartLine($cart);
        $plan = Plan::query()->find((int) ($line->plan_id ?? 0));
        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'Cart plan not found.',
                'data'    => null,
            ], 404);
        }

        $quantity = max(1, (int) ($line->licenses ?? 1));
        $duration = $this->durationFromCartItemType((string) ($cart->item_type ?? ''))
            ?: (string) ($plan->billing_cycle ?? '12 Month');
        $domainName = (string) ($cart->domain_name ?? '');

        $pricing = $this->buildB2cPricing($plan, $quantity, $promoCode);
        $cart = $this->upsertB2cCart($user, $plan, $quantity, $duration, $domainName, $promoCode, $pricing);
        $cartPayload = $this->formatB2cCartPayload($cart, $plan);

        return [
            'cart' => $cartPayload,
            'order_summary' => [
                'item_name'       => $cartPayload['plan_name'] ?? '',
                'storage'         => $cartPayload['storage'] ?? '',
                'duration'        => $cartPayload['duration'] ?? '',
                'quantity'        => $cartPayload['quantity'] ?? 1,
                'quantity_label'  => $cartPayload['quantity_label'] ?? '',
                'unit_price'      => $cartPayload['unit_price'] ?? 0,
                'subtotal'        => $cartPayload['subtotal'] ?? 0,
                'discount_amount' => $cartPayload['discount_amount'] ?? 0,
                'gst_amount'      => $cartPayload['gst_amount'] ?? 0,
                'total_amount'    => $cartPayload['total_amount'] ?? 0,
                'promo_code'      => $cartPayload['promo_code'] ?? '',
                'tax_note'        => 'Taxes (GST 18%) calculated at payment',
                'currency'        => 'INR',
                'currency_symbol' => '₹',
            ],
        ];
    }

    /**
     * @return B2cUser|JsonResponse
     */
    private function requireB2cUser(Request $request)
    {
        $user = $request->user();
        if (!$user instanceof B2cUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Please login with a B2C account.',
                'data'    => null,
            ], 401);
        }

        return $user;
    }

    private function findOpenB2cCart(int $b2cUserId, int $cartId = 0): ?Cart
    {
        $query = Cart::query()->forB2cUser($b2cUserId)->openB2cCart()->orderByDesc('id');
        if ($cartId > 0) {
            $query->where('id', $cartId);
        }

        return $query->first();
    }

    /**
     * @param  array{unit_price:float,subtotal:float,discount_amount:float,taxable_amount:float,cgst_amount:float,sgst_amount:float,gst_amount:float,total_amount:float}  $pricing
     */
    private function upsertB2cCart(
        B2cUser $user,
        Plan $plan,
        int $quantity,
        string $duration,
        string $domainName,
        string $promoCode,
        array $pricing
    ): Cart {
        $sessionId = Cart::b2cSessionId((int) $user->id);

        $cart = Cart::query()
            ->forB2cUser((int) $user->id)
            ->openB2cCart()
            ->orderByDesc('id')
            ->first();

        $itemType = 'b2c|duration:' . $duration;

        // NEVER write plan_id / licenses / unit_price on carts — only on cart_items
        $payload = array_filter([
            'session_id'      => $sessionId,
            'partner_id'      => null,
            'provider_id'     => !empty($plan->provider_id) ? (int) $plan->provider_id : null,
            'domain_name'     => $domainName !== '' ? $domainName : null,
            'type'            => Cart::TYPE_STANDARD,
            'status'          => Cart::STATUS_IN_CART,
            'currency'        => 'INR',
            'discount_amount' => $pricing['discount_amount'],
            'subtotal'        => $pricing['subtotal'],
            'gst_percentage'  => 18.00,
            'gst_amount'      => $pricing['gst_amount'],
            'grand_total'     => $pricing['total_amount'],
            'coupon'          => $promoCode !== '' ? $promoCode : null,
            'coupen'          => $promoCode !== '' ? $promoCode : null,
            'item_type'       => $itemType,
            'order_id'        => null,
        ], static fn ($v, $k) => $k === 'partner_id' || $k === 'order_id' || $v !== null, ARRAY_FILTER_USE_BOTH);

        // Strip any accidental plan fields + drop columns that do not exist on carts
        unset($payload['plan_id'], $payload['licenses'], $payload['unit_price']);
        $payload = array_filter(
            $payload,
            fn ($key) => $this->cartsHasColumn((string) $key),
            ARRAY_FILTER_USE_KEY
        );

        if ($cart) {
            $cart->fill($payload);
            $cart->save();
        } else {
            $cart = Cart::query()->create($payload);
        }

        // plan_id / qty / price → cart_items only (dates required NOT NULL on staging)
        $months = preg_match('/\d+/', $duration, $m) ? (int) $m[0] : 12;
        if (stripos($duration, 'year') !== false && $months < 12) {
            $months = 12;
        }
        $startDate = Carbon::now()->startOfDay()->toDateString();
        $endDate = Carbon::parse($startDate)->addMonths(max(1, $months))->toDateString();

        $line = CartItem::query()->where('cart_id', $cart->id)->orderByDesc('id')->first();
        $lineData = [
            'cart_id'                 => $cart->id,
            'plan_id'                 => (int) $plan->id,
            'licenses'                => $quantity,
            'unit_price'              => $pricing['unit_price'],
            'grand_total'             => $pricing['total_amount'],
            'subscription_start_date' => $startDate,
            'subscription_end_date'   => $endDate,
            'added_at'                => now(),
        ];
        if ($line) {
            $line->fill($lineData);
            $line->save();
        } else {
            CartItem::query()->create($lineData);
        }

        Cart::query()
            ->forB2cUser((int) $user->id)
            ->openB2cCart()
            ->where('id', '!=', (int) $cart->id)
            ->update(['status' => Cart::STATUS_EXPIRED]);

        return $cart->fresh(['items']);
    }

    private function cartsHasColumn(string $column): bool
    {
        static $cache = [];
        if (!array_key_exists($column, $cache)) {
            try {
                $cache[$column] = Schema::connection('pgsql_billing')->hasColumn('carts', $column);
            } catch (\Throwable) {
                $cache[$column] = false;
            }
        }

        return (bool) $cache[$column];
    }

    private function b2cCartLine(Cart $cart): ?CartItem
    {
        if ($cart->relationLoaded('items')) {
            return $cart->items->sortByDesc('id')->first();
        }

        return CartItem::query()->where('cart_id', $cart->id)->orderByDesc('id')->first();
    }

    /**
     * @return array{unit_price:float,subtotal:float,discount_amount:float,taxable_amount:float,cgst_amount:float,sgst_amount:float,gst_amount:float,total_amount:float}
     */
    private function buildB2cPricing(Plan $plan, int $quantity, string $promoCode = ''): array
    {
        $quantity = max(1, $quantity);
        $unitPrice = round((float) ($plan->annual_price ?? $plan->price ?? 0), 2);
        $subtotal = round($unitPrice * $quantity, 2);
        $discountAmount = 0.0;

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
        $cgstAmount = round($taxableAmount * 0.09, 2);
        $sgstAmount = round($taxableAmount * 0.09, 2);
        $gstAmount = round($cgstAmount + $sgstAmount, 2);
        $totalAmount = round($taxableAmount + $gstAmount, 2);

        return [
            'unit_price'      => $unitPrice,
            'subtotal'        => $subtotal,
            'discount_amount' => $discountAmount,
            'taxable_amount'  => $taxableAmount,
            'cgst_amount'     => $cgstAmount,
            'sgst_amount'     => $sgstAmount,
            'gst_amount'      => $gstAmount,
            'total_amount'    => $totalAmount,
        ];
    }

    private function formatB2cCartPayload(Cart $cart, ?Plan $plan = null): array
    {
        $line = $this->b2cCartLine($cart);
        $planId = (int) ($line->plan_id ?? $cart->plan_id ?? 0);
        $plan = $plan ?: Plan::query()->find($planId);
        $duration = $this->durationFromCartItemType((string) ($cart->item_type ?? ''))
            ?: (string) ($plan->billing_cycle ?? '12 Month');
        $quantity = max(1, (int) ($line->licenses ?? $cart->licenses ?? 1));
        $unitPrice = round((float) ($line->unit_price ?? $cart->unit_price ?? $plan->price ?? 0), 2);
        $subtotal = round((float) ($cart->subtotal ?? ($unitPrice * $quantity)), 2);

        return [
            'cart_id'          => (int) $cart->id,
            'plan_id'          => $planId,
            'plan_name'        => (string) ($plan->name ?? 'Plan'),
            'storage'          => (string) ($plan->storage ?? ''),
            'domain_name'      => (string) ($cart->domain_name ?? ''),
            'duration'         => $duration,
            'quantity'         => $quantity,
            'quantity_label'   => "- {$quantity} Mailbox",
            'unit_price'       => $unitPrice,
            'subtotal'         => $subtotal,
            'discount_amount'  => round((float) ($cart->discount_amount ?? 0), 2),
            'gst_amount'       => round((float) ($cart->gst_amount ?? 0), 2),
            'total_amount'     => round((float) ($cart->grand_total ?? 0), 2),
            'promo_code'       => (string) ($cart->coupon ?? $cart->coupen ?? ''),
            'status'           => (string) ($cart->status ?? Cart::STATUS_IN_CART),
            'currency'         => (string) ($cart->currency ?? 'INR'),
            'currency_symbol'  => '₹',
            'tax_note'         => 'GST calculated at checkout',
            'guarantee_badge'  => '30 days money back guarantee',
            'created_at'       => optional($cart->created_at)->toDateTimeString(),
            'updated_at'       => optional($cart->updated_at)->toDateTimeString(),
        ];
    }

    private function durationFromCartItemType(string $itemType): string
    {
        if (preg_match('/duration:([^|]+)/i', $itemType, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function reopenB2cCartFromOrder(Order $order): ?Cart
    {
        $cart = Cart::query()
            ->where('order_id', (int) $order->id)
            ->orderByDesc('id')
            ->first();

        if (!$cart) {
            $cart = Cart::query()
                ->forB2cUser((int) $order->user_id)
                ->orderByDesc('id')
                ->first();
        }

        if (!$cart) {
            return null;
        }

        $cart->status = Cart::STATUS_IN_CART;
        $cart->order_id = null;
        $cart->save();

        return $cart;
    }
}