<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    protected $connection = 'pgsql_crm';

    protected $table = 'quotations';

    public const DEAL_TYPES = [
        'new' => 'New',
        'license_addon' => 'License Add-on',
        'renewal' => 'Renewal',
        'upgrade' => 'Upgrade',
        'downgrade' => 'Downgrade',
        'partial_upgrade' => 'Partial Upgrade',
    ];

    protected $appends = [
        'order_type',
    ];

    protected $fillable = [
        'quotation_no',
        'deal_type',
        'lead_id',
        'company_name',
        'gstin',
        'name',
        'salutation',
        'email',
        'mobile_code',
        'designation',
        'mailing_address',
        'city',
        'state',
        'pincode',
        'country',
        'provider_id',
        'service_name',
        'valid_date',
        'discount',
        'requested_discount',
        'approved_discount',
        'discount_requested_by',
        'discount_remark',
        'discount_rejection_reason',
        'discount_approver_id',
        'discount_approver_name',
        'discount_decided_by',
        'discount_decided_at',
        'quotation_period',
        'domain_name',
        'sac',
        'domain_start',
        'domain_end',
        'domain_rate',
        'plans',
        'plan_name',
        'quantity',
        'total_amount',
        'discount_status',
        'quotation_status',
        'invoice_status',
        'invoice_type',
        'payment_status',
        'assigned_to',
        'follow_up_date',
        'sent_at',
        'sent_emails',
        'sent_cc_emails',
        'sent_by_email',
        'responded_email',
        'responded_at',
        'invoice_sent_at',
        'invoice_sent_emails',
        'invoice_sent_cc_emails',
        'invoice_responded_email',
        'invoice_responded_at',
        'order_id',
        'crm_order_no',
        'po_mode',
        'po_number',
        'po_date',
        'po_amount',
        'po_document_url',
        'po_journey_status',
        'mobile',
'mobile_code',
'quotation_date',
        'validity_days',
    ];

    protected $casts = [
        'valid_date' => 'date',
        'domain_start' => 'date',
        'domain_end' => 'date',
        'follow_up_date' => 'date',
        'sent_at' => 'datetime',
        'responded_at' => 'datetime',
        'invoice_sent_at' => 'datetime',
        'invoice_responded_at' => 'datetime',
        'plans' => 'array',
        'sent_emails' => 'array',
        'sent_cc_emails' => 'array',
        'invoice_sent_emails' => 'array',
        'invoice_sent_cc_emails' => 'array',
        'discount' => 'decimal:2',
        'requested_discount' => 'decimal:2',
        'approved_discount' => 'decimal:2',
        'discount_decided_at' => 'datetime',
        'domain_rate' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'po_date' => 'date',
        'po_amount' => 'decimal:2',
        'quotation_date' => 'date',
        'validity_days' => 'integer',
    ];

    public function getOrderTypeAttribute(): string
    {
        $type = (string) ($this->attributes['deal_type'] ?? 'new');

        return array_key_exists($type, self::DEAL_TYPES) ? $type : 'new';
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function scopeCrmDeals($query)
    {
        // Deals = quote approved + invoice approved.
        // Also keep rows wrongly flipped to "sent" after emailing (active order / responded).
        return $query
            ->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) = 'approved'")
            ->where(function ($q) {
                $q->whereRaw("LOWER(TRIM(COALESCE(invoice_status, ''))) = 'approved'")
                    ->orWhere(function ($q2) {
                        $q2->whereRaw("LOWER(TRIM(COALESCE(invoice_status, ''))) = 'sent'")
                            ->where(function ($q3) {
                                $q3->where('order_id', '>', 0)
                                    ->orWhereNotNull('invoice_responded_at');
                            });
                    });
            });
    }

    public function scopeForDomain($query, string $domain)
    {
        return $query->where(function ($q) use ($domain) {
            $q->whereRaw("LOWER(TRIM(COALESCE(domain_name, ''))) = ?", [$domain])
                ->orWhereHas('lead', function ($leadQuery) use ($domain) {
                    $leadQuery->whereRaw("LOWER(TRIM(COALESCE(domain, ''))) = ?", [$domain]);
                });
        });
    }

    public function isCrmDeal(): bool
    {
        if (strtolower(trim((string) $this->quotation_status)) !== 'approved') {
            return false;
        }

        $invoice = strtolower(trim((string) $this->invoice_status));
        if ($invoice === 'approved') {
            return true;
        }

        // Emailing invoice used to set status to "sent" and drop the deal — still treat as deal.
        return $invoice === 'sent'
            && ((int) ($this->order_id ?? 0) > 0 || !empty($this->invoice_responded_at));
    }

    public function dealTypeLabel(): string
    {
        return self::DEAL_TYPES[$this->deal_type ?: 'new'] ?? 'New';
    }

    public function planDomain(): string
    {
        try {
            $domain = trim((string) ($this->getAttributes()['domain_name'] ?? ''));
            if ($domain !== '') {
                return $domain;
            }

            return trim((string) optional($this->lead)->domain);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function domainDateLabel(string $column): string
    {
        $raw = $this->getAttributes()[$column] ?? null;
        if ($raw === null || $raw === '') {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($raw)->format('d-m-Y');
        } catch (\Throwable $e) {
            return '';
        }
    }

    public const SETTINGS_FILE = 'crm/quotation-settings.json';
    public const DEFAULT_VALIDITY_DAYS = 15;
    public const DEFAULT_PAYMENT_DUE_DAYS = 15;
    public const MAX_VALIDITY_DAYS = 365;

    /** CRM Settings → default quotation validity + invoice payment due days (JSON on public disk). */
    public static function validitySettings(): array
    {
        $saved = [];
        try {
            $disk = \Illuminate\Support\Facades\Storage::disk('public');
            if ($disk->exists(self::SETTINGS_FILE)) {
                $saved = json_decode((string) $disk->get(self::SETTINGS_FILE), true) ?: [];
            }
        } catch (\Throwable $e) {
            $saved = [];
        }

        return [
            'quotation_validity_days' => self::clampSettingDays($saved['quotation_validity_days'] ?? null, self::DEFAULT_VALIDITY_DAYS),
            'invoice_payment_due_days' => self::clampSettingDays($saved['invoice_payment_due_days'] ?? null, self::DEFAULT_PAYMENT_DUE_DAYS),
            'updated_at' => $saved['updated_at'] ?? null,
        ];
    }

    public static function defaultValidityDays(): int
    {
        return self::validitySettings()['quotation_validity_days'];
    }

    public static function paymentDueDays(): int
    {
        return self::validitySettings()['invoice_payment_due_days'];
    }

    public static function saveValiditySettings(int $validityDays, int $paymentDueDays): array
    {
        $data = [
            'quotation_validity_days' => self::clampSettingDays($validityDays, self::DEFAULT_VALIDITY_DAYS),
            'invoice_payment_due_days' => self::clampSettingDays($paymentDueDays, self::DEFAULT_PAYMENT_DUE_DAYS),
            'updated_at' => now()->toDateTimeString(),
        ];

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $disk->makeDirectory('crm');
        $disk->put(self::SETTINGS_FILE, json_encode($data));

        return $data;
    }

    public static function validitySettingsRules(): array
    {
        return [
            'quotation_validity_days' => 'required|integer|min:1|max:' . self::MAX_VALIDITY_DAYS,
            'invoice_payment_due_days' => 'required|integer|min:0|max:' . self::MAX_VALIDITY_DAYS,
        ];
    }

    protected static function clampSettingDays($value, int $default): int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return max(0, min(self::MAX_VALIDITY_DAYS, (int) $value));
    }

    /** Validity period in days (saved value, else created date → expiry date). */
    public function validityDays(): ?int
    {
        $saved = (int) ($this->getAttributes()['validity_days'] ?? 0);
        if ($saved > 0) {
            return $saved;
        }
        if (!$this->valid_date || !$this->created_at) {
            return null;
        }

        return max(0, (int) $this->created_at->copy()->startOfDay()->diffInDays($this->valid_date->copy()->startOfDay(), false));
    }

    public function isValidityExpired(): bool
    {
        return $this->valid_date !== null && $this->valid_date->copy()->endOfDay()->isPast();
    }

    public function employeeName(): string
    {
        $raw = trim((string) ($this->assigned_to ?: optional($this->lead)->assigned_to ?: ''));
        if ($raw === '') {
            return 'Unassigned';
        }
        if (ctype_digit($raw)) {
            $name = CrmUser::query()->where('id', (int) $raw)->value('name');

            return $name ?: ('Employee #' . $raw);
        }

        return $raw;
    }

    /** Contact name with salutation, e.g. "Mr. John". */
    public function contactNameWithSalutation(): string
    {
        $name = trim((string) ($this->name ?: optional($this->lead)->name ?: ''));
        $salutation = trim((string) ($this->salutation ?: optional($this->lead)->salutation ?: ''));
        if ($salutation !== '' && !str_ends_with($salutation, '.')) {
            $salutation .= '.';
        }

        return trim(($salutation !== '' ? $salutation . ' ' : '') . $name);
    }

    /** True when the primary plan/provider is Tizzy. */
    public function isTizzyPlan(): bool
    {
        return $this->planBrand() === 'tizzy';
    }

    /**
     * Brand for list icons: tizzy | google | microsoft.
     */
    public function planBrand(): string
    {
        $haystacks = [
            (string) ($this->service_name ?? ''),
            (string) ($this->plan_name ?? ''),
        ];
        $plans = is_array($this->plans) ? $this->plans : [];
        $first = is_array($plans[0] ?? null) ? $plans[0] : [];
        if ($first !== []) {
            $haystacks[] = (string) ($first['provider_name'] ?? '');
            $haystacks[] = (string) ($first['name'] ?? '');
            $haystacks[] = (string) ($first['plan_name'] ?? '');
        }

        $providerId = (int) ($this->provider_id ?? 0);
        if ($providerId < 1) {
            $providerId = (int) ($first['provider_id'] ?? 0);
        }
        if ($providerId > 0) {
            try {
                $haystacks[] = (string) (Provider::query()->find($providerId)?->name ?? '');
            } catch (\Throwable $e) {
                // ignore missing product DB
            }
        }

        $blob = strtolower(trim(implode(' ', $haystacks)));
        if ($blob !== '' && str_contains($blob, 'tizzy')) {
            return 'tizzy';
        }
        if ($blob !== '' && (str_contains($blob, 'google') || str_contains($blob, 'workspace') || str_contains($blob, 'gcp'))) {
            return 'google';
        }
        if ($blob !== '' && (str_contains($blob, 'microsoft') || str_contains($blob, 'office 365') || str_contains($blob, 'microsoft 365') || str_contains($blob, 'm365') || str_contains($blob, 'o365'))) {
            return 'microsoft';
        }

        // Default CSP / 365-style deals to Microsoft logo
        return 'microsoft';
    }

    /**
     * Plan list icon: Tizzy / Google / Microsoft brand PNGs under public/home/images.
     */
    public function planIconUrl(): string
    {
        return match ($this->planBrand()) {
            'tizzy' => asset('home/images/tizzy.png'),
            'google' => asset('home/images/google.png'),
            default => asset('home/images/microsoft.png'),
        };
    }

    /**
     * Match this employee's quotations/deals only (quotation.assigned_to or discount requester).
     * Does NOT include other employees' quotes on a shared/reassigned lead.
     * Orphan quotes (empty assigned_to) on leads they currently own are included.
     */
    public function scopeForEmployee($query, $employee)
    {
        $keys = Lead::assigneeKeys($employee);
        if ($keys === []) {
            return $query->whereRaw('1 = 0');
        }

        $lowerKeys = array_map(static fn ($k) => strtolower(trim((string) $k)), $keys);
        $userId = (int) ($employee->id ?? 0);

        $compactKeys = array_values(array_unique(array_filter(array_map(
            static fn ($k) => preg_replace('/[^a-z0-9]+/', '', $k) ?? '',
            $lowerKeys
        ))));

        return $query->where(function ($q) use ($lowerKeys, $compactKeys, $employee, $userId) {
            foreach ($lowerKeys as $key) {
                $q->orWhereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [$key]);
            }
            foreach ($compactKeys as $key) {
                if ($key === '') {
                    continue;
                }
                $q->orWhereRaw(
                    "LOWER(REGEXP_REPLACE(TRIM(COALESCE(assigned_to, '')), '[^a-zA-Z0-9]', '', 'g')) = ?",
                    [$key]
                );
            }
            if ($userId > 0) {
                $q->orWhere('discount_requested_by', $userId);
            }
            // Orphans only — not quotes already stamped to another employee
            $q->orWhere(function ($orphan) use ($employee) {
                $orphan->where(function ($empty) {
                    $empty->whereNull('assigned_to')
                        ->orWhereRaw("TRIM(COALESCE(assigned_to, '')) = ''");
                })->whereHas('lead', function ($lead) use ($employee) {
                    $lead->forEmployee($employee);
                });
            });
        });
    }

    /** Sales Manager: quotations/deals for self + team executives. */
    public function scopeForTeam($query, $manager)
    {
        $members = $manager instanceof \App\Models\CrmUser
            ? $manager->teamMemberUsers()
            : collect([$manager]);

        if ($members->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($members) {
            foreach ($members as $member) {
                $q->orWhere(function ($sub) use ($member) {
                    $sub->forEmployee($member);
                });
            }
        });
    }

    public function siblingQuery()
    {
        $query = static::query();

        if ($this->lead_id) {
            return $query->where('lead_id', $this->lead_id);
        }

        return $query->where('email', $this->email)->whereNull('lead_id');
    }

    public function isLatest(): bool
    {
        if (isset($this->attributes['is_latest_version'])) {
            return (bool) $this->attributes['is_latest_version'];
        }

        return (int) $this->siblingQuery()->max('id') === (int) $this->id;
    }

    public function isLocked(): bool
    {
        if (isset($this->attributes['is_locked'])) {
            return (bool) $this->attributes['is_locked'];
        }

        return strtolower((string) $this->invoice_status) === 'approved'
            || strtolower((string) ($this->quotation_status ?? '')) === 'approved';
    }

    public static function attachVersions($quotations): void
    {
        $items = collect($quotations instanceof \Illuminate\Support\Collection ? $quotations->all() : $quotations);
        if ($items->isEmpty()) {
            return;
        }

        $leadIds = $items->pluck('lead_id')->filter()->unique()->values();
        $emails = $items->whereNull('lead_id')->pluck('email')->filter()->unique()->values();

        $siblings = collect();
        if ($leadIds->isNotEmpty()) {
            $siblings = $siblings->merge(static::whereIn('lead_id', $leadIds)->orderBy('id')->get(['id', 'lead_id', 'email', 'invoice_status']));
        }
        if ($emails->isNotEmpty()) {
            $siblings = $siblings->merge(
                static::whereNull('lead_id')->whereIn('email', $emails)->orderBy('id')->get(['id', 'lead_id', 'email', 'invoice_status'])
            );
        }

        $grouped = $siblings->groupBy(fn ($q) => $q->lead_id ? 'l:' . $q->lead_id : 'e:' . $q->email);

        foreach ($items as $quotation) {
            $key = $quotation->lead_id ? 'l:' . $quotation->lead_id : 'e:' . $quotation->email;
            $group = collect($grouped->get($key, []))->sortBy('id')->values();
            $total = max($group->count(), 1);
            $index = $group->search(fn ($row) => (int) $row->id === (int) $quotation->id);
            $version = $index === false ? 1 : ($index + 1);
            $locked = strtolower((string) $quotation->invoice_status) === 'approved'
                || strtolower((string) ($quotation->quotation_status ?? '')) === 'approved';

            $quotation->setAttribute('version_no', $version);
            $quotation->setAttribute('version_total', $total);
            $quotation->setAttribute('is_latest_version', $version === $total);
            $quotation->setAttribute('is_locked', $locked);
        }
    }
}
