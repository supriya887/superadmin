<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pgsql_crm';

    public function up(): void
    {
        $db = DB::connection('pgsql_crm');

        foreach ([
            'domain_name' => 'varchar(255) NULL',
            'sac' => 'varchar(50) NULL',
            'domain_start' => 'date NULL',
            'domain_end' => 'date NULL',
            'domain_rate' => 'numeric(12,2) NULL',
        ] as $column => $type) {
            if (Schema::connection('pgsql_crm')->hasTable('quotations')
                && !Schema::connection('pgsql_crm')->hasColumn('quotations', $column)) {
                $db->statement('ALTER TABLE quotations ADD COLUMN IF NOT EXISTS ' . $column . ' ' . $type);
            }
        }

        if (Schema::connection('pgsql_crm')->hasTable('crm_orders')
            && !Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'domain_name')) {
            $db->statement('ALTER TABLE crm_orders ADD COLUMN IF NOT EXISTS domain_name varchar(255) NULL');
        }

        if (Schema::connection('pgsql_crm')->hasColumn('quotations', 'domain_name')
            && Schema::connection('pgsql_crm')->hasColumn('leads', 'domain')) {
            $db->statement("
                UPDATE quotations q
                SET domain_name = NULLIF(BTRIM(l.domain), '')
                FROM leads l
                WHERE q.lead_id = l.id
                  AND (q.domain_name IS NULL OR BTRIM(q.domain_name) = '')
                  AND l.domain IS NOT NULL
                  AND BTRIM(l.domain) <> ''
            ");
        }

        if (Schema::connection('pgsql_crm')->hasTable('crm_orders')
            && Schema::connection('pgsql_crm')->hasColumn('crm_orders', 'domain_name')
            && Schema::connection('pgsql_crm')->hasColumn('quotations', 'domain_name')) {
            $db->statement("
                UPDATE crm_orders o
                SET domain_name = NULLIF(BTRIM(q.domain_name), '')
                FROM quotations q
                WHERE o.quotation_id = q.id
                  AND (o.domain_name IS NULL OR BTRIM(o.domain_name) = '')
                  AND q.domain_name IS NOT NULL
                  AND BTRIM(q.domain_name) <> ''
            ");
        }
    }

    public function down(): void
    {
        // Domain columns stay. Older rows may already use them.
    }
};
