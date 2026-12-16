<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmNotification;
use App\Support\CrmPermissions;
use App\Traits\ScopesCrmOwnData;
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
        $item = $this->combinedItemList($followupItems, $notificationFeed['items']);
        $unread = $this->unreadCount($followupItems) + $notificationFeed['unread_count'];

        return response()->json([
            'success' => true,
            'message' => 'Notifications fetched.',
            'data' => [
                'title' => 'Notifications',
                'subtitle' => $notificationFeed['unread_count'] > 0
                    ? $notificationFeed['unread_count'] . ' unread notification' . ($notificationFeed['unread_count'] === 1 ? '' : 's')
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
        $item = array_slice(
            $this->combinedItemList($followupItems, $notificationFeed['items']),
            0,
            20
        );
        $unread = $this->unreadCount($followupItems) + $notificationFeed['unread_count'];
        $firstUnread = collect($followupItems)->first(fn ($row) => empty($row['is_read']));
        $firstCrmUnread = collect($notificationFeed['items'])->first(fn ($row) => empty($row['is_read']));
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
            'is_read' => false,
        ] : ($firstCrmUnread ? [
            'title' => $firstCrmUnread['title'],
            'message' => $firstCrmUnread['message'],
            'link' => $firstCrmUnread['link'],
            'type' => $firstCrmUnread['type'],
            'id' => $firstCrmUnread['id'],
            'is_read' => false,
        ] : null);

        return response()->json([
            'success' => true,
            'message' => 'Notification popup fetched.',
            'data' => [
                'title' => 'Notifications',
                'subtitle' => $notificationFeed['unread_count'] > 0
                    ? $notificationFeed['unread_count'] . ' unread notification' . ($notificationFeed['unread_count'] === 1 ? '' : 's')
                        . ($counts['due'] > 0 ? ' · ' . $counts['due'] . ' due follow-ups' : '')
                    : ($counts['due'] > 0
                        ? ($counts['due'] . ' due · ' . $counts['overdue'] . ' overdue')
                        : 'No new notifications'),
                'badge_count' => $unread,
                'counts' => $counts,
                'notifications' => $notificationFeed['items'],
                'notifications_by_module' => $notificationFeed['by_module'],
                'notification_count' => $notificationFeed['unread_count'],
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
    protected function combinedItemList(array $followupItems, array $crmNotifications): array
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
                'title' => $row['title'] ?? null,
                'message' => $row['message'] ?? null,
                'label' => $row['title'] ?? null,
                'subtitle' => $row['message'] ?? null,
                'meta' => $row['time_ago'] ?? null,
                'link' => $row['link'] ?? null,
                'url' => $row['link'] ?? null,
                'ref_type' => $row['ref_type'] ?? null,
                'ref_id' => $row['ref_id'] ?? null,
                'is_read' => (bool) ($row['is_read'] ?? false),
                'read_at' => $row['read_at'] ?? null,
                'created_at' => $row['created_at'] ?? null,
                'time_ago' => $row['time_ago'] ?? null,
                'can_delete' => true,
                'source' => 'crm',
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

        // Unread first, then CRM, then follow-ups
        $merged = array_merge($crmRows, $fuRows);
        usort($merged, static function ($a, $b) {
            $aRead = !empty($a['is_read']) ? 1 : 0;
            $bRead = !empty($b['is_read']) ? 1 : 0;
            if ($aRead !== $bRead) {
                return $aRead <=> $bRead;
            }

            return 0;
        });

        return array_values($merged);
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
        $notificationIds = $this->requestCrmNotificationIds($request);
        $crmUpdated = 0;
        if ($notificationType === 'crm' || $notificationType === 'all' || $notificationIds !== []) {
            $crmUpdated = $this->markCrmNotificationsRead(
                $userId,
                $notificationIds,
                CrmPermissions::isAdminRole($this->crmUser()?->role)
            );
        }

        $followupUpdated = 0;
        if ($notificationType !== 'crm') {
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

            $itemsQuery = (clone $query)
                ->orderBy('is_read')
                ->latest();
            if (!$isAdmin) {
                $itemsQuery->limit(50);
            }
            $items = $itemsQuery
                ->get()
                ->map(fn (CrmNotification $notification) => $notification->toApiArray())
                ->all();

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
