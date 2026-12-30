<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmNotification;
use App\Models\Lead;
use App\Models\Quotation;
use App\Support\CrmPermissions;
use App\Traits\ScopesCrmOwnData;
use App\Http\Controllers\SuperAdmin\Crm\ChatController as WebChatController;
use App\Http\Controllers\SuperAdmin\Crm\FollowUpController as WebFollowUpController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * CRM notification tab + bell popup.
 * read  → is_read = true (item stays in list)
 * delete → remove from the user's list, or any CRM user's list for admins
 */
class NotificationController extends Controller
{
    use ScopesCrmOwnData;

    /** Notification tab list. */
    public function index(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $payload = $this->followupPayload($request);
        $followupItems = $this->applyDismissFilter($this->markReadFlags($this->formatItems($payload)));
        $counts = $this->countsFromItems($followupItems);
        $notificationFeed = $this->crmNotificationFeed();
        $chatFeed = $this->chatNotificationFeed();
        $item = $this->combinedItemList($followupItems, $notificationFeed['items'], $chatFeed['items']);
        $crmUnread = $notificationFeed['unread_count'] + $chatFeed['unread_count'];
        $unread = $this->unreadCount($followupItems) + $crmUnread;

        return response()->json([
            'success' => true,
            'message' => 'Notifications fetched.',
            'data' => [
                'title' => 'Notifications',
                'subtitle' => $crmUnread > 0
                    ? $crmUnread . ' unread notification' . ($crmUnread === 1 ? '' : 's')
                        . ($counts['due'] > 0 ? ' · ' . $counts['due'] . ' due follow-ups' : '')
                    : ($counts['due'] > 0
                        ? ($counts['due'] . ' due · ' . $counts['overdue'] . ' overdue')
                        : 'No new notifications'),
                'badge_count' => $unread,
                'counts' => $counts,
                'items' => $item,
                'item' => $item,
                'notifications' => $notificationFeed['items'],
                'notifications_by_module' => $notificationFeed['by_module'],
                'notification_count' => $notificationFeed['unread_count'],
                'chat_notifications' => $chatFeed['items'],
                'chat_notification_count' => $chatFeed['unread_count'],
                'list_url' => $payload['list_url'] ?? null,
                'overdue_url' => $payload['overdue_url'] ?? null,
                'today_url' => $payload['today_url'] ?? null,
            ],
        ]);
    }

