<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('pgsql_billing');

        if ($schema->hasTable('tally_invoices')) {
            return;
        }

        $schema->create('tally_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('order_no', 191)->nullable()->index();
            $table->string('invoice_no', 191)->index();
            $table->date('invoice_date')->nullable();
            $table->string('tally_ref', 191)->nullable();
            $table->string('irn', 191)->nullable();
            $table->decimal('subtotal', 15, 2)->nullable();
            $table->decimal('gst_amount', 15, 2)->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->text('pdf_url')->nullable();
            $table->string('status', 50)->nullable()->default('saved');
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql_billing')->dropIfExists('tally_invoices');
    }
};
