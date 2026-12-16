<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pgsql_crm';

    public function up(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('crm_notifications')) {
            return;
        }

        Schema::connection('pgsql_crm')->create('crm_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 50)->default('general')->index();
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('link')->nullable();
            $table->string('ref_type', 50)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql_crm')->dropIfExists('crm_notifications');
    }
};