    /** Bell / popup. */
    public function popup(Request $request)
    {
        $this->applyOwnDataFilter($request);
        $payload = $this->followupPayload($request);
        $followupItems = $this->applyDismissFilter($this->markReadFlags($this->formatItems($payload)));
        $counts = $this->countsFromItems($followupItems);
        $notificationFeed = $this->crmNotificationFeed();
        $chatFeed = $this->chatNotificationFeed();
        $item = array_slice(
            $this->combinedItemList($followupItems, $notificationFeed['items'], $chatFeed['items']),
            0,
            20
        );
        $crmUnread = $notificationFeed['unread_count'] + $chatFeed['unread_count'];
        $unread = $this->unreadCount($followupItems) + $crmUnread;
        $firstUnread = collect($followupItems)->first(fn ($row) => empty($row['is_read']));
        $firstCrmUnread = collect($notificationFeed['items'])
            ->merge($chatFeed['items'])
            ->first(fn ($row) => empty($row['is_read']));
        // Approved / rejected / pending approval beats follow-up reminders.
        $firstApproval = collect($notificationFeed['items'])
            ->first(fn ($row) => empty($row['is_read']) && !empty($row['is_approval']));
        if ($firstApproval) {
            $firstUnread = null;
            $firstCrmUnread = $firstApproval;
        }
        $popup = $firstUnread ? [
            'title' => !empty($firstUnread['is_overdue']) ? 'Overdue Follow-up' : 'Follow-up Reminder',
            'message' => $firstUnread['title'] . ' — ' . $firstUnread['label']
                . ($firstUnread['follow_up_label'] ? (' · ' . $firstUnread['follow_up_label']) : ''),
            'company_name' => $firstUnread['title'],
            'label' => $firstUnread['label'],
            'lead_status' => $firstUnread['lead_status'],
            'meta' => $firstUnread['meta'],
            'link' => $firstUnread['url'],
            'type' => 'follow_up',
            'id' => $firstUnread['id'],
            'lead_id' => $firstUnread['lead_id'] ?? null,
            'lead_name' => $firstUnread['lead_name'] ?? null,
            'is_read' => false,
        ] : ($firstCrmUnread ? [
            'title' => $firstCrmUnread['title'],
            'message' => $firstCrmUnread['message'],
            'link' => $firstCrmUnread['link'],
            'type' => $firstCrmUnread['type'],
            'is_approval' => (bool) ($firstCrmUnread['is_approval'] ?? false),
            'status' => $firstCrmUnread['status'] ?? null,
            'status_label' => $firstCrmUnread['status_label'] ?? null,
            'ref_type' => $firstCrmUnread['ref_type'] ?? null,
            'ref_id' => $firstCrmUnread['ref_id'] ?? null,
            'id' => $firstCrmUnread['id'],
            'lead_id' => $firstCrmUnread['lead_id'] ?? null,
            'lead_name' => $firstCrmUnread['lead_name'] ?? null,
            'company_name' => $firstCrmUnread['company_name'] ?? null,
            'is_read' => false,
        ] : null);

        return response()->json([
            'success' => true,
            'message' => 'Notification popup fetched.',
            'data' => [
                'title' => 'Notifications',
                'subtitle' => $crmUnread > 0
                    ? $crmUnread . ' unread notification' . ($crmUnread === 1 ? '' : 's')
                        . ($counts['due'] > 0 ? ' · ' . $counts['due'] . ' due follow-ups' : '')
                    : ($counts['due'] > 0
                        ? ($counts['due'] . ' due · ' . $counts['overdue'] . ' overdue')
                        : 'No new notifications'),
                'badge_count' => $unread,
                'counts' => $counts,
                'notifications' => $notificationFeed['items'],
                'notifications_by_module' => $notificationFeed['by_module'],
                'notification_count' => $notificationFeed['unread_count'],
                'chat_notifications' => $chatFeed['items'],
                'chat_notification_count' => $chatFeed['unread_count'],
                'popup' => $popup,
                'show_popup' => $popup !== null,
                'items' => $item,
                'item' => $item,
                'list_url' => $payload['list_url'] ?? null,
                'overdue_url' => $payload['overdue_url'] ?? null,
                'today_url' => $payload['today_url'] ?? null,
            ],
        ]);
    }

