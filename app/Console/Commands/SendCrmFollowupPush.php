<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\CrmPushService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Mobile push for CRM follow-ups due in the next 15 minutes (runs every minute).
 * Each follow-up time is pushed once per assignee.
 */
class SendCrmFollowupPush extends Command
{
    protected $signature = 'crm:followup-push {--minutes=15 : Remind this many minutes before}';

    protected $description = 'Send mobile push reminders for upcoming CRM follow-ups';

    public function handle(CrmPushService $push): int
    {
        $tz = (string) (config('app.timezone') ?: 'Asia/Kolkata');
        $minutes = max(1, (int) $this->option('minutes'));
        $now = Carbon::now($tz);
        $from = $now->copy()->subMinutes(5)->format('Y-m-d H:i:s');
        $to = $now->copy()->addMinutes($minutes)->format('Y-m-d H:i:s');

        $leads = Lead::query()
            ->whereNotNull('follow_up_date')
            ->whereNotNull('assigned_to')
            ->where('follow_up_date', '>=', $from)
            ->where('follow_up_date', '<=', $to)
            ->orderBy('follow_up_date')
            ->limit(500)
            ->get();

        $sent = 0;
        foreach ($leads as $lead) {
            $due = Carbon::parse($lead->follow_up_date, $tz);
            $key = 'crm_followup_push:' . $lead->id . ':' . $due->format('YmdHi');
            if (!Cache::add($key, 1, now()->addDay())) {
                continue;
            }

            $userId = $push->userIdFromAssignee($lead->assigned_to);
            if ($userId <= 0) {
                continue;
            }

            $type = strtolower(trim((string) ($lead->follow_up_type ?? '')));
            $label = $type === 'meeting' ? 'Meeting' : ($type === 'call' ? 'Call' : 'Follow-up');
            $who = trim((string) ($lead->company_name ?: $lead->name)) ?: ('Lead #' . $lead->id);

            $sent += $push->sendToCrmUser(
                $userId,
                $label . ' reminder',
                $who . ' at ' . $due->format('h:i A'),
                [
                    'type' => 'follow_up',
                    'lead_id' => $lead->id,
                    'link' => route('crm.followups.show', $lead->id),
                ]
            );
        }

        $this->info("Follow-ups checked: {$leads->count()}, pushes sent: {$sent}");

        return self::SUCCESS;
    }
}
