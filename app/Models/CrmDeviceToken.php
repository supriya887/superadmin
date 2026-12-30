<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** FCM device token for a CRM mobile app user. */
class CrmDeviceToken extends Model
{
    protected $connection = 'pgsql_crm';

    protected $table = 'crm_device_tokens';

    protected $fillable = [
        'crm_user_id',
        'user_type',
        'device_id',
        'fcm_token',
        'platform',
        'device_name',
        'is_active',
        'last_used_at',
    ];

    protected $casts = [
        'crm_user_id' => 'integer',
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    /** user_type: crm = CRM employee (crm_users.id), admin = super admin panel user (session userId). */
    public static function ensureTable(): void
    {
        $schema = Schema::connection('pgsql_crm');
        if ($schema->hasTable('crm_device_tokens')) {
            if (!$schema->hasColumn('crm_device_tokens', 'user_type')) {
                $schema->table('crm_device_tokens', function ($table) {
                    $table->string('user_type', 10)->default('crm');
                });
            }

            return;
        }

        $schema->create('crm_device_tokens', function ($table) {
            $table->id();
            $table->unsignedBigInteger('crm_user_id')->index();
            $table->string('user_type', 10)->default('crm');
            $table->string('device_id', 191)->nullable()->index();
            $table->text('fcm_token');
            $table->string('platform', 20)->default('android');
            $table->string('device_name', 120)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }
}