    /**
     * Build data.item / data.items: CRM notifications + follow-up reminders (whatever is showing).
     */
    protected function combinedItemList(array $followupItems, array $crmNotifications, array $chatNotifications = []): array
    {
        $crmRows = [];
        foreach ($crmNotifications as $row) {
            if (!is_array($row)) {
                continue;
            }
            $crmRows[] = [
                'id' => $row['id'] ?? null,
                'type' => $row['type'] ?? 'general',
                'module_key' => $row['module_key'] ?? null,
                'is_approval' => (bool) ($row['is_approval'] ?? false),
                'status' => $row['status'] ?? null,
                'status_label' => $row['status_label'] ?? null,
                'title' => $row['title'] ?? null,
                'message' => $row['message'] ?? null,
                'label' => $row['title'] ?? null,
                'subtitle' => $row['message'] ?? null,
                'meta' => $row['time_ago'] ?? null,
                'link' => $row['link'] ?? null,
                'url' => $row['link'] ?? null,
                'ref_type' => $row['ref_type'] ?? null,
                'ref_id' => $row['ref_id'] ?? null,
                'lead_id' => $row['lead_id'] ?? null,
                'lead_name' => $row['lead_name'] ?? null,
                'company_name' => $row['company_name'] ?? null,
                'is_read' => (bool) ($row['is_read'] ?? false),
                'read_at' => $row['read_at'] ?? null,
                'created_at' => $row['created_at'] ?? null,
                'time_ago' => $row['time_ago'] ?? null,
                'can_delete' => true,
                'source' => 'crm',
            ];
        }

        foreach ($chatNotifications as $row) {
            if (!is_array($row)) {
                continue;
            }
            $crmRows[] = [
                'id' => $row['id'] ?? null,
                'type' => 'chat_message',
                'module_key' => 'chat',
                'title' => $row['title'] ?? 'New CRM Chat Message',
                'message' => $row['message'] ?? null,
                'label' => $row['title'] ?? 'New CRM Chat Message',
                'subtitle' => $row['message'] ?? null,
                'meta' => $row['time_ago'] ?? null,
                'link' => $row['link'] ?? null,
                'url' => $row['link'] ?? null,
                'ref_type' => 'chat',
                'ref_id' => $row['chat_id'] ?? null,
                'chat_id' => $row['chat_id'] ?? null,
                'message_id' => $row['message_id'] ?? null,
                'sender_name' => $row['sender_name'] ?? null,
                'lead_id' => $row['lead_id'] ?? null,
                'lead_name' => $row['lead_name'] ?? null,
                'company_name' => $row['company_name'] ?? null,
                'is_read' => false,
                'read_at' => null,
                'created_at' => $row['created_at'] ?? null,
                'time_ago' => $row['time_ago'] ?? null,
                'can_delete' => false,
                'source' => 'chat',
            ];
        }

        $fuRows = [];
        foreach ($followupItems as $row) {
            if (!is_array($row)) {
                continue;
            }
            $row['source'] = 'follow_up';
            $fuRows[] = $row;
        }

        // CRM + chat newest first (read or not), then follow-ups
        usort($crmRows, static fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return array_values(array_merge($crmRows, $fuRows));
    }

    /**
     * Mark as read → is_read becomes true.
     * POST /api/crm/notifications/read
     * Optional body: id=121  (one item). No body = mark all current as read.
     */
    public function read(Request $request)
    {
        $this->ensureDismissTable();
        $userId = (int) optional($this->crmUser())->id;
        if ($userId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $notificationType = strtolower(trim((string) $request->input('notification_type', '')));
        // source = "source" field of the item: crm | chat | follow_up
        $source = strtolower(trim((string) $request->input('source', '')));
        if ($source === 'chat') {
            return $this->readChat($request);
        }

        $notificationIds = $this->requestCrmNotificationIds($request);
        if ($source === 'crm' && $notificationIds === []) {
            $notificationIds = $this->idsFromRequest($request, 'id');
        }
        // No source sent: a bare id that is one of my CRM notifications means that notification.
        if ($source === '' && $notificationIds === []) {
            $notificationIds = $this->ownCrmNotificationIds($userId, $this->idsFromRequest($request, 'id'));
            if ($notificationIds !== []) {
                $source = 'crm';
            }
        }
        $crmUpdated = 0;
        if ($source === 'crm' || $notificationType === 'crm' || $notificationType === 'all' || $notificationIds !== []) {
            $crmUpdated = $this->markCrmNotificationsRead(
                $userId,
                $notificationIds,
                CrmPermissions::isAdminRole($this->crmUser()?->role)
            );
        }

        $followupUpdated = 0;
        if ($source !== 'crm' && $notificationType !== 'crm') {
            $this->applyOwnDataFilter($request);
            $payload = $this->followupPayload($request);
            $items = $this->formatItems($payload);
            $ids = $this->requestLeadIds($request);
            if ($ids === []) {
                $ids = array_values(array_filter(array_map(
                    static fn ($row) => (int) ($row['id'] ?? 0),
                    $items
                )));
            }

            foreach ($ids as $id) {
                if ($id <= 0) {
                    continue;
                }
                $stamp = '1';
                foreach ($items as $row) {
                    if ((int) ($row['id'] ?? 0) === $id) {
                        $stamp = (string) ($row['follow_up_label'] ?? '1');
                        break;
                    }
                }

                DB::connection('pgsql_crm')->table('crm_notification_dismissals')->updateOrInsert(
                    ['user_id' => $userId, 'lead_id' => $id],
                    [
                        'kind' => 'read',
                        'stamp' => $stamp,
                        'until_at' => null,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $followupUpdated++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read.',
            'is_read' => true,
            'updated' => $crmUpdated + $followupUpdated,
        ]);
    }

    /** Mark chat(s) as read: chat_id / chat_ids / id. No id = all unread chats in the feed. */
    protected function readChat(Request $request)
    {
        $chatIds = $this->idsFromRequest($request, 'chat_id', 'chat_ids', 'id');
        if ($chatIds === []) {
            $chatIds = collect($this->chatNotificationFeed()['items'])
                ->pluck('chat_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        }

        $chat = app(WebChatController::class);
        foreach ($chatIds as $chatId) {
            $chat->markRead($chatId);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read.',
            'is_read' => true,
            'updated' => count($chatIds),
        ]);
    }

    /** Of these ids, the ones that are CRM notifications this user can see. */
    protected function ownCrmNotificationIds(int $userId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        CrmNotification::ensureTable();
        $query = CrmNotification::query()->whereIn('id', $ids);
        if (!CrmPermissions::isAdminRole($this->crmUser()?->role)) {
            $query->where('user_id', $userId);
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** First non-empty request key as a list of positive ints. */
    protected function idsFromRequest(Request $request, string ...$keys): array
    {
        foreach ($keys as $key) {
            $raw = $request->input($key);
            if ($raw === null || $raw === '') {
                continue;
            }
            if (!is_array($raw)) {
                $raw = preg_split('/[\s,;]+/', (string) $raw) ?: [];
            }

            return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
        }

        return [];
    }

    /**
     * Delete notification(s) from the list.
     * POST /api/crm/notifications/delete
     * Body: id=121  or omit = clear all current
     */
    public function destroy(Request $request)
    {
        $this->ensureDismissTable();
        $userId = (int) optional($this->crmUser())->id;
        if ($userId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $notificationType = strtolower(trim((string) $request->input('notification_type', '')));
        $notificationIds = $this->requestCrmNotificationIds($request);
        $crmOnly = $notificationType === 'crm' || $notificationIds !== [];
        $crmDeleted = 0;
        if ($crmOnly || $notificationType === 'all') {
            $crmDeleted = $this->deleteCrmNotifications(
                $userId,
                $notificationIds,
                CrmPermissions::isAdminRole($this->crmUser()?->role)
            );
        }
        if ($crmOnly && $notificationType !== 'all') {
            return response()->json([
                'success' => true,
                'message' => $crmDeleted . ' notification' . ($crmDeleted === 1 ? '' : 's') . ' deleted.',
                'deleted' => $crmDeleted,
            ]);
        }

        $this->applyOwnDataFilter($request);
        $payload = $this->followupPayload($request);
        $items = $this->formatItems($payload);
        $ids = $this->requestLeadIds($request);
        if ($ids === []) {
            $ids = array_values(array_filter(array_map(
                static fn ($row) => (int) ($row['id'] ?? 0),
                $items
            )));
        }

        if ($ids === []) {
            return response()->json([
                'success' => true,
                'message' => 'No notifications to delete.',
                'deleted' => $crmDeleted,
            ]);
        }

        $deleted = 0;
        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }
            $stamp = '1';
            foreach ($items as $row) {
                if ((int) ($row['id'] ?? 0) === $id) {
                    $stamp = (string) ($row['follow_up_label'] ?? '1');
                    break;
                }
            }

            DB::connection('pgsql_crm')->table('crm_notification_dismissals')->updateOrInsert(
                ['user_id' => $userId, 'lead_id' => $id],
                [
                    'kind' => 'deleted',
                    'stamp' => $stamp,
                    'until_at' => null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
            $deleted++;
        }

        return response()->json([
            'success' => true,
            'message' => ($deleted + $crmDeleted) . ' notification' . ($deleted + $crmDeleted === 1 ? '' : 's') . ' deleted.',
            'deleted' => $deleted + $crmDeleted,
        ]);
    }

    protected function crmNotificationFeed(): array
    {
        $user = $this->crmUser();
        $userId = (int) optional($user)->id;
        if ($userId <= 0) {
            return ['items' => [], 'by_module' => [], 'unread_count' => 0];
        }

        try {
            CrmNotification::ensureTable();
            $isAdmin = CrmPermissions::isAdminRole($user->role);
            $query = CrmNotification::query();
            if (!$isAdmin) {
                $query->where('user_id', $userId);
            }

            $itemsQuery = (clone $query)->latest();
            if (!$isAdmin) {
                $itemsQuery->limit(50);
            }
            $items = $itemsQuery
                ->get()
                ->map(fn (CrmNotification $notification) => $notification->toApiArray())
                ->all();
            $items = $this->withLeadInfo($items);

            return [
                'items' => $items,
                'by_module' => collect($items)
                    ->groupBy(fn (array $notification) => ($notification['module_key'] ?? null) ?: 'general')
                    ->map(fn ($moduleItems) => $moduleItems->values()->all())
                    ->all(),
                'unread_count' => (clone $query)->where('is_read', false)->count(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Could not load CRM notifications for the API feed.', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return ['items' => [], 'by_module' => [], 'unread_count' => 0];
        }
    }

    /** Unread CRM chat messages (same unread rule as the chat list). */
    public function chatNotificationFeed(): array
    {
        try {
            $items = app(WebChatController::class)->unreadNotificationItems(30);

            return ['items' => $items, 'unread_count' => count($items)];
        } catch (\Throwable $e) {
            Log::warning('Could not load chat notifications for the API feed.', [
                'user_id' => optional($this->crmUser())->id,
                'error' => $e->getMessage(),
            ]);

            return ['items' => [], 'unread_count' => 0];
        }
    }

    /** Add lead_id, lead_name, company_name to CRM notifications (lead / quotation / deal refs). */
    public function withLeadInfo(array $items): array
    {
        $leadIds = [];
        $quoteIds = [];
        foreach ($items as $row) {
            $refId = (int) ($row['ref_id'] ?? 0);
            if ($refId <= 0) {
                continue;
            }
            $refType = strtolower((string) ($row['ref_type'] ?? ''));
            if ($refType === 'lead') {
                $leadIds[] = $refId;
            } elseif (in_array($refType, ['quotation', 'deal'], true)) {
                $quoteIds[] = $refId;
            }
        }

        $quotes = $quoteIds === []
            ? collect()
            : Quotation::query()->whereIn('id', array_unique($quoteIds))
                ->get(['id', 'lead_id', 'name', 'company_name'])->keyBy('id');
        $leadIds = array_merge($leadIds, $quotes->pluck('lead_id')->filter()->all());
        $leads = $leadIds === []
            ? collect()
            : Lead::query()->whereIn('id', array_unique($leadIds))
                ->get(['id', 'name', 'company_name'])->keyBy('id');

        foreach ($items as &$row) {
            $refId = (int) ($row['ref_id'] ?? 0);
            $refType = strtolower((string) ($row['ref_type'] ?? ''));
            $leadId = null;
            $leadName = null;
            $company = null;

            if ($refType === 'lead' && $refId > 0) {
                $lead = $leads->get($refId);
                $leadId = $lead ? (int) $lead->id : $refId;
                $leadName = $lead->name ?? null;
                $company = $lead->company_name ?? null;
            } elseif (in_array($refType, ['quotation', 'deal'], true) && $refId > 0) {
                $quote = $quotes->get($refId);
                $lead = $quote && $quote->lead_id ? $leads->get($quote->lead_id) : null;
                $leadId = $quote && $quote->lead_id ? (int) $quote->lead_id : null;
                $leadName = ($lead->name ?? null) ?: ($quote->name ?? null);
                $company = ($lead->company_name ?? null) ?: ($quote->company_name ?? null);
            }

            $row['lead_id'] = $leadId;
            $row['lead_name'] = $leadName ?: null;
            $row['company_name'] = $company ?: null;
        }
        unset($row);

        return $items;
    }

    protected function requestCrmNotificationIds(Request $request): array
    {
        $raw = $request->input(
            'notification_ids',
            $request->input('crm_notification_ids', $request->input('notification_id'))
        );
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            $raw = preg_split('/[\s,;]+/', (string) $raw) ?: [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn ($id) => $id > 0)));
    }

    protected function markCrmNotificationsRead(int $userId, array $ids, bool $allUsers = false): int
    {
        CrmNotification::ensureTable();
        $query = CrmNotification::query()->where('is_read', false);
        if (!$allUsers) {
            $query->where('user_id', $userId);
        }
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        return $query->update([
            'is_read' => true,
            'read_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function deleteCrmNotifications(int $userId, array $ids, bool $allUsers = false): int
    {
        CrmNotification::ensureTable();
        $query = CrmNotification::query();
        if (!$allUsers) {
            $query->where('user_id', $userId);
        }
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        return $query->delete();
    }

    protected function followupPayload(Request $request): array
    {
        try {
            $data = app(WebFollowUpController::class)->poll($request)->getData(true);
            if (isset($data['counts'])) {
                return $data;
            }

            return is_array($data['data'] ?? null) ? $data['data'] : [];
        } catch (\Throwable $e) {
            return [
                'counts' => ['overdue' => 0, 'today' => 0, 'total' => 0, 'soon' => 0],
                'items' => [],
                'soon' => [],
            ];
        }
    }

    protected function formatItems(array $payload): array
    {
        $rows = [];

        $push = function (array $item, string $label) use (&$rows) {
            $title = trim((string) ($item['company_name'] ?: $item['name'] ?: ('Lead #' . ($item['id'] ?? ''))));
            $status = trim((string) ($item['lead_status'] ?? ''));
            $when = trim((string) ($item['follow_up_label'] ?? ''));
            $who = trim((string) ($item['assigned_to'] ?? ''));
            $meta = $when . ($who !== '' ? (' · ' . $who) : '');
            $id = $item['id'] ?? null;

            $rows[] = [
                'id' => $id,
                'type' => 'follow_up',
                'lead_id' => $id,
                'lead_name' => trim((string) ($item['name'] ?? '')) ?: null,
                'company_name' => trim((string) ($item['company_name'] ?? '')) ?: null,
                'title' => $title,
                'label' => $label,
                'lead_status' => $status !== '' ? $status : null,
                'subtitle' => $label . ($status !== '' ? (' · ' . $status) : ''),
                'meta' => $meta,
                'follow_up_label' => $when !== '' ? $when : null,
                'assigned_to' => $who !== '' ? $who : null,
                'bucket' => $item['bucket'] ?? null,
                'is_overdue' => (bool) ($item['is_overdue'] ?? false),
                'is_today' => (bool) ($item['is_today'] ?? false),
                'is_soon' => (bool) ($item['is_soon'] ?? false),
                'url' => $item['url'] ?? null,
                'is_read' => false,
                'can_delete' => true,
            ];
        };

        foreach ($payload['items'] ?? [] as $item) {
            if (!empty($item['is_overdue'])) {
                $push($item, 'Overdue follow-up');
            } elseif (!empty($item['is_today'])) {
                $push($item, 'Due today');
            }
        }

        foreach ($payload['soon'] ?? [] as $item) {
            $push($item, 'Due soon');
        }

        return $rows;
    }

    /** Set is_read true for leads marked via /read. */
    protected function markReadFlags(array $items): array
    {
        $userId = (int) optional($this->crmUser())->id;
        if ($userId <= 0 || $items === []) {
            return $items;
        }

        $this->ensureDismissTable();
        $readRows = DB::connection('pgsql_crm')
            ->table('crm_notification_dismissals')
            ->where('user_id', $userId)
            ->where('lead_id', '>', 0)
            ->where('kind', 'read')
            ->get(['lead_id', 'stamp'])
            ->keyBy(fn ($r) => (string) $r->lead_id);

        if ($readRows->isEmpty()) {
            return $items;
        }

        foreach ($items as &$row) {
            $id = (string) (int) ($row['id'] ?? 0);
            if ($id === '0' || !$readRows->has($id)) {
                continue;
            }
            $stamp = (string) ($row['follow_up_label'] ?? '');
            $saved = (string) ($readRows[$id]->stamp ?? '');
            // Same follow-up → read; new date → unread again
            if ($saved === '' || $stamp === '' || $stamp === $saved) {
                $row['is_read'] = true;
            }
        }
        unset($row);

        return $items;
    }

    /** Remove deleted notifications from the list. */
    protected function applyDismissFilter(array $items): array
    {
        $userId = (int) optional($this->crmUser())->id;
        if ($userId <= 0) {
            return $items;
        }

        $this->ensureDismissTable();
        $deleted = DB::connection('pgsql_crm')
            ->table('crm_notification_dismissals')
            ->where('user_id', $userId)
            ->where('lead_id', '>', 0)
            ->where('kind', 'deleted')
            ->get(['lead_id', 'stamp'])
            ->keyBy(fn ($r) => (string) $r->lead_id);

        if ($deleted->isEmpty()) {
            return $items;
        }

        return array_values(array_filter($items, function ($row) use ($deleted) {
            $id = (string) (int) ($row['id'] ?? 0);
            if ($id === '0' || !$deleted->has($id)) {
                return true;
            }
            $stamp = (string) ($row['follow_up_label'] ?? '');
            $saved = (string) ($deleted[$id]->stamp ?? '');

            // Hide while same follow-up; show again if date changed
            return $stamp !== '' && $saved !== '' && $stamp !== $saved;
        }));
    }

    protected function countsFromItems(array $items): array
    {
        $overdue = 0;
        $today = 0;
        $soon = 0;
        foreach ($items as $row) {
            if (!empty($row['is_overdue'])) {
                $overdue++;
            } elseif (!empty($row['is_today'])) {
                $today++;
            } elseif (!empty($row['is_soon'])) {
                $soon++;
            }
        }

        return [
            'due' => $overdue + $today,
            'overdue' => $overdue,
            'today' => $today,
            'soon' => $soon,
        ];
    }

    protected function unreadCount(array $items): int
    {
        $n = 0;
        foreach ($items as $row) {
            if (empty($row['is_read'])) {
                $n++;
            }
        }

        return $n;
    }

    protected function requestLeadIds(Request $request): array
    {
        $raw = $request->input(
            'ids',
            $request->input('lead_ids', $request->input('id', $request->input('lead_id')))
        );
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_array($raw)) {
            $raw = preg_split('/[\s,;]+/', (string) $raw) ?: [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw))));
    }

    protected function ensureDismissTable(): void
    {
        $schema = Schema::connection('pgsql_crm');

        if (!$schema->hasTable('crm_notification_dismissals')) {
            try {
                $schema->create('crm_notification_dismissals', function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->index();
                    $table->unsignedBigInteger('lead_id')->default(0)->index();
                    $table->string('kind', 20)->default('deleted')->index();
                    $table->string('stamp', 100)->nullable();
                    $table->timestamp('until_at')->nullable();
                    $table->timestamps();
                    $table->unique(['user_id', 'lead_id']);
                });
            } catch (\Throwable $e) {
                // ignore race
            }

            return;
        }

        if (!$schema->hasColumn('crm_notification_dismissals', 'kind')) {
            try {
                $schema->table('crm_notification_dismissals', function ($table) {
                    $table->string('kind', 20)->default('deleted')->index();
                });
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }
}
