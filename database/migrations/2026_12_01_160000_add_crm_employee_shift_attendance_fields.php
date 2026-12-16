<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pgsql_crm';

    public function up(): void
    {
        $schema = Schema::connection('pgsql_crm');

        if ($schema->hasTable('crm_users')) {
            $schema->table('crm_users', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('crm_users', 'shift_start')) {
                    $table->time('shift_start')->default('09:30:00');
                }
                if (!$schema->hasColumn('crm_users', 'shift_end')) {
                    $table->time('shift_end')->default('18:30:00');
                }
            });
        }

        if ($schema->hasTable('crm_attendance_sessions')) {
            $schema->table('crm_attendance_sessions', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('crm_attendance_sessions', 'scheduled_start_at')) {
                    $table->timestamp('scheduled_start_at')->nullable();
                }
                if (!$schema->hasColumn('crm_attendance_sessions', 'scheduled_end_at')) {
                    $table->timestamp('scheduled_end_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('pgsql_crm');

        if ($schema->hasTable('crm_users')) {
            $schema->table('crm_users', function (Blueprint $table) use ($schema) {
                if ($schema->hasColumn('crm_users', 'shift_start')) {
                    $table->dropColumn('shift_start');
                }
                if ($schema->hasColumn('crm_users', 'shift_end')) {
                    $table->dropColumn('shift_end');
                }
            });
        }

        if ($schema->hasTable('crm_attendance_sessions')) {
            $schema->table('crm_attendance_sessions', function (Blueprint $table) use ($schema) {
                if ($schema->hasColumn('crm_attendance_sessions', 'scheduled_start_at')) {
                    $table->dropColumn('scheduled_start_at');
                }
                if ($schema->hasColumn('crm_attendance_sessions', 'scheduled_end_at')) {
                    $table->dropColumn('scheduled_end_at');
                }
            });
        }
    }
};
