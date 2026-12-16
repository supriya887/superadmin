<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pgsql_crm';

    public function up(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('crm_attendance_sessions')) {
            return;
        }

        Schema::connection('pgsql_crm')->create('crm_attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->timestamp('login_at')->index();
            $table->timestamp('logout_at')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('source', 30)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'login_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('pgsql_crm')->dropIfExists('crm_attendance_sessions');
    }
};
