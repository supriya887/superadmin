<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::connection('pgsql_billing')->hasTable('orders')) {
            return;
        }

        Schema::connection('pgsql_billing')->table('orders', function (Blueprint $table) {
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_sync_status')) {
                $table->string('tally_sync_status', 50)->nullable();
            }
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_ref')) {
                $table->string('tally_ref', 191)->nullable();
            }
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_synced_at')) {
                $table->timestamp('tally_synced_at')->nullable();
            }
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_invoice_no')) {
                $table->string('tally_invoice_no', 191)->nullable();
            }
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_invoice_date')) {
                $table->date('tally_invoice_date')->nullable();
            }
            if (!Schema::connection('pgsql_billing')->hasColumn('orders', 'tally_invoice_pdf_url')) {
                $table->text('tally_invoice_pdf_url')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::connection('pgsql_billing')->hasTable('orders')) {
            return;
        }

        Schema::connection('pgsql_billing')->table('orders', function (Blueprint $table) {
            foreach ([
                'tally_sync_status',
                'tally_ref',
                'tally_synced_at',
                'tally_invoice_no',
                'tally_invoice_date',
                'tally_invoice_pdf_url',
            ] as $col) {
                if (Schema::connection('pgsql_billing')->hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
