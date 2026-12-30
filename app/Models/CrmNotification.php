<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CrmNotification extends Model
{
    protected $connection = 'pgsql_crm';

    protected $table = 'crm_notifications';

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'link',
        'ref_type',
        'ref_id',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'ref_id' => 'integer',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public static function ensureTable(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('crm_notifications')) {
            return;
        }

        Schema::connection('pgsql_crm')->create('crm_notifications', function ($table) {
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

    /** Create a notification for one CRM user. */
    public static function createForUser(
        int $userId,
        string $title,
        ?string $message = null,
        string $type = 'general',
        ?string $link = null,
        ?string $refType = null,
        ?int $refId = null
    ): ?self {
        if ($userId <= 0 || trim($title) === '') {
            return null;
        }

        try {
            static::ensureTable();

            $notification = static::query()->create([
                'user_id' => $userId,
                'type' => $type !== '' ? $type : 'general',
                'title' => trim($title),
                'message' => $message !== null ? trim($message) : null,
                'link' => $link,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'is_read' => false,
            ]);

            // Mobile push (never breaks the CRM action if FCM fails).
            try {
                app(\App\Services\CrmPushService::class)->sendToCrmUser(
                    $userId,
                    trim($title),
                    $message !== null ? trim($message) : '',
                    [
                        'type' => $notification->type,
                        'link' => $link,
                        'ref_type' => $refType,
                        'ref_id' => $refId,
                        'notification_id' => $notification->id,
                    ]
                );
            } catch (\Throwable $e) {
                // ignore
            }

            return $notification;
        } catch (\Throwable $e) {
            error_log('Failed to create CRM notification: ' . json_encode([
                'user_id' => $userId,
                'type' => $type,
                'error' => $e->getMessage(),
            ], JSON_PARTIAL_OUTPUT_ON_ERROR));

            return null;
        }
    }

    /** approved / rejected / pending for approval notices, else null. */
    public function approvalStatus(): ?string
    {
        if ($this->type === 'discount_approval') {
            return 'pending';
        }
        if (!in_array($this->type, ['quotation_decision', 'invoice_decision', 'discount_decision'], true)) {
            return null;
        }

        $title = strtolower((string) $this->title);
        if (str_contains($title, 'reject')) {
            return 'rejected';
        }

        return str_contains($title, 'approv') ? 'approved' : null;
    }

    public function toApiArray(): array
    {
        $status = $this->approvalStatus();

        $moduleKey = match ($this->type) {
            'lead_assignment' => 'leads',
            'discount_approval' => 'discount_approval',
            'discount_decision' => 'discount_status',
            'quotation_decision', 'invoice_decision' => 'quotations',
            'deal_activated', 'deal_invoice_sent', 'deal_payment_status' => 'crm_deals',
            default => null,
        };

        return [
            'id' => $this->id,
            'type' => $this->type,
            'module_key' => $moduleKey,
            'is_approval' => $status !== null,
            'status' => $status,
            'status_label' => $status ? ucfirst($status) : null,
            'title' => $this->title,
            'message' => $this->message,
            'link' => $this->link,
            'ref_type' => $this->ref_type,
            'ref_id' => $this->ref_id,
            'is_read' => (bool) $this->is_read,
            'read_at' => optional($this->read_at)?->toIso8601String(),
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'time_ago' => optional($this->created_at)?->diffForHumans(),
        ];
    }
}
