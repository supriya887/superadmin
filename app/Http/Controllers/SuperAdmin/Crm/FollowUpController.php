<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmNotification;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Traits\ScopesCrmOwnData;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class FollowUpController extends Controller
{
    use ScopesCrmOwnData;

    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $this->ensureFollowUpTypeColumns();
        $this->ensureMeetingSharedColumns();

        [$todayStart, $todayEnd] = $this->followUpDayBounds();
        $query = Lead::whereNotNull('follow_up_date');

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->search));
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw("LOWER(COALESCE(company_name, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(name, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(mobile, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(salutation, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(designation, '')) LIKE ?", [$like]);
            });
        }

        $filter = strtolower(trim((string) $request->input('filter', '')));
        // aliases (same idea as API)
        $filter = match ($filter) {
            'calls', 'phone' => 'call',
            'meetings', 'meet' => 'meeting',
            default => $filter,
        };

        // A search looks through every follow-up, including other date tabs.
        if ($request->filled('search')) {
            $filter = '';
        }

        if ($filter === 'overdue') {
            $query->where('follow_up_date', '<', $todayStart);
        } elseif ($filter === 'today') {
            $query->whereBetween('follow_up_date', [$todayStart, $todayEnd]);
        } elseif ($filter === 'upcoming') {
            $query->where('follow_up_date', '>', $todayEnd);
        } elseif ($filter === 'call') {
            $query->whereRaw('LOWER(TRIM(COALESCE(follow_up_type, \'\'))) = ?', ['call']);
        } elseif ($filter === 'meeting') {
            $query->whereRaw('LOWER(TRIM(COALESCE(follow_up_type, \'\'))) = ?', ['meeting']);
        }

        if ($request->filled('status')) {
            $status = trim((string) $request->status);
            $statusKey = strtolower($status);
            if (in_array($statusKey, ['quote send', 'quote sent', 'quotation send', 'quotation sent'], true)
                || $status === 'Quote Send') {
                $query->whereIn('lead_status', ['Quote Send', 'Quote Sent', 'Quotation Sent', 'Quotation Send']);
            } else {
                $query->whereRaw('LOWER(TRIM(COALESCE(lead_status, \'\'))) = ?', [$statusKey]);
            }
        }

        if (!$this->applyAssigneeListScope($query, $request) && $request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $assignedKey = strtolower(preg_replace('/[^a-z0-9]+/', '_', $assigned) ?? '');
            $assignedKey = trim($assignedKey, '_');
            $employee = CrmUser::query()
                ->where(function ($q) use ($assigned, $assignedKey) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if ($assignedKey !== '') {
                        $q->orWhereRaw(
                            "LOWER(TRIM(BOTH '_' FROM REGEXP_REPLACE(COALESCE(name, ''), '[^a-zA-Z0-9]+', '_', 'g'))) = ?",
                            [$assignedKey]
                        );
                    }
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
            if ($employee) {
                $query->forEmployee($employee);
            } else {
                $query->where(function ($q) use ($assigned, $assignedKey) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(assigned_to, \'\'))) = ?', [strtolower($assigned)]);
                    if ($assignedKey !== '' && $assignedKey !== strtolower($assigned)) {
                        $q->orWhereRaw(
                            "LOWER(TRIM(BOTH '_' FROM REGEXP_REPLACE(COALESCE(assigned_to, ''), '[^a-zA-Z0-9]+', '_', 'g'))) = ?",
                            [$assignedKey]
                        );
                    }
                });
            }
        }

        if ($request->filled('from')) {
            $query->where('follow_up_date', '>=', Carbon::parse($request->from, $this->followUpTimezone())->startOfDay());
        }

        if ($request->filled('to')) {
            $query->where('follow_up_date', '<=', Carbon::parse($request->to, $this->followUpTimezone())->endOfDay());
        }

        if ($request->attributes->get('followups_show_all')) {
            $perPage = max((clone $query)->count(), 1);
        } else {
            $perPage = (int) $request->input('per_page', 10);
            $perPage = max(1, min($perPage, 100));
        }
        $page = max(1, (int) $request->input('page', 1));

        $leads = $query
            ->orderBy('follow_up_date', 'desc')
            ->paginate($perPage, ['*'], 'page', $page)
            ->withQueryString();

        $employees = $this->filterAssignees();
        $leadStatuses = [];
        try {
            $leadStatuses = \App\Models\CrmLeadStatus::query()
                ->orderBy('name')
                ->pluck('name')
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $leadStatuses = [];
        }

        $filtersOpen = $request->boolean('filter_open')
            || $request->filled('status')
            || $request->filled('assigned_to')
            || $request->filled('from')
            || $request->filled('to');

        return view('superadmin.crm.followups.index', compact(
            'leads',
            'employees',
            'leadStatuses',
            'filtersOpen'
        ));
    }

    /**
     * Poll due / overdue follow-ups for CRM toast + header notifications.
     */
    public function poll(Request $request)
    {
        $this->applyOwnDataFilter($request);

        [$todayStart, $todayEnd] = $this->followUpDayBounds();
        $now = Carbon::now($this->followUpTimezone());
        // Remind at 15, 10, and 5 minutes before the follow-up, and again when it is due.
        $popupThreshold = $now->copy()->addMinutes(15);

        $sqlFormat = 'Y-m-d H:i:s';
        $todayStartSql = $todayStart->format($sqlFormat);
        $todayEndSql = $todayEnd->format($sqlFormat);
        $popupThresholdSql = $popupThreshold->format($sqlFormat);
        $soonEndSql = $now->copy()->addHours(2)->format($sqlFormat);

        
        $teamManager = $request->attributes->get('crm_team_scope_user');
        $scopeOwner = null;
        if ($teamManager instanceof CrmUser) {
            // keep team manager for forTeam below
        } elseif ($request->attributes->get('crm_own_scope_user') instanceof CrmUser) {
            $scopeOwner = $request->attributes->get('crm_own_scope_user');
        } elseif ($request->filled('assigned_to')) {
            $assigned = trim((string) $request->assigned_to);
            $scopeOwner = CrmUser::query()
                ->where(function ($q) use ($assigned) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($assigned)]);
                    if (ctype_digit($assigned)) {
                        $q->orWhere('id', (int) $assigned);
                    }
                })
                ->first();
        }

        $scoped = function () use ($teamManager, $scopeOwner, $request) {
            $q = Lead::query()->whereNotNull('follow_up_date');
            if ($teamManager instanceof CrmUser) {
                $this->applyAssigneeListScope($q, $request);
            } elseif ($scopeOwner instanceof CrmUser) {
                $q->forEmployee($scopeOwner);
            }

            return $q;
        };

        $mapLead = function (Lead $lead) use ($todayStart, $todayEnd, $now, $popupThreshold) {
            $due = $lead->follow_up_date
                ? Carbon::parse($lead->follow_up_date)->timezone($this->followUpTimezone())
                : null;
            $bucket = 'upcoming';
            $isDue = false;
            $isUpcomingSoon = false;
            $remindStage = null;
            if ($due) {
                if ($due->lt($todayStart)) {
                    $bucket = 'overdue';
                } elseif ($due->lte($todayEnd)) {
                    $bucket = 'today';
                }
                if ($due->lte($now)) {
                    $remindStage = 'due';
                } elseif ($due->lte($now->copy()->addMinutes(5))) {
                    $remindStage = '5';
                } elseif ($due->lte($now->copy()->addMinutes(10))) {
                    $remindStage = '10';
                } elseif ($due->lte($popupThreshold)) {
                    $remindStage = '15';
                }
                $isDue = $remindStage !== null;
                $isUpcomingSoon = in_array($remindStage, ['15', '10', '5'], true);
            }

            $assignee = $this->resolveFollowUpAssigneeLabel($lead->assigned_to);
            $type = strtolower(trim((string) ($lead->follow_up_type ?? '')));
            $type = in_array($type, ['call', 'meeting'], true) ? $type : null;
            $link = trim((string) ($lead->meeting_link ?? ''));

            return [
                'id' => $lead->id,
                'name' => $lead->name,
                'company_name' => $lead->company_name,
                'assigned_to' => $assignee,
                'lead_status' => $lead->lead_status,
                'follow_up_date' => $due ? $this->formatFollowUpDate($due) : null,
                'follow_up_label' => $due ? $this->formatFollowUpDate($due) : null,
                'follow_up_at' => $due ? $due->format('Y-m-d H:i:s') : null,
                'follow_up_note' => trim((string) ($lead->follow_up_note ?? '')),
                'follow_up_type' => $type,
                'follow_up_type_label' => $type === 'meeting' ? 'Meeting' : ($type === 'call' ? 'Call' : null),
                'meeting_link' => ($type === 'meeting' && $link !== '') ? $link : null,
                'bucket' => $bucket,
                'is_overdue' => $bucket === 'overdue',
                'is_today' => $bucket === 'today',
                'is_due' => $isDue,
                'is_upcoming_soon' => $isUpcomingSoon,
                'remind_stage' => $remindStage,
                'url' => route('crm.followups.show', $lead),
            ];
        };

        $overdueCount = $scoped()->where('follow_up_date', '<', $todayStartSql)->count();
        $todayCount = $scoped()->whereBetween('follow_up_date', [$todayStartSql, $todayEndSql])->count();
        $dueNowCount = $scoped()->where('follow_up_date', '<=', $popupThresholdSql)->count();

        $this->ensureFollowUpTypeColumns();
        $pollCols = [
            'id', 'name', 'company_name', 'assigned_to', 'lead_status', 'follow_up_date', 'follow_up_note',
        ];
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'follow_up_type')) {
            $pollCols[] = 'follow_up_type';
        }
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_link')) {
            $pollCols[] = 'meeting_link';
        }

        $items = $scoped()
            ->where('follow_up_date', '<=', $todayEndSql)
            ->orderByDesc('follow_up_date')
            ->limit(40)
            ->get($pollCols)
            ->map($mapLead)
            ->values();

        // Soonest upcoming reminder first, then older overdue follow-ups.
        $recentFromSql = $now->copy()->subMinutes(15)->format($sqlFormat);
        $dueNow = $scoped()
            ->where('follow_up_date', '<=', $popupThresholdSql)
            ->orderByRaw('CASE WHEN follow_up_date >= ? THEN 0 ELSE 1 END', [$recentFromSql])
            ->orderBy('follow_up_date')
            ->limit(30)
            ->get($pollCols)
            ->map($mapLead)
            ->values();

        // Toast-only: after the 15-min popup window, up to 2 hours ahead
        $soon = $scoped()
            ->where('follow_up_date', '>', $popupThresholdSql)
            ->where('follow_up_date', '<=', $soonEndSql)
            ->orderBy('follow_up_date')
            ->limit(10)
            ->get($pollCols)
            ->map(function (Lead $lead) use ($mapLead) {
                $row = $mapLead($lead);
                $row['bucket'] = 'soon';
                $row['is_soon'] = true;
                $row['is_due'] = false;
                $row['is_upcoming_soon'] = false;

                return $row;
            })
            ->values();

        $notificationFeed = $this->crmNotificationFeed();
        $chatFeed = app(\App\Http\Controllers\SuperAdmin\Crm\Api\NotificationController::class)->chatNotificationFeed();
        $notificationCount = $notificationFeed['unread_count'] + $chatFeed['unread_count'];

        return response()->json([
            'success' => true,
            'counts' => [
                'overdue' => $overdueCount,
                'today' => $todayCount,
                'due_now' => $dueNowCount,
                'total' => $overdueCount + $todayCount,
                'soon' => $soon->count(),
            ],
            'items' => $items,
            'due_now' => $dueNow,
            'soon' => $soon,
            'notifications' => $notificationFeed['items'],
            'chat_notifications' => $chatFeed['items'],
            'notification_count' => $notificationCount,
            'badge_count' => $overdueCount + $todayCount + $notificationCount,
            'server_time' => $now->toIso8601String(),
            'list_url' => route('crm.followups'),
            'overdue_url' => route('crm.followups', ['filter' => 'overdue']),
            'today_url' => route('crm.followups', ['filter' => 'today']),
        ]);
    }

    public function markCrmNotificationsRead(Request $request)
    {
        CrmNotification::ensureTable();
        $ids = $this->requestedCrmNotificationIds($request);
        $query = CrmNotification::query()->where('is_read', false);
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $updated = $query->update([
            'is_read' => true,
            'read_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read.',
            'updated' => $updated,
        ]);
    }

    public function deleteCrmNotification(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer|min:1',
        ]);

        CrmNotification::ensureTable();
        $deleted = CrmNotification::query()
            ->where('id', (int) $data['id'])
            ->delete();

        return response()->json([
            'success' => true,
            'message' => $deleted ? 'Notification deleted.' : 'Notification was not found.',
            'deleted' => $deleted,
        ]);
    }

    protected function crmNotificationFeed(): array
    {
        try {
            CrmNotification::ensureTable();
            $query = CrmNotification::query();

            $items = (clone $query)
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn (CrmNotification $notification) => $notification->toApiArray())
                ->all();

            return [
                // Same lead_name / company_name as the mobile API
                'items' => app(\App\Http\Controllers\SuperAdmin\Crm\Api\NotificationController::class)->withLeadInfo($items),
                'unread_count' => (clone $query)->where('is_read', false)->count(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Could not load CRM notifications for the web feed.', [
                'error' => $e->getMessage(),
            ]);

            return ['items' => [], 'unread_count' => 0];
        }
    }

    protected function requestedCrmNotificationIds(Request $request): array
    {
        $raw = $request->input('notification_ids', $request->input('id'));
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            $raw = preg_split('/[\s,;]+/', (string) $raw) ?: [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
    }

    public function show(Lead $lead)
    {
        $this->ensureTable();
        $this->ensureMeetingSharedColumns();
        $followups = $this->entriesFor($lead);

        if ($followups->isEmpty() && $lead->follow_up_date) {
            $this->record($lead, [
                'follow_up_date' => $lead->follow_up_date,
                'follow_up_note' => $lead->follow_up_note,
                'lead_status' => $lead->lead_status,
                'assigned_to' => $lead->assigned_to,
            ]);
            $followups = $this->entriesFor($lead);
        }

        $assignees = $this->assignees();

        return view('superadmin.crm.followups.show', compact('lead', 'followups', 'assignees'));
    }

    /**
     * Share meeting link: copy popup + email to lead (default) and optional extra addresses.
     */
    public function shareMeeting(Request $request, Lead $lead)
    {
        $this->ensureFollowUpTypeColumns();

        $data = $request->validate([
            'emails' => 'nullable|string',
            'primary_email' => 'nullable|email',
            'meeting_link' => 'nullable|string|max:500',
            'followup_id' => 'nullable|integer',
        ]);

        $link = trim((string) ($data['meeting_link'] ?? ''));
        if ($link === '') {
            $link = trim((string) ($lead->meeting_link ?? ''));
        }
        if ($link === '') {
            $latest = $this->entriesFor($lead)->first();
            $link = trim((string) optional($latest)->meeting_link);
        }
        if ($link === '' || !filter_var($link, FILTER_VALIDATE_URL)) {
            return back()->withErrors(['emails' => 'No valid meeting link found for this follow-up.']);
        }

        // Lead email is required and cannot be cancelled from the share popup.
        $primary = strtolower(trim((string) ($lead->email ?? '')));
        if ($primary === '' || !filter_var($primary, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors(['emails' => 'This lead has no valid email address.']);
        }

        $extra = collect(preg_split('/[\s,;]+/', (string) ($data['emails'] ?? '')) ?: [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->reject(fn ($email) => $email === $primary)
            ->unique()
            ->values();

        $emails = collect([$primary])->merge($extra)->unique()->values();

        $note = trim((string) ($lead->follow_up_note ?? ''));
        $host = $this->crmUser();
        $hostName = trim((string) optional($host)->name);
        $hostEmail = strtolower(trim((string) optional($host)->email));

        $this->configureCrmSmtp(false, false);
        $batch = $this->dispatchMeetingMails($lead, $emails, $link, $note, $hostName, $hostEmail);
        $sent = count($batch['sent_ok']);
        $failed = $batch['failed'];
        $lastError = $batch['last_error'];

        // Same as quotation: retry once on timeout via 465/ssl.
        if ($sent === 0 && $this->isSmtpTimeoutMessage($lastError)) {
            Log::warning('Meeting SMTP timeout — retrying on 465/ssl', [
                'lead_id' => $lead->id,
                'host' => config('mail.mailers.smtp.host'),
                'error' => $lastError,
            ]);
            $this->configureCrmSmtp(false, true);
            $batch = $this->dispatchMeetingMails($lead, $emails, $link, $note, $hostName, $hostEmail);
            $sent = count($batch['sent_ok']);
            $failed = $batch['failed'];
            $lastError = $batch['last_error'];
        }

        if ($sent === 0) {
            $hint = $lastError ?: 'Check MAIL_HOST / MAIL_PORT / credentials and laravel.log.';
            if ($this->isSmtpTimeoutMessage($hint)) {
                $hint = 'SMTP timed out connecting to ' . (string) config('mail.mailers.smtp.host')
                    . ':' . (string) config('mail.mailers.smtp.port')
                    . '. Check MAIL_HOST, MAIL_PORT, firewall, and MAIL_TIMEOUT.';
            }

            return back()->withErrors(['emails' => 'Could not send meeting invite. ' . $hint]);
        }

        $this->markMeetingShared($lead, $emails->all(), $link, $data['followup_id'] ?? null);

        $msg = 'Meeting invite shared with ' . $sent . ' recipient' . ($sent === 1 ? '' : 's') . '.';
        if ($failed !== []) {
            $msg .= ' Failed: ' . implode(', ', $failed) . '.';
        }

        return back()->with('success', $msg);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, string>  $emails
     * @return array{sent_ok: list<string>, failed: list<string>, last_error: ?string}
     */
    protected function dispatchMeetingMails(
        Lead $lead,
        $emails,
        string $link,
        string $note,
        string $hostName,
        string $hostEmail
    ): array {
        $sentOk = [];
        $failed = [];
        $lastError = null;

        foreach ($emails as $to) {
            try {
                Mail::mailer('smtp')->send('superadmin.crm.emails.meeting_invite', [
                    'lead' => $lead,
                    'meetingLink' => $link,
                    'note' => $note,
                    'hostName' => $hostName,
                    'hostEmail' => $hostEmail,
                ], function ($message) use ($to, $lead, $hostEmail) {
                    $company = $lead->company_name ?: $lead->name ?: 'Lead';
                    $contact = trim((string) ($lead->name ?? ''));
                    $subject = 'Meeting Invitation - ' . $company;
                    if ($contact !== '') {
                        $subject .= ' (' . $contact . ')';
                    }
                    $message->to($to)->subject($subject);
                    if ($hostEmail !== '' && filter_var($hostEmail, FILTER_VALIDATE_EMAIL) && $hostEmail !== $to) {
                        $message->replyTo($hostEmail);
                    }
                });
                $sentOk[] = $to;
            } catch (\Throwable $e) {
                $failed[] = $to;
                $lastError = $e->getMessage();
                Log::warning('Meeting invite email failed', [
                    'lead_id' => $lead->id,
                    'email' => $to,
                    'error' => $lastError,
                ]);
            }
        }

        return [
            'sent_ok' => $sentOk,
            'failed' => $failed,
            'last_error' => $lastError,
        ];
    }

    protected function configureCrmSmtp(bool $largeAttachment = false, bool $forceSsl465 = false): void
    {
        $configured = (int) config('mail.mailers.smtp.timeout', 15);
        $timeout = $largeAttachment ? max($configured, 45) : max($configured, 25);
        if ($timeout > 50) {
            $timeout = 50;
        }

        @ini_set('default_socket_timeout', (string) $timeout);
        @set_time_limit(max(60, $timeout + 15));
        @ini_set('max_execution_time', (string) max(60, $timeout + 15));

        $mailConfig = [
            'mail.mailers.smtp.timeout' => $timeout,
            'mail.mailers.smtp.stream.ssl.verify_peer' => false,
            'mail.mailers.smtp.stream.ssl.verify_peer_name' => false,
        ];
        if ($forceSsl465) {
            $mailConfig['mail.mailers.smtp.port'] = 465;
            $mailConfig['mail.mailers.smtp.encryption'] = 'ssl';
        } else {
            $mailConfig['mail.mailers.smtp.port'] = (int) env('MAIL_PORT', 587);
            $mailConfig['mail.mailers.smtp.encryption'] = env('MAIL_ENCRYPTION', 'tls');
        }

        config($mailConfig);

        try {
            Mail::purge('smtp');
        } catch (\Throwable $e) {
            // ignore
        }
    }

    protected function isSmtpTimeoutMessage(?string $message): bool
    {
        $message = (string) $message;

        return $message !== ''
            && (stripos($message, 'timed out') !== false || stripos($message, 'timeout') !== false);
    }

    /** Persist shared state on the lead so the detail page can show Shared. */
    protected function markMeetingShared(Lead $lead, array $emails, string $link, $followupId = null): void
    {
        $this->ensureMeetingSharedColumns();

        $payload = [];
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_shared_at')) {
            $payload['meeting_shared_at'] = now();
        }
        if (Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_shared_emails')) {
            $previous = $lead->meeting_shared_emails ?? [];
            if (!is_array($previous)) {
                $previous = [];
            }
            $payload['meeting_shared_emails'] = collect($previous)
                ->merge($emails)
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }
        if ($link !== '' && Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_link')) {
            $payload['meeting_link'] = $link;
        }
        if ($payload !== []) {
            $lead->forceFill($payload)->save();
        }

        $this->markFollowUpMeetingShared($lead, $emails, $link, $followupId);
    }

    protected function markFollowUpMeetingShared(Lead $lead, array $emails, string $link, $followupId = null): void
    {
        if (!Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_shared_at')) {
            return;
        }

        $query = DB::connection('pgsql_crm')->table('lead_followups')->where('lead_id', $lead->id);
        if ($followupId) {
            $query->where('id', (int) $followupId);
        } else {
            $query->where('meeting_link', $link)->orderByDesc('id');
        }
        $row = $query->first();
        if (!$row) {
            return;
        }

        $previous = $row->meeting_shared_emails ?? [];
        if (is_string($previous)) {
            $previous = json_decode($previous, true) ?: [];
        }
        if (!is_array($previous)) {
            $previous = [];
        }

        $update = [
            'meeting_shared_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_shared_emails')) {
            $update['meeting_shared_emails'] = json_encode(collect($previous)
                ->merge($emails)
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values()
                ->all());
        }

        DB::connection('pgsql_crm')->table('lead_followups')->where('id', $row->id)->update($update);
    }

    protected function ensureMeetingSharedColumns(): void
    {
        try {
            if (Schema::connection('pgsql_crm')->hasTable('leads')
                && !Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_shared_at')) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE leads ADD COLUMN IF NOT EXISTS meeting_shared_at timestamp NULL'
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::connection('pgsql_crm')->hasTable('leads')
                && !Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_shared_emails')) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE leads ADD COLUMN IF NOT EXISTS meeting_shared_emails jsonb NULL'
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::connection('pgsql_crm')->hasTable('lead_followups')
                && !Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_shared_at')) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE lead_followups ADD COLUMN IF NOT EXISTS meeting_shared_at timestamp NULL'
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::connection('pgsql_crm')->hasTable('lead_followups')
                && !Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_shared_emails')) {
                DB::connection('pgsql_crm')->statement(
                    'ALTER TABLE lead_followups ADD COLUMN IF NOT EXISTS meeting_shared_emails jsonb NULL'
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public function store(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'lead_status' => 'required|string|max:100',
            'assigned_to' => 'nullable|string|max:255',
            'follow_up_date' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/'],
            'follow_up_note' => 'nullable|string',
            'follow_up_type' => 'nullable|string|in:call,meeting',
            'meeting_link' => 'nullable|string|max:500',
        ], [
            'lead_status.required' => 'Lead Status is required.',
            'follow_up_date.regex' => 'Follow Up Date & Time must use a 4-digit year.',
        ]);

        $data = $this->normalizeMeetingLink($data);

        $this->record($lead, $data);
        $this->ensureFollowUpTypeColumns();
        $leadUpdate = $data;
        if (!Schema::connection('pgsql_crm')->hasColumn('leads', 'follow_up_type')) {
            unset($leadUpdate['follow_up_type']);
        }
        if (!Schema::connection('pgsql_crm')->hasColumn('leads', 'meeting_link')) {
            unset($leadUpdate['meeting_link']);
        }
        $lead->update($leadUpdate);

        return redirect()
            ->route('crm.followups.show', $lead)
            ->with('success', 'Follow-up added.');
    }

    public function record(Lead $lead, array $data): void
    {
        $this->ensureTable();
        $this->ensureFollowUpTypeColumns();

        $row = [
            'lead_id' => $lead->id,
            'follow_up_date' => $data['follow_up_date'] ?? null,
            'note' => $data['follow_up_note'] ?? null,
            'lead_status' => $data['lead_status'] ?? $lead->lead_status,
            'assigned_to' => $data['assigned_to'] ?? $lead->assigned_to,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'follow_up_type')) {
            $type = strtolower(trim((string) ($data['follow_up_type'] ?? '')));
            $row['follow_up_type'] = in_array($type, ['call', 'meeting'], true) ? $type : null;
        }

        if (Schema::connection('pgsql_crm')->hasColumn('lead_followups', 'meeting_link')) {
            $row['meeting_link'] = $data['meeting_link'] ?? null;
        }

        DB::connection('pgsql_crm')->table('lead_followups')->insert($row);
    }

    /** Keep meeting_link only when type is meeting; normalize empty → null. */
    protected function normalizeMeetingLink(array $data): array
    {
        $type = strtolower(trim((string) ($data['follow_up_type'] ?? '')));
        $link = trim((string) ($data['meeting_link'] ?? ''));
        if ($type !== 'meeting' || $link === '') {
            $data['meeting_link'] = null;
        } else {
            $data['meeting_link'] = $link;
        }

        return $data;
    }

    protected function entriesFor(Lead $lead)
    {
        return DB::connection('pgsql_crm')
            ->table('lead_followups')
            ->where('lead_id', $lead->id)
            ->orderByDesc('id')
            ->get()
            ->map(function ($row) {
                // Keep stdClass for Blade ($row->follow_up_date); format for display
                $row->follow_up_date = $this->formatFollowUpDate($row->follow_up_date ?? null);
                $row->created_at = $this->formatFollowUpDate($row->created_at ?? null);
                if (isset($row->meeting_shared_emails) && is_string($row->meeting_shared_emails)) {
                    $row->meeting_shared_emails = json_decode($row->meeting_shared_emails, true) ?: [];
                }

                return $row;
            })
            ->values();
    }

    /** Trim ISO → short date + time, e.g. "23 Nov 2026 12:00 AM". */
    protected function formatFollowUpDate($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $dt = $value instanceof Carbon ? $value->copy() : Carbon::parse($value);

            return $dt->timezone($this->followUpTimezone())->format('d M Y g:i A');
        } catch (\Throwable $e) {
            if (!is_string($value)) {
                return null;
            }
            // Strip T / ms / Z → "2026-11-22 18:30"
            $clean = preg_replace('/\.\d+/', '', str_replace('T', ' ', rtrim($value, 'Z'))) ?? $value;

            return trim(substr($clean, 0, 16));
        }
    }

    protected function followUpTimezone(): string
    {
        return (string) (config('app.timezone') ?: 'Asia/Kolkata');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function followUpDayBounds(): array
    {
        $tz = $this->followUpTimezone();
        $start = Carbon::now($tz)->startOfDay();
        $end = Carbon::now($tz)->endOfDay();

        return [$start, $end];
    }

    protected function resolveFollowUpAssigneeLabel($assigned): ?string
    {
        $raw = trim((string) ($assigned ?? ''));
        if ($raw === '') {
            return null;
        }
        if (ctype_digit($raw)) {
            $name = CrmUser::query()->where('id', (int) $raw)->value('name');

            return $name ? trim((string) $name) : ('Employee #' . $raw);
        }

        return $raw;
    }

    protected function assignees()
    {
        return $this->filterAssignees();
    }

    /** Employees for follow-up list filters. SM → team only. */
    protected function filterAssignees()
    {
        try {
            $user = $this->crmUser();
            if ($user && $this->crmSeesTeam($user) && !$this->crmSeesAll($user)) {
                return $user->teamMemberUsers()
                    ->pluck('name')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values();
            }
            if ($user && !$this->crmSeesAll($user)) {
                return collect([trim((string) $user->name)])->filter()->values();
            }

            return CrmUser::query()
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('name')   
                ->pluck('name')
                ->filter()
                ->unique()
                ->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    protected function ensureTable(): void
    {
        if (Schema::connection('pgsql_crm')->hasTable('lead_followups')) {
            $this->ensureFollowUpTypeColumns();
            return;
        }

        try {
            DB::connection('pgsql_crm')->statement("
                CREATE TABLE IF NOT EXISTS lead_followups (
                    id serial PRIMARY KEY,
                    lead_id bigint NOT NULL,
                    follow_up_date timestamp NULL,
                    note text NULL,
                    lead_status varchar(100) NULL,
                    assigned_to varchar(255) NULL,
                    follow_up_type varchar(20) NULL,
                    created_at timestamp NULL,
                    updated_at timestamp NULL
                )
            ");
        } catch (\Throwable $e) {
            // table may already exist
        }

        $this->ensureFollowUpTypeColumns();
    }

    /** Add follow_up_type (call|meeting) + meeting_link on leads + lead_followups. */
    protected function ensureFollowUpTypeColumns(): void
    {
        foreach (['leads', 'lead_followups'] as $table) {
            try {
                if (Schema::connection('pgsql_crm')->hasTable($table)
                    && !Schema::connection('pgsql_crm')->hasColumn($table, 'follow_up_type')) {
                    DB::connection('pgsql_crm')->statement(
                        "ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS follow_up_type varchar(20) NULL"
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }

            try {
                if (Schema::connection('pgsql_crm')->hasTable($table)
                    && !Schema::connection('pgsql_crm')->hasColumn($table, 'meeting_link')) {
                    DB::connection('pgsql_crm')->statement(
                        "ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS meeting_link varchar(500) NULL"
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }
}
