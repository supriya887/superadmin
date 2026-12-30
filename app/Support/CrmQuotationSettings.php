<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * CRM Settings → Quotation & Invoice defaults (stored as JSON on the public disk).
 */
class CrmQuotationSettings
{
    public const FILE = 'crm/quotation-settings.json';
    public const DEFAULT_VALIDITY_DAYS = 15;
    public const DEFAULT_PAYMENT_DUE_DAYS = 15;
    public const MAX_DAYS = 365;

    public static function all(): array
    {
        $saved = [];
        try {
            if (Storage::disk('public')->exists(self::FILE)) {
                $saved = json_decode((string) Storage::disk('public')->get(self::FILE), true) ?: [];
            }
        } catch (\Throwable $e) {
            $saved = [];
        }

        return [
            'quotation_validity_days' => self::clampDays($saved['quotation_validity_days'] ?? null, self::DEFAULT_VALIDITY_DAYS),
            'invoice_payment_due_days' => self::clampDays($saved['invoice_payment_due_days'] ?? null, self::DEFAULT_PAYMENT_DUE_DAYS),
            'updated_at' => $saved['updated_at'] ?? null,
        ];
    }

    public static function validityDays(): int
    {
        return self::all()['quotation_validity_days'];
    }

    public static function paymentDueDays(): int
    {
        return self::all()['invoice_payment_due_days'];
    }

    public static function save(int $validityDays, int $paymentDueDays): array
    {
        $data = [
            'quotation_validity_days' => self::clampDays($validityDays, self::DEFAULT_VALIDITY_DAYS),
            'invoice_payment_due_days' => self::clampDays($paymentDueDays, self::DEFAULT_PAYMENT_DUE_DAYS),
            'updated_at' => now()->toDateTimeString(),
        ];

        Storage::disk('public')->makeDirectory('crm');
        Storage::disk('public')->put(self::FILE, json_encode($data));

        return $data;
    }

    public static function rules(): array
    {
        return [
            'quotation_validity_days' => 'required|integer|min:1|max:' . self::MAX_DAYS,
            'invoice_payment_due_days' => 'required|integer|min:0|max:' . self::MAX_DAYS,
        ];
    }

    protected static function clampDays($value, int $default): int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return max(0, min(self::MAX_DAYS, (int) $value));
    }
}
