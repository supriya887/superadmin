<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CrmSetting extends Model
{
    protected $connection = 'pgsql_crm';

    protected $table = 'crm_settings';

    protected $fillable = [
        'setting_key',
        'setting_value',
    ];

    public static function ensureTable(): void
    {
        try {
            if (Schema::connection('pgsql_crm')->hasTable('crm_settings')) {
                // Migrate legacy "key"/"value" columns if an older broken table exists
                $hasSettingKey = Schema::connection('pgsql_crm')->hasColumn('crm_settings', 'setting_key');
                if (!$hasSettingKey) {
                    DB::connection('pgsql_crm')->statement('
                        ALTER TABLE crm_settings
                        ADD COLUMN IF NOT EXISTS setting_key VARCHAR(100) NULL,
                        ADD COLUMN IF NOT EXISTS setting_value TEXT NULL
                    ');
                    try {
                        DB::connection('pgsql_crm')->statement('
                            UPDATE crm_settings
                            SET setting_key = "key", setting_value = value
                            WHERE setting_key IS NULL
                        ');
                    } catch (\Throwable $e) {
                        // Legacy columns may not exist — ignore
                    }
                    try {
                        DB::connection('pgsql_crm')->statement('
                            CREATE UNIQUE INDEX IF NOT EXISTS crm_settings_setting_key_unique
                            ON crm_settings (setting_key)
                        ');
                    } catch (\Throwable $e) {
                        // ignore
                    }
                }

                return;
            }

            DB::connection('pgsql_crm')->statement("
                CREATE TABLE IF NOT EXISTS crm_settings (
                    id BIGSERIAL PRIMARY KEY,
                    setting_key VARCHAR(100) NOT NULL,
                    setting_value TEXT NULL,
                    created_at TIMESTAMP NULL,
                    updated_at TIMESTAMP NULL
                )
            ");
            DB::connection('pgsql_crm')->statement('
                CREATE UNIQUE INDEX IF NOT EXISTS crm_settings_setting_key_unique
                ON crm_settings (setting_key)
            ');
        } catch (\Throwable $e) {
            Log::warning('crm_settings ensureTable failed', ['error' => $e->getMessage()]);
            // Do not throw — page/API should still work via file fallback
        }
    }

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            static::ensureTable();

            $row = static::query()->where('setting_key', $key)->first();

            return $row && $row->setting_value !== null && $row->setting_value !== ''
                ? (string) $row->setting_value
                : $default;
        } catch (\Throwable $e) {
            Log::warning('CrmSetting::getValue failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $default;
        }
    }

    public static function setValue(string $key, ?string $value): void
    {
        try {
            static::ensureTable();

            static::query()->updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        } catch (\Throwable $e) {
            Log::warning('CrmSetting::setValue failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
