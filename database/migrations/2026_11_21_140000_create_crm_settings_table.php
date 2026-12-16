<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pgsql_crm';

    public function up(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('crm_settings')) {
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

        DB::connection('pgsql_crm')->statement("
            CREATE UNIQUE INDEX IF NOT EXISTS crm_settings_setting_key_unique
            ON crm_settings (setting_key)
        ");
    }

    public function down(): void
    {
        Schema::connection('pgsql_crm')->dropIfExists('crm_settings');
    }
};
