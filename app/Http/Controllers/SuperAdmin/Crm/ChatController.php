<?php

namespace App\Http\Controllers\SuperAdmin\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmUser;
use App\Models\Lead;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureTables();
        $this->touchPresence();
        $chatId = (int) $request->query('chat');
        if ($chatId > 0 && $this->canSee($chatId)) {
            // Re-opening a chat I deleted-for-me brings back full history in the list.
            $this->unhideChat($chatId);
            $this->markRead($chatId);
        }

        $active = $chatId > 0 ? $this->chatDetail($chatId) : null;

        return view('superadmin.crm.chat.index', [
            'chats' => $this->chatList(),
            'users' => $this->chatUserOptions(),
            'active' => $active,
            'realtime' => $this->realtimeConfig($chatId > 0 ? $chatId : null),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|integer|min:0',
        ]);

        $id = $this->openChat((int) $request->input('employee_id'), 0);

        return redirect()->route('crm.chat', ['chat' => $id]);
    }

    /** Sidebar list JSON for live preview / unread updates. */
    public function listWeb(Request $request)
    {
        $this->touchPresence();
        $data = [
            'chats' => $this->chatList(),
        ];

        // When a chat is open, also return any newer messages for the chatbox (Pusher backup).
        $activeId = (int) $request->query('active_chat_id', 0);
        $afterId = max(0, (int) $request->query('after_id', 0));
        if ($activeId > 0 && $this->canSee($activeId)) {
            $data['active_chat_id'] = $activeId;
            $data['messages'] = $this->messagesAfter($activeId, $afterId);
            $data['latest_id'] = $afterId;
            if ($data['messages'] !== []) {
                $data['latest_id'] = (int) ($data['messages'][count($data['messages']) - 1]['id'] ?? $afterId);
            }
            $data['peer'] = $this->peerPresenceForChat($activeId);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chats fetched.',
            'data' => $data,
        ]);
    }

    /** Remove chat from my sidebar only (always scope=me). */
    public function destroyChatWeb(Request $request, int $id)
    {
        try {
            $result = $this->deleteChat($id, 'me');
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Chat not found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat deleted for you.',
            'data' => $result,
        ]);
    }

    public function destroyMessageWeb(Request $request, int $id, int $messageId)
    {
        if (!$this->canSee($id)) {
            return response()->json(['success' => false, 'message' => 'Chat not found.', 'data' => null], 404);
        }

        try {
            $deleted = $this->deleteChatMessage($id, $messageId, 'me');
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        unset($deleted['broadcasted'], $deleted['broadcast_error']);

        return response()->json([
            'success' => true,
            'message' => 'Message deleted for you.',
            'data' => [
                'message' => $deleted,
                'scope' => 'me',
                'broadcasted' => false,
            ],
        ]);
    }

    public function readWeb(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json(['success' => false, 'message' => 'Chat not found.', 'data' => null], 404);
        }
        $this->markRead($id);

        return response()->json([
            'success' => true,
            'message' => 'Chat marked as read.',
            'data' => ['chat_id' => $id, 'unread' => false, 'pinned' => $this->isPinned($id, $this->actor())],
        ]);
    }

    public function unreadWeb(int $id)
    {
        try {
            $this->markUnread($id);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Chat not found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat marked as unread.',
            'data' => ['chat_id' => $id, 'unread' => true, 'pinned' => $this->isPinned($id, $this->actor())],
        ]);
    }

    public function pinWeb(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json(['success' => false, 'message' => 'Chat not found.', 'data' => null], 404);
        }

        try {
            $this->setPinned($id, true);
        } catch (\Throwable $e) {
            \Log::error('CRM chat pin failed', ['chat_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Could not pin chat: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat pinned.',
            'data' => ['chat_id' => $id, 'pinned' => true],
        ]);
    }

    public function unpinWeb(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json(['success' => false, 'message' => 'Chat not found.', 'data' => null], 404);
        }

        try {
            $this->setPinned($id, false);
        } catch (\Throwable $e) {
            \Log::error('CRM chat unpin failed', ['chat_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Could not unpin chat: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat unpinned.',
            'data' => ['chat_id' => $id, 'pinned' => false],
        ]);
    }

    /** Heartbeat — keep current user online. */
    public function presenceWeb(Request $request)
    {
        $this->touchPresence();
        $chatId = (int) $request->query('chat_id', $request->input('chat_id', 0));
        $peer = $chatId > 0 && $this->canSee($chatId) ? $this->peerPresenceForChat($chatId) : null;

        return response()->json([
            'success' => true,
            'message' => 'Presence updated.',
            'data' => [
                'online' => true,
                'last_seen_at' => now()->toIso8601String(),
                'peer' => $peer,
            ],
        ]);
    }

    public function message(Request $request, int $id)
    {
        $wantsJson = $request->expectsJson() || $request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest';

        if (!$this->canSee($id)) {
            if ($wantsJson) {
                return response()->json([
                    'success' => false,
                    'message' => 'Chat not found.',
                    'data' => null,
                ], 404);
            }
            abort(404);
        }

        try {
            $sent = $this->saveChatMessage($request, $id);
        } catch (ValidationException $e) {
            if ($wantsJson) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Validation failed.',
                    'errors' => $e->errors(),
                    'data' => null,
                ], 422);
            }
            throw $e;
        }

        if ($wantsJson) {
            $broadcasted = (bool) ($sent['broadcasted'] ?? false);
            $broadcastError = $sent['broadcast_error'] ?? null;
            $message = $sent;
            unset($message['broadcasted'], $message['broadcast_error']);

            return response()->json([
                'success' => true,
                'message' => 'Message sent.',
                'data' => [
                    'message' => $message,
                    'broadcasted' => $broadcasted,
                    'broadcast' => [
                        'channel' => 'private-crm.chat.' . $id,
                        'event' => 'message.sent',
                        'ok' => $broadcasted,
                        'error' => $broadcastError,
                    ],
                    'chat' => $this->chatDetail($id),
                    'realtime' => $this->chatRealtimeMeta($id),
                ],
            ]);
        }

        return redirect()->route('crm.chat', ['chat' => $id]);
    }

    /** Pusher / Echo private-channel auth (CRM token or Super Admin session). */
    public function broadcastAuth(Request $request)
    {
        if (!auth('crm')->check() && !session()->has('userName') && !session()->has('userId')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Send Authorization: Bearer {crm_token}.',
            ], 403);
        }

        // Echo/Pusher may send form fields, JSON body, or query params.
        $channelName = trim((string) (
            $request->input('channel_name')
            ?? $request->json('channel_name')
            ?? $request->query('channel_name')
            ?? ''
        ));
        $socketId = trim((string) (
            $request->input('socket_id')
            ?? $request->json('socket_id')
            ?? $request->query('socket_id')
            ?? ''
        ));

        if ($channelName === '' || $socketId === '') {
            return response()->json([
                'success' => false,
                'message' => 'channel_name and socket_id are required.',
            ], 422);
        }

        // Accept both "private-crm.chat.5" and "crm.chat.5"
        if (!preg_match('/^(?:private-)?crm\.chat\.(\d+)$/', $channelName, $matches)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid channel. Expected private-crm.chat.{id}',
                'channel_name' => $channelName,
            ], 403);
        }

        $chatId = (int) $matches[1];
        $channelName = 'private-crm.chat.' . $chatId;

        if (!$this->canSee($chatId)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden for this chat.',
                'chat_id' => $chatId,
            ], 403);
        }

        $driver = (string) config('broadcasting.default', 'null');
        if (!in_array($driver, ['pusher', 'reverb'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Websocket driver is not enabled.',
                'driver' => $driver,
            ], 503);
        }

        $conn = config('broadcasting.connections.' . $driver, []);
        $key = (string) ($conn['key'] ?? '');
        $secret = (string) ($conn['secret'] ?? '');
        $appId = (string) ($conn['app_id'] ?? '');
        $options = is_array($conn['options'] ?? null) ? $conn['options'] : [];
        if (empty($options['cluster'])) {
            $options['cluster'] = env('PUSHER_APP_CLUSTER', 'ap2');
        }
        if (!array_key_exists('useTLS', $options)) {
            $options['useTLS'] = true;
        }

        if ($key === '' || $secret === '' || $appId === '') {
            return response()->json([
                'success' => false,
                'message' => 'Websocket credentials missing on server.',
            ], 503);
        }

        try {
            if (class_exists(\Pusher\Pusher::class)) {
                $pusher = new \Pusher\Pusher($key, $secret, $appId, $options);
                $auth = $pusher->authorizeChannel($channelName, $socketId);
                $payload = is_string($auth) ? json_decode($auth, true) : $auth;

                if (!is_array($payload) || empty($payload['auth'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Pusher authorize returned an invalid payload.',
                    ], 500);
                }

                return response()->json($payload);
            }
        } catch (\Throwable $e) {
            \Log::warning('CRM chat broadcast auth failed', [
                'channel' => $channelName,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Broadcast auth failed: ' . $e->getMessage(),
            ], 500);
        }

        $signature = hash_hmac('sha256', $socketId . ':' . $channelName, $secret);

        return response()->json([
            'auth' => $key . ':' . $signature,
        ]);
    }

    /** Client bootstrap for Echo / Pusher / long-poll (frontend must poll or use Echo). */
    public function realtimeConfig(?int $chatId = null): array
    {
        // Laravel 10 used BROADCAST_DRIVER; some deploys use BROADCAST_CONNECTION.
        $driver = (string) (
            config('broadcasting.default')
            ?: env('BROADCAST_CONNECTION', env('BROADCAST_DRIVER', 'null'))
        );
        $connName = $driver === 'reverb' ? 'reverb' : 'pusher';
        $wsReady = in_array($driver, ['pusher', 'reverb', 'ably'], true)
            && filled(config('broadcasting.connections.' . $connName . '.key'));
        $conn = config('broadcasting.connections.' . $connName, []);
        $options = is_array($conn['options'] ?? null) ? $conn['options'] : [];

        $actor = $this->actor();

        $meta = [
            'mode' => $wsReady ? 'websocket' : 'long_poll',
            'driver' => $driver,
            'key' => (string) ($conn['key'] ?? ''),
            'cluster' => (string) ($options['cluster'] ?? env('PUSHER_APP_CLUSTER', 'mt1')),
            'host' => $options['host'] ?? null,
            'port' => isset($options['port']) ? (int) $options['port'] : null,
            'scheme' => $options['scheme'] ?? 'https',
            'force_tls' => (bool) ($options['useTLS'] ?? true),
            // Prefer auth_path + your Next.js API base URL (APP_URL can be wrong for SPA).
            'auth_path' => '/api/crm/chat/broadcasting/auth',
            'auth_endpoint_api' => url('/api/crm/chat/broadcasting/auth'),
            'auth_endpoint_web' => url('/crm/chat/broadcasting/auth'),
            // Echo: private('crm.chat.{id}').listen('.message.sent', ...)
            'event' => 'message.sent',
            'listen_as' => '.message.sent',
            'delete_event' => 'message.deleted',
            'echo_channel' => 'crm.chat',
            'channel_prefix' => 'private-crm.chat.',
            // Use this on clients to decide left/right — Pusher payload always has mine=false.
            'me' => [
                'type' => $actor['type'],
                'id' => (int) $actor['id'],
                'name' => $actor['name'],
            ],
        ];

        if ($chatId) {
            $meta['echo_channel'] = 'crm.chat.' . $chatId;
            $meta['channel'] = 'private-crm.chat.' . $chatId;
        }

        return $meta;
    }

    /** Release PHP session lock so send/list requests are not blocked by long-poll. */
    protected function releaseSessionLock(): void
    {
        try {
            if (session()->isStarted()) {
                session()->save();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** Web long-poll (admin session) — same payload as API updates. */
    public function updatesWeb(Request $request, int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        // Must unlock before sleeping — otherwise message send waits and browser asks to reload.
        $this->releaseSessionLock();

        $afterId = max(0, (int) $request->query('after_id', $request->input('after_id', 0)));
        $timeout = max(1, min(30, (int) $request->query('timeout', $request->input('timeout', 25))));
        $deadline = microtime(true) + $timeout;

        do {
            $messages = $this->messagesAfter($id, $afterId);
            if ($messages !== []) {
                return response()->json([
                    'success' => true,
                    'message' => 'New messages.',
                    'data' => [
                        'chat_id' => $id,
                        'after_id' => $afterId,
                        'messages' => $messages,
                        'latest_id' => (int) ($messages[count($messages) - 1]['id'] ?? $afterId),
                        'realtime' => $this->chatRealtimeMeta($id),
                    ],
                ]);
            }

            usleep(700000);
        } while (microtime(true) < $deadline);

        return response()->json([
            'success' => true,
            'message' => 'No new messages.',
            'data' => [
                'chat_id' => $id,
                'after_id' => $afterId,
                'messages' => [],
                'latest_id' => $afterId,
                'realtime' => $this->chatRealtimeMeta($id),
            ],
        ]);
    }

    public function chatList(): array
    {
        $this->ensureTables();
        $actor = $this->actor();
        $chats = $this->visibleQuery($actor)->orderByDesc('updated_at')->limit(100)->get();
        $leadIds = $chats->pluck('lead_id')->filter()->unique()->values();
        $leads = $leadIds->isEmpty()
            ? collect()
            : Lead::query()->whereIn('id', $leadIds)->get(['id', 'name', 'company_name'])->keyBy('id');
        $previews = $this->latestMessages($chats->pluck('id'), $actor);
        $reads = $this->db()->table('crm_chat_reads')
            ->where('reader_type', $actor['type'])
            ->where('reader_id', $actor['id'])
            ->whereIn('chat_id', $chats->pluck('id'))
            ->get()
            ->keyBy('chat_id');
        $pins = $this->pinnedChatIds($actor, $chats->pluck('id'));
        $presence = $this->presenceMapForChats($chats, $actor);

        return $chats->map(function ($chat) use ($actor, $leads, $previews, $reads, $pins, $presence) {
            $preview = $previews->get($chat->id);
            // Hide from sidebar until there is at least one visible message for me.
            if (!$preview) {
                return null;
            }
            $previewText = trim((string) $preview->message);
            if ($previewText === '' && !empty($preview->attachment_name)) {
                $previewText = (string) $preview->attachment_name;
            }
            if ($previewText === '' && empty($preview->attachment_name) && empty($preview->attachment_path)) {
                return null;
            }
            $mine = $preview->sender_type === $actor['type']
                && (int) $preview->sender_id === (int) $actor['id'];
            $read = $reads->get($chat->id);
            $unread = !$mine && (
                !$read || Carbon::parse($read->read_at)->lt(Carbon::parse($preview->created_at))
            );

            $title = $this->title($chat, $actor, $leads);
            $online = (bool) ($presence[(int) $chat->id]['online'] ?? false);

            return [
                'id' => (int) $chat->id,
                'title' => $title,
                'kind' => $chat->lead_id ? 'Lead' : 'Direct',
                'employee_id' => $this->otherEmployeeId($chat, $actor),
                'initials' => $this->initials($title),
                'color' => $this->avatarColor($title),
                'preview' => $previewText !== '' ? Str::limit($previewText, 80) : (string) ($preview->attachment_name ?: 'Attachment'),
                'time' => $this->whenLabel($preview->created_at),
                'unread' => (bool) $unread,
                'pinned' => $pins->has((int) $chat->id),
                'online' => $online,
                'status' => $online ? 'online' : 'offline',
            ];
        })->filter()->sortByDesc(fn ($row) => $row['pinned'] ? 1 : 0)->values()->all();
    }

    public function searchForGlobal(string $pattern, int $limit): array
    {
        return collect($this->searchChats($pattern, $limit))
            ->map(fn (array $chat) => [
                'id' => $chat['id'],
                'type' => 'chat',
                'title' => $chat['title'],
                'subtitle' => $chat['preview'] ?: 'Chat',
                'url' => route('crm.chat', ['chat' => $chat['id']]),
            ])
            ->all();
    }

    /**
     * Unread incoming chat messages for the notification list / bell.
     *
     * @return array<int, array<string, mixed>>
     */
    public function unreadNotificationItems(int $limit = 30): array
    {
        $this->ensureTables();
        $schema = Schema::connection('pgsql_crm');
        if (!$schema->hasTable('crm_chats') || !$schema->hasTable('crm_chat_messages')) {
            return [];
        }

        $actor = $this->actor();
        $chats = $this->visibleQuery($actor)->orderByDesc('updated_at')->limit(100)->get();
        if ($chats->isEmpty()) {
            return [];
        }

        $leadIds = $chats->pluck('lead_id')->filter()->unique()->values();
        $leads = $leadIds->isEmpty()
            ? collect()
            : Lead::query()->whereIn('id', $leadIds)->get(['id', 'name', 'company_name'])->keyBy('id');
        $previews = $this->latestMessages($chats->pluck('id'), $actor);
        $reads = $this->db()->table('crm_chat_reads')
            ->where('reader_type', $actor['type'])
            ->where('reader_id', $actor['id'])
            ->whereIn('chat_id', $chats->pluck('id'))
            ->get()
            ->keyBy('chat_id');

        $rows = [];
        foreach ($chats as $chat) {
            $preview = $previews->get($chat->id);
            if (!$preview) {
                continue;
            }
            $mine = $preview->sender_type === $actor['type']
                && (int) $preview->sender_id === (int) $actor['id'];
            $read = $reads->get($chat->id);
            $unread = !$mine && (!$read || Carbon::parse($read->read_at)->lt(Carbon::parse($preview->created_at)));
            if (!$unread) {
                continue;
            }

            $text = trim((string) $preview->message);
            if ($text === '') {
                $text = (string) ($preview->attachment_name ?: 'Attachment');
            }
            $lead = $chat->lead_id ? $leads->get($chat->lead_id) : null;
            $sender = (string) ($preview->sender_name ?: 'Someone');
            $createdAt = Carbon::parse($preview->created_at);

            $rows[] = [
                'id' => (int) $chat->id,
                'type' => 'chat_message',
                'module_key' => 'chat',
                'title' => 'New CRM Chat Message',
                'message' => $sender . ': ' . Str::limit($text, 120),
                'link' => route('crm.chat', ['chat' => $chat->id]),
                'ref_type' => 'chat',
                'ref_id' => (int) $chat->id,
                'chat_id' => (int) $chat->id,
                'message_id' => (int) $preview->id,
                'sender_name' => $sender,
                'chat_title' => $this->title($chat, $actor, $leads),
                'lead_id' => $lead ? (int) $lead->id : null,
                'lead_name' => $lead ? ($lead->name ?: null) : null,
                'company_name' => $lead ? ($lead->company_name ?: null) : null,
                'is_read' => false,
                'read_at' => null,
                'created_at' => $createdAt->toIso8601String(),
                'time_ago' => $createdAt->diffForHumans(),
            ];
        }

        usort($rows, static fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * API / UI search: chats + people (all employees/users; Dummy included).
     *
     * @return array{q: string, chats: array<int, array>, users: array<int, array>}
     */
    public function searchChatApi(string $q, int $limit = 20): array
    {
        $term = trim($q);
        $limit = max(1, min(50, $limit));
        $pattern = $term === ''
            ? ''
            : '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';

        return [
            'q' => $term,
            'chats' => $this->searchChats($pattern, $limit),
            'users' => $this->searchChatUsers($term, $limit),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function searchChats(string $pattern, int $limit = 20): array
    {
        $this->ensureTables();
        $schema = Schema::connection('pgsql_crm');
        if (!$schema->hasTable('crm_chats') || !$schema->hasTable('crm_chat_messages')) {
            return [];
        }

        $actor = $this->actor();
        $query = $this->visibleQuery($actor);
        if ($pattern !== '') {
            $query->where(function ($inner) use ($pattern) {
                $inner->where('user_a_name', 'ilike', $pattern)
                    ->orWhere('user_b_name', 'ilike', $pattern)
                    ->orWhereExists(function ($messages) use ($pattern) {
                        $messages->select(DB::raw(1))
                            ->from('crm_chat_messages')
                            ->whereColumn('crm_chat_messages.chat_id', 'crm_chats.id')
                            ->where('crm_chat_messages.message', 'ilike', $pattern);
                    });
            });
        }

        $chats = $query->orderByDesc('updated_at')->limit($limit)->get();
        $leadIds = $chats->pluck('lead_id')->filter()->unique()->values();
        $leads = $leadIds->isEmpty()
            ? collect()
            : Lead::query()->whereIn('id', $leadIds)->get(['id', 'name', 'company_name'])->keyBy('id');
        $previews = $this->latestMessages($chats->pluck('id'), $actor);
        $reads = $this->db()->table('crm_chat_reads')
            ->where('reader_type', $actor['type'])
            ->where('reader_id', $actor['id'])
            ->whereIn('chat_id', $chats->pluck('id'))
            ->get()
            ->keyBy('chat_id');
        $pins = $this->pinnedChatIds($actor, $chats->pluck('id'));
        $presence = $this->presenceMapForChats($chats, $actor);

        return $chats->map(function ($chat) use ($actor, $leads, $previews, $reads, $pins, $presence) {
            $preview = $previews->get($chat->id);
            if (!$preview) {
                return null;
            }
            $previewText = trim((string) $preview->message);
            if ($previewText === '' && !empty($preview->attachment_name)) {
                $previewText = (string) $preview->attachment_name;
            }
            if ($previewText === '' && empty($preview->attachment_name) && empty($preview->attachment_path)) {
                return null;
            }
            $mine = $preview->sender_type === $actor['type']
                && (int) $preview->sender_id === (int) $actor['id'];
            $read = $reads->get($chat->id);
            $unread = !$mine && (
                !$read || Carbon::parse($read->read_at)->lt(Carbon::parse($preview->created_at))
            );
            $title = $this->title($chat, $actor, $leads);
            $online = (bool) ($presence[(int) $chat->id]['online'] ?? false);

            return [
                'id' => (int) $chat->id,
                'title' => $title,
                'kind' => $chat->lead_id ? 'Lead' : 'Direct',
                'employee_id' => $this->otherEmployeeId($chat, $actor),
                'initials' => $this->initials($title),
                'color' => $this->avatarColor($title),
                'preview' => $previewText !== '' ? Str::limit($previewText, 80) : (string) ($preview->attachment_name ?: 'Attachment'),
                'time' => $this->whenLabel($preview->created_at),
                'unread' => (bool) $unread,
                'pinned' => $pins->has((int) $chat->id),
                'online' => $online,
                'status' => $online ? 'online' : 'offline',
            ];
        })->filter()->sortByDesc(fn ($row) => $row['pinned'] ? 1 : 0)->values()->all();
    }

    /** People picker for new chat — all employees/users; includes Dummy. */
    public function searchChatUsers(string $term = '', int $limit = 20): array
    {
        $actor = $this->actor();
        $selfId = $actor['type'] === 'employee' ? (int) $actor['id'] : 0;
        $needle = strtolower(trim($term));
        $limit = max(1, min(200, $limit));

        $users = $this->chatUserOptions()
            ->filter(function (CrmUser $user) use ($selfId, $needle) {
                if ($selfId > 0 && (int) $user->id === $selfId) {
                    return false;
                }
                if ($needle === '') {
                    return true;
                }
                $hay = strtolower(trim(($user->name ?? '') . ' ' . ($user->role ?? '') . ' ' . ($user->email ?? '')));

                return str_contains($hay, $needle);
            })
            ->take($limit)
            ->values()
            ->map(function (CrmUser $user) {
                $online = $this->isUserOnline('employee', (int) $user->id);

                return [
                    'id' => (int) $user->id,
                    'name' => $user->name ?: 'Employee',
                    'role' => $user->role ?: 'user',
                    'role_label' => ucwords(str_replace('_', ' ', (string) ($user->role ?: 'user'))),
                    'email' => $user->email ?: null,
                    'is_dummy' => strtolower((string) ($user->role ?? '')) === 'dummy'
                        || strcasecmp((string) ($user->name ?? ''), 'Dummy') === 0,
                    'initials' => $this->initials($user->name ?: 'E'),
                    'color' => $this->avatarColor($user->name ?: 'E'),
                    'online' => $online,
                    'status' => $online ? 'online' : 'offline',
                ];
            })
            ->all();

        // Ensure Dummy option is present even if no DB row matches the search.
        $wantsDummy = $needle === '' || str_contains('dummy', $needle) || str_contains($needle, 'dum');
        $hasDummy = collect($users)->contains(fn (array $row) => !empty($row['is_dummy']));
        if ($wantsDummy && !$hasDummy) {
            array_unshift($users, [
                'id' => 0,
                'name' => 'Dummy',
                'role' => 'dummy',
                'role_label' => 'Dummy',
                'email' => null,
                'is_dummy' => true,
                'initials' => 'D',
                'color' => $this->avatarColor('Dummy'),
                'online' => false,
                'status' => 'offline',
            ]);
            $users = array_slice($users, 0, $limit);
        }

        return $users;
    }

    /** All CRM employees/users available for chat (any role). */
    public function chatUserOptions()
    {
        return CrmUser::query()
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'email', 'status'])
            ->filter(function (CrmUser $user) {
                $status = strtolower(trim((string) ($user->status ?? 'active')));

                return $status === '' || $status === 'active' || $status === '1';
            })
            ->values();
    }


    public function chatDetail(int $id): ?array
    {
        $this->ensureTables();
        $actor = $this->actor();
        // Use membership (not list visibility) so delete-for-me chats still load old messages.
        $chat = $this->memberQuery($actor)->where('crm_chats.id', $id)->first();
        if (!$chat) {
            return null;
        }

        $leads = $chat->lead_id
            ? Lead::query()->where('id', $chat->lead_id)->get(['id', 'name', 'company_name'])->keyBy('id')
            : collect();
        $hiddenIds = $this->hiddenMessageIdsForActor($id, $actor);
        $messages = $this->db()->table('crm_chat_messages')
            ->where('chat_id', $id)
            ->when($hiddenIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $hiddenIds->all()))
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($row) => $this->formatChatMessage($row, $actor))
            ->all();

        $title = $this->title($chat, $actor, $leads);
        $peer = $this->peerPresenceForChat($id, $chat, $actor);

        return [
            'id' => (int) $chat->id,
            'lead_id' => $chat->lead_id ? (int) $chat->lead_id : null,
            'employee_id' => $this->otherEmployeeId($chat, $actor),
            'title' => $title,
            'initials' => $this->initials($title),
            'color' => $this->avatarColor($title),
            'kind' => $chat->lead_id ? 'Lead' : 'Direct',
            'pinned' => $this->isPinned($id, $actor),
            'peer' => $peer,
            'online' => (bool) ($peer['online'] ?? false),
            'status' => !empty($peer['online']) ? 'online' : 'offline',
            'messages' => $messages,
            'realtime' => $this->chatRealtimeMeta($id),
        ];
    }

    public function openChat(int $employeeId, int $leadId): int
    {
        $this->ensureTables();
        $actor = $this->actor();

        if ($leadId > 0) {
            if (!Lead::query()->where('id', $leadId)->exists()) {
                throw ValidationException::withMessages(['lead_id' => 'Lead not found.']);
            }

            return $this->leadChat($leadId);
        }

        // Dummy chat option (employee_id = 0) — not a real CRM user.
        if ($employeeId <= 0) {
            return $this->directChat($actor, [
                'type' => 'dummy',
                'id' => 0,
                'name' => 'Dummy',
            ]);
        }

        $employee = CrmUser::query()->find($employeeId);
        if (!$employee) {
            throw ValidationException::withMessages(['employee_id' => 'Employee not found.']);
        }
        if ($actor['type'] === 'employee' && (int) $actor['id'] === (int) $employee->id) {
            throw ValidationException::withMessages(['employee_id' => 'Choose another employee.']);
        }

        return $this->directChat($actor, [
            'type' => 'employee',
            'id' => (int) $employee->id,
            'name' => $employee->name ?: 'Employee',
        ]);
    }

    public function canSee(int $id): bool
    {
        $this->ensureTables();

        return $this->memberQuery($this->actor())->where('crm_chats.id', $id)->exists();
    }

    /** Normalize delete scope: me | everyone */
    public function normalizeDeleteScope($scope): string
    {
        $value = strtolower(trim((string) $scope));
        if (in_array($value, ['everyone', 'all', 'for_everyone', 'for-everyone', 'global'], true)) {
            return 'everyone';
        }

        return 'me';
    }

    /** Hide chat from my list and clear old messages from my view only. */
    public function deleteChatForMe(int $id): void
    {
        $this->ensureTables();
        if (!$this->canSee($id)) {
            throw ValidationException::withMessages(['chat_id' => 'Chat not found.']);
        }

        $actor = $this->actor();
        $now = now();
        $existing = $this->db()->table('crm_chat_hides')
            ->where('chat_id', $id)
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->first();

        if ($existing) {
            $this->db()->table('crm_chat_hides')->where('id', $existing->id)->update([
                'hidden_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $this->db()->table('crm_chat_hides')->insert([
                'chat_id' => $id,
                'hider_type' => $actor['type'],
                'hider_id' => (int) $actor['id'],
                'hidden_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // So when I open this chat again, old messages stay gone for me.
        $this->hideAllMessagesForMe($id);
        $this->setPinned($id, false);
    }

    /** Hide every message in a chat from my view (delete-for-me history clear). */
    public function hideAllMessagesForMe(int $chatId): void
    {
        $this->ensureTables();
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_message_hides')) {
            return;
        }

        $actor = $this->actor();
        $now = now();
        $messageIds = $this->db()->table('crm_chat_messages')
            ->where('chat_id', $chatId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($messageIds === []) {
            return;
        }

        $already = $this->db()->table('crm_chat_message_hides')
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->whereIn('message_id', $messageIds)
            ->pluck('message_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $alreadyMap = array_flip($already);

        $rows = [];
        foreach ($messageIds as $messageId) {
            if (isset($alreadyMap[$messageId])) {
                continue;
            }
            $rows[] = [
                'chat_id' => $chatId,
                'message_id' => $messageId,
                'hider_type' => $actor['type'],
                'hider_id' => (int) $actor['id'],
                'hidden_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            foreach (array_chunk($rows, 200) as $chunk) {
                $this->db()->table('crm_chat_message_hides')->insert($chunk);
            }
        }

        if ($already !== []) {
            $this->db()->table('crm_chat_message_hides')
                ->where('hider_type', $actor['type'])
                ->where('hider_id', (int) $actor['id'])
                ->whereIn('message_id', $already)
                ->update(['hidden_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Permanently remove chat + messages for everyone. */
    public function deleteChatForEveryone(int $id): void
    {
        $this->ensureTables();
        if (!$this->canSee($id)) {
            throw ValidationException::withMessages(['chat_id' => 'Chat not found.']);
        }

        $this->db()->table('crm_chat_messages')->where('chat_id', $id)->delete();
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_message_hides')) {
            $this->db()->table('crm_chat_message_hides')->where('chat_id', $id)->delete();
        }
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_hides')) {
            $this->db()->table('crm_chat_hides')->where('chat_id', $id)->delete();
        }
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_pins')) {
            $this->db()->table('crm_chat_pins')->where('chat_id', $id)->delete();
        }
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_reads')) {
            $this->db()->table('crm_chat_reads')->where('chat_id', $id)->delete();
        }
        $this->db()->table('crm_chats')->where('id', $id)->delete();

        $this->pushChatEvent($id, 'chat.deleted', [
            'chat_id' => $id,
            'scope' => 'everyone',
        ]);
    }

    public function deleteChat(int $id, string $scope = 'me'): array
    {
        $scope = $this->normalizeDeleteScope($scope);
        if ($scope === 'everyone') {
            $this->deleteChatForEveryone($id);
        } else {
            $this->deleteChatForMe($id);
        }

        return ['chat_id' => $id, 'scope' => $scope];
    }

    /**
     * @param  array<int, int|string>  $chatIds
     * @return array{chat_ids: array<int, int>, skipped: array<int, array{id:int,reason:string}>, scope: string}
     */
    public function deleteChatsBulk(array $chatIds, string $scope = 'me'): array
    {
        $scope = $this->normalizeDeleteScope($scope);
        $ids = collect($chatIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'chat_ids' => 'chat_ids array is required.',
            ]);
        }

        $ok = [];
        $skipped = [];
        foreach ($ids as $chatId) {
            if (!$this->canSee($chatId)) {
                $skipped[] = ['id' => $chatId, 'reason' => 'not_found'];
                continue;
            }
            $this->deleteChat($chatId, $scope);
            $ok[] = $chatId;
        }

        return ['chat_ids' => $ok, 'skipped' => $skipped, 'scope' => $scope];
    }

    /** @deprecated use deleteChatsBulk */
    public function deleteChatsForMeBulk(array $chatIds): array
    {
        return $this->deleteChatsBulk($chatIds, 'me');
    }

    public function unhideChat(int $id, ?array $actor = null): void
    {
        $this->ensureTables();
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_hides')) {
            return;
        }
        $actor = $actor ?: $this->actor();
        $this->db()->table('crm_chat_hides')
            ->where('chat_id', $id)
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->delete();
    }

    /** Unhide for every participant so a new message brings the thread back. */
    public function unhideChatForMembers(int $id): void
    {
        $this->ensureTables();
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_hides')) {
            return;
        }
        $this->db()->table('crm_chat_hides')->where('chat_id', $id)->delete();
    }

    public function addMessage(int $id, string $message, ?array $file = null, ?int $replyToId = null): array
    {
        $actor = $this->actor();
        $now = now();
        $replyToId = $replyToId && $replyToId > 0 ? $replyToId : null;
        $this->unhideChatForMembers($id);

        if ($replyToId) {
            $parent = $this->db()->table('crm_chat_messages')
                ->where('chat_id', $id)
                ->where('id', $replyToId)
                ->whereNull('deleted_at')
                ->first();
            if (!$parent) {
                throw ValidationException::withMessages([
                    'reply_to_id' => 'Reply target message not found in this chat.',
                ]);
            }
        }

        $insert = [
            'chat_id' => $id,
            'sender_type' => $actor['type'],
            'sender_id' => $actor['id'],
            'sender_name' => $actor['name'],
            'message' => $message,
            'attachment_path' => $file['path'] ?? null,
            'attachment_name' => $file['name'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($this->hasChatMessageColumn('reply_to_id')) {
            $insert['reply_to_id'] = $replyToId;
        }
        if ($this->hasChatMessageColumn('deleted_at')) {
            $insert['deleted_at'] = null;
        }

        $messageId = (int) $this->db()->table('crm_chat_messages')->insertGetId($insert);
        $this->db()->table('crm_chats')->where('id', $id)->update(['updated_at' => $now]);

        $row = (object) array_merge($insert, ['id' => $messageId]);
        $payload = $this->formatChatMessage($row, $actor);

        // Push live update directly via Pusher HTTP API (no queue worker).
        // Wire always has mine=false; clients must compare sender_* to realtime.me.
        $wire = $payload;
        $wire['mine'] = false;
        unset($wire['broadcasted'], $wire['broadcast_error']);

        $push = $this->pushChatEvent($id, 'message.sent', ['chat_id' => $id, 'message' => $wire]);
        $payload['broadcasted'] = (bool) ($push['ok'] ?? false);
        $payload['broadcast_error'] = $push['error'] ?? null;
        // API/HTTP response for the sender keeps mine=true.
        $payload['mine'] = true;

        $this->pushChatMobile($id, $actor, $message, $file['name'] ?? null);

        return $payload;
    }

    /** Mobile push to the other side of the chat (direct: other employee, lead chat: lead owner). */
    protected function pushChatMobile(int $chatId, array $actor, string $message, ?string $attachmentName): void
    {
        try {
            $chat = $this->db()->table('crm_chats')->where('id', $chatId)->first();
            if (!$chat) {
                return;
            }

            $push = app(\App\Services\CrmPushService::class);
            $recipients = [];
            $title = $actor['name'] ?: 'New message';

            if ($chat->lead_id) {
                $lead = Lead::query()->where('id', $chat->lead_id)->first(['id', 'name', 'company_name', 'assigned_to']);
                if ($lead) {
                    $recipients[] = $push->userIdFromAssignee($lead->assigned_to);
                    $title = ($actor['name'] ?: 'Chat') . ' · ' . ($lead->company_name ?: ($lead->name ?: 'Lead'));
                }
            } else {
                $recipients[] = (int) $this->otherEmployeeId($chat, $actor);
            }

            $selfId = $actor['type'] === 'employee' ? (int) $actor['id'] : 0;
            $recipients = array_values(array_filter($recipients, fn ($uid) => (int) $uid > 0 && (int) $uid !== $selfId));

            $text = Str::limit(trim($message) !== '' ? trim($message) : ($attachmentName ?: 'Attachment'), 120);
            $data = [
                'type' => 'chat_message',
                'chat_id' => $chatId,
                'link' => route('crm.chat', ['chat' => $chatId]),
            ];

            if ($recipients !== []) {
                $push->sendToCrmUsers($recipients, $title, $text, $data);
            }

            // Super admin browsers: lead chats go to every admin, direct chats to the other person if admin.
            $selfAdminId = $actor['type'] === 'admin' ? (int) $actor['id'] : 0;
            if ($chat->lead_id) {
                $push->sendToAdmins($title, $text, $data, $selfAdminId);
            } else {
                foreach (['a', 'b'] as $side) {
                    $adminId = (int) $chat->{'user_' . $side . '_id'};
                    if ($chat->{'user_' . $side . '_type'} === 'admin' && $adminId > 0 && $adminId !== $selfAdminId) {
                        $push->sendToCrmUser($adminId, $title, $text, $data, 'admin');
                    }
                }
            }
        } catch (\Throwable $e) {
            // push must never break sending a message
        }
    }

    /**
     * Delete a message.
     * scope=me → hide for current user only (any message in chat).
     * scope=everyone → soft-delete for all (own messages only).
     */
    public function deleteChatMessage(int $chatId, int $messageId, string $scope = 'me'): array
    {
        $this->ensureTables();
        $actor = $this->actor();
        $scope = $this->normalizeDeleteScope($scope);

        $row = $this->db()->table('crm_chat_messages')
            ->where('chat_id', $chatId)
            ->where('id', $messageId)
            ->first();

        if (!$row) {
            throw ValidationException::withMessages([
                'message_id' => 'Message not found.',
            ]);
        }

        $mine = $row->sender_type === $actor['type'] && (int) $row->sender_id === (int) $actor['id'];

        if ($scope === 'everyone') {
            if (!$mine) {
                throw ValidationException::withMessages([
                    'message_id' => 'You can only delete your own messages for everyone.',
                ]);
            }

            if (!empty($row->deleted_at)) {
                $payload = $this->formatChatMessage($row, $actor);
                $payload['scope'] = 'everyone';

                return $payload;
            }

            if (!$this->hasChatMessageColumn('deleted_at')) {
                throw ValidationException::withMessages([
                    'message_id' => 'Delete is not available on this server yet.',
                ]);
            }

            $now = now();
            $this->db()->table('crm_chat_messages')->where('id', $messageId)->update([
                'deleted_at' => $now,
                'updated_at' => $now,
                'message' => '',
                'attachment_path' => null,
                'attachment_name' => null,
            ]);
            $this->db()->table('crm_chats')->where('id', $chatId)->update(['updated_at' => $now]);

            $row->deleted_at = $now;
            $row->message = '';
            $row->attachment_path = null;
            $row->attachment_name = null;
            $payload = $this->formatChatMessage($row, $actor);
            $wire = $payload;
            $wire['mine'] = false;
            $wire['scope'] = 'everyone';

            $push = $this->pushChatEvent($chatId, 'message.deleted', [
                'chat_id' => $chatId,
                'message_id' => $messageId,
                'scope' => 'everyone',
                'message' => $wire,
            ]);
            // Also hide from my view so the bubble doesn't stay on my screen.
            $this->hideMessageForMe($chatId, $messageId);
            $payload['broadcasted'] = (bool) ($push['ok'] ?? false);
            $payload['broadcast_error'] = $push['error'] ?? null;
            $payload['scope'] = 'everyone';
            $payload['hidden'] = true;
            $payload['deleted_for_me'] = true;

            return $payload;
        }

        // Delete for me — hide from my view only.
        $this->hideMessageForMe($chatId, $messageId);
        $payload = $this->formatChatMessage($row, $actor);
        $payload['deleted'] = true;
        $payload['deleted_for_me'] = true;
        $payload['hidden'] = true;
        $payload['message'] = '';
        $payload['attachment_url'] = null;
        $payload['attachment_name'] = null;
        $payload['scope'] = 'me';
        $payload['broadcasted'] = false;
        $payload['broadcast_error'] = null;

        return $payload;
    }

    public function hideMessageForMe(int $chatId, int $messageId): void
    {
        $this->ensureTables();
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_message_hides')) {
            throw ValidationException::withMessages([
                'message_id' => 'Delete for me is not available on this server yet.',
            ]);
        }

        $actor = $this->actor();
        $now = now();
        $existing = $this->db()->table('crm_chat_message_hides')
            ->where('message_id', $messageId)
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->first();

        if ($existing) {
            $this->db()->table('crm_chat_message_hides')->where('id', $existing->id)->update([
                'chat_id' => $chatId,
                'hidden_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        try {
            $this->db()->table('crm_chat_message_hides')->insert([
                'chat_id' => $chatId,
                'message_id' => $messageId,
                'hider_type' => $actor['type'],
                'hider_id' => (int) $actor['id'],
                'hidden_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            // Unique race — treat as already hidden for me.
            $this->db()->table('crm_chat_message_hides')
                ->where('message_id', $messageId)
                ->where('hider_type', $actor['type'])
                ->where('hider_id', (int) $actor['id'])
                ->update([
                    'chat_id' => $chatId,
                    'hidden_at' => $now,
                    'updated_at' => $now,
                ]);
        }
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    protected function hiddenMessageIdsForActor(int $chatId, array $actor)
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_message_hides')) {
            return collect();
        }

        return $this->db()->table('crm_chat_message_hides')
            ->where('chat_id', $chatId)
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->pluck('message_id')
            ->map(fn ($id) => (int) $id);
    }

    /**
     * @param  array<int, int|string>  $messageIds
     * @return array{deleted: array<int, array>, skipped: array<int, array{id:int,reason:string}>, broadcasted: bool, scope: string}
     */
    public function deleteChatMessagesBulk(int $chatId, array $messageIds, string $scope = 'me'): array
    {
        $scope = $this->normalizeDeleteScope($scope);
        $ids = collect($messageIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'message_ids' => 'message_ids array is required.',
            ]);
        }

        $deleted = [];
        $skipped = [];
        $broadcasted = false;
        $broadcastError = null;

        foreach ($ids as $mid) {
            try {
                $payload = $this->deleteChatMessage($chatId, $mid, $scope);
                $deleted[] = $payload;
                if (!empty($payload['broadcasted'])) {
                    $broadcasted = true;
                }
                if (!empty($payload['broadcast_error'])) {
                    $broadcastError = $payload['broadcast_error'];
                }
            } catch (ValidationException $e) {
                $reason = str_contains(strtolower($e->getMessage()), 'own') ? 'not_owner' : 'failed';
                $skipped[] = ['id' => $mid, 'reason' => $reason];
            }
        }

        return [
            'deleted' => $deleted,
            'skipped' => $skipped,
            'broadcasted' => $broadcasted,
            'broadcast_error' => $broadcastError,
            'scope' => $scope,
        ];
    }

    /**
     * Pin/unpin many chats for the current user.
     *
     * @param  array<int, int|string>  $chatIds
     * @return array{pinned: array<int, int>, skipped: array<int, array{id:int,reason:string}>}
     */
    public function setPinnedBulk(array $chatIds, bool $pinned): array
    {
        $this->ensureTables();
        $ids = collect($chatIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'chat_ids' => 'chat_ids array is required.',
            ]);
        }

        $ok = [];
        $skipped = [];
        foreach ($ids as $chatId) {
            if (!$this->canSee($chatId)) {
                $skipped[] = ['id' => $chatId, 'reason' => 'not_found'];
                continue;
            }
            $this->setPinned($chatId, $pinned);
            $ok[] = $chatId;
        }

        return [
            'chat_ids' => $ok,
            'skipped' => $skipped,
            'pinned' => $pinned,
        ];
    }

    /**
     * Publish a chat event to Pusher immediately (no queue).
     *
     * @return array{ok: bool, error: ?string, channel: string, event: string}
     */
    protected function pushChatEvent(int $chatId, string $event, array $body): array
    {
        $channel = 'private-crm.chat.' . $chatId;
        $meta = [
            'ok' => false,
            'error' => null,
            'channel' => $channel,
            'event' => $event,
        ];

        try {
            [$key, $secret, $appId, $cluster] = $this->pusherCredentials();

            if ($key === '' || $secret === '' || $appId === '') {
                $meta['error'] = 'Missing Pusher credentials on server.';
                \Log::warning('CRM chat realtime skipped — missing Pusher credentials', [
                    'chat_id' => $chatId,
                    'has_key' => $key !== '',
                    'has_secret' => $secret !== '',
                    'has_app_id' => $appId !== '',
                ]);

                return $meta;
            }

            $encodedData = json_encode($body);
            if ($encodedData === false) {
                $meta['error'] = 'Message payload is not JSON-encodable.';
                \Log::error('CRM chat Pusher JSON encode failed', [
                    'chat_id' => $chatId,
                    'json_error' => json_last_error_msg(),
                ]);

                return $meta;
            }

            // Exclude the sender's socket so their own bubble isn't forced to the left.
            $socketId = trim((string) (
                request()->header('X-Socket-Id')
                ?? request()->input('socket_id')
                ?? ''
            ));
            $params = $socketId !== '' ? ['socket_id' => $socketId] : [];

            if (class_exists(\Pusher\Pusher::class)) {
                $pusher = new \Pusher\Pusher($key, $secret, $appId, [
                    'cluster' => $cluster,
                    'useTLS' => true,
                    'timeout' => 10,
                ]);
                $result = $pusher->trigger($channel, $event, json_decode($encodedData, true), $params);
            } else {
                // Staging may not have the Composer package — use Pusher HTTP API directly.
                $result = $this->triggerPusherHttp(
                    $key,
                    $secret,
                    $appId,
                    $cluster,
                    $channel,
                    $event,
                    $encodedData,
                    $socketId !== '' ? $socketId : null
                );
            }

            \Log::info('CRM chat Pusher trigger ok', [
                'chat_id' => $chatId,
                'channel' => $channel,
                'event' => $event,
                'cluster' => $cluster,
                'via' => class_exists(\Pusher\Pusher::class) ? 'sdk' : 'http',
                'result' => $result,
            ]);

            $meta['ok'] = true;

            return $meta;
        } catch (\Throwable $e) {
            $meta['error'] = $e->getMessage();
            \Log::error('CRM chat Pusher trigger failed', [
                'chat_id' => $chatId,
                'channel' => $channel,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);

            return $meta;
        }
    }

    /** @deprecated use pushChatEvent */
    protected function pushChatRealtime(int $chatId, array $message): array
    {
        return $this->pushChatEvent($chatId, 'message.sent', [
            'chat_id' => $chatId,
            'message' => $message,
        ]);
    }

    /**
     * Trigger a Pusher event over HTTPS (no SDK required).
     *
     * @return array<string, mixed>
     */
    protected function triggerPusherHttp(
        string $key,
        string $secret,
        string $appId,
        string $cluster,
        string $channel,
        string $event,
        string $dataJson,
        ?string $socketId = null
    ): array {
        $path = '/apps/' . rawurlencode($appId) . '/events';
        $eventBody = [
            'name' => $event,
            'channels' => [$channel],
            'data' => $dataJson,
        ];
        if ($socketId) {
            $eventBody['socket_id'] = $socketId;
        }
        $body = json_encode($eventBody, JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            throw new \RuntimeException('Failed to encode Pusher HTTP body.');
        }

        $params = [
            'auth_key' => $key,
            'auth_timestamp' => (string) time(),
            'auth_version' => '1.0',
            'body_md5' => md5($body),
        ];
        ksort($params);
        $query = http_build_query($params);
        $stringToSign = "POST\n{$path}\n{$query}";
        $params['auth_signature'] = hash_hmac('sha256', $stringToSign, $secret);
        $url = 'https://api-' . $cluster . '.pusher.com' . $path . '?' . http_build_query($params);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($body),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException('Pusher HTTP request failed: ' . $curlError);
        }
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException('Pusher HTTP ' . $status . ': ' . $response);
        }

        $decoded = json_decode($response, true);

        return is_array($decoded) ? $decoded : ['raw' => $response];
    }

    /**
     * Resolve Pusher credentials even when config:cache emptied env() helpers.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    protected function pusherCredentials(): array
    {
        $conn = config('broadcasting.connections.pusher', []);
        $options = is_array($conn['options'] ?? null) ? $conn['options'] : [];

        $key = (string) ($conn['key'] ?? '');
        $secret = (string) ($conn['secret'] ?? '');
        $appId = (string) ($conn['app_id'] ?? '');
        $cluster = (string) ($options['cluster'] ?? '');

        // getenv() still works under config:cache; env() often does not.
        if ($key === '') {
            $key = (string) (getenv('PUSHER_APP_KEY') ?: '');
        }
        if ($secret === '') {
            $secret = (string) (getenv('PUSHER_APP_SECRET') ?: '');
        }
        if ($appId === '') {
            $appId = (string) (getenv('PUSHER_APP_ID') ?: '');
        }
        if ($cluster === '') {
            $cluster = (string) (getenv('PUSHER_APP_CLUSTER') ?: 'ap2');
        }

        return [$key, $secret, $appId, $cluster !== '' ? $cluster : 'ap2'];
    }

    public function saveChatMessage(Request $request, int $id): array
    {
        $this->ensureTables();
        $request->validate([
            'message' => 'nullable|string|max:5000|required_without:attachment',
            'attachment' => 'nullable|file|max:5120',
            'reply_to_id' => 'nullable|integer|min:1',
            'reply_to' => 'nullable|integer|min:1',
        ]);

        $file = null;
        $upload = $request->file('attachment');
        if ($upload && $upload->isValid()) {
            $safe = 'chat_' . time() . '_' . uniqid() . '.' . strtolower($upload->getClientOriginalExtension() ?: 'bin');
            $path = $upload->storeAs('crm/chat', $safe, 'public');
            $destDir = public_path('storage/crm/chat');
            if (!is_dir($destDir)) {
                @mkdir($destDir, 0777, true);
            }
            if ($upload->getRealPath() && !is_file($destDir . '/' . $safe)) {
                @copy($upload->getRealPath(), $destDir . '/' . $safe);
            }
            $file = [
                'path' => $path,
                'name' => $upload->getClientOriginalName(),
            ];
        }

        $replyToId = (int) $request->input('reply_to_id', $request->input('reply_to', 0));

        return $this->addMessage(
            $id,
            trim((string) $request->input('message', '')),
            $file,
            $replyToId > 0 ? $replyToId : null
        );
    }

    protected function formatChatMessage(object $row, ?array $actor = null): array
    {
        $actor = $actor ?: $this->actor();
        $at = Carbon::parse($row->created_at);
        $deleted = !empty($row->deleted_at);
        $replyToId = isset($row->reply_to_id) ? (int) $row->reply_to_id : null;
        if ($replyToId <= 0) {
            $replyToId = null;
        }

        $payload = [
            'id' => (int) $row->id,
            'sender_type' => $row->sender_type,
            'sender_id' => (int) $row->sender_id,
            'name' => $row->sender_name,
            'message' => $deleted ? '' : $row->message,
            'attachment_url' => (!$deleted && !empty($row->attachment_path)) ? asset('storage/' . $row->attachment_path) : null,
            'attachment_name' => $deleted ? null : ($row->attachment_name ?? null),
            'attachment_image' => !$deleted && !empty($row->attachment_path) && preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) $row->attachment_path),
            'time' => $at->format('d M, h:i A'),
            'day' => $at->isToday() ? 'Today' : ($at->isYesterday() ? 'Yesterday' : $at->format('d M Y')),
            'clock' => $at->format('h:i A'),
            'mine' => $row->sender_type === $actor['type'] && (int) $row->sender_id === (int) $actor['id'],
            'created_at' => $at->toIso8601String(),
            'deleted' => $deleted,
            'reply_to_id' => $replyToId,
            'reply_to' => null,
        ];

        if ($replyToId) {
            $parent = $this->db()->table('crm_chat_messages')->where('id', $replyToId)->first();
            if ($parent) {
                $parentDeleted = !empty($parent->deleted_at);
                $payload['reply_to'] = [
                    'id' => (int) $parent->id,
                    'name' => $parent->sender_name,
                    'message' => $parentDeleted ? 'This message was deleted' : Str::limit(trim((string) $parent->message), 120),
                    'deleted' => $parentDeleted,
                    'attachment_name' => $parentDeleted ? null : ($parent->attachment_name ?? null),
                ];
            }
        }

        return $payload;
    }

    /** Messages after a given id (for realtime poll / stream). */
    public function messagesAfter(int $chatId, int $afterId = 0, int $limit = 50): array
    {
        $this->ensureTables();
        $actor = $this->actor();
        $hiddenIds = $this->hiddenMessageIdsForActor($chatId, $actor);

        return $this->db()->table('crm_chat_messages')
            ->where('chat_id', $chatId)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->when($hiddenIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $hiddenIds->all()))
            ->orderBy('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn ($row) => $this->formatChatMessage($row, $actor))
            ->values()
            ->all();
    }

    protected function hasChatMessageColumn(string $column): bool
    {
        static $cols = null;
        if ($cols === null) {
            $cols = [];
        }
        if (!array_key_exists($column, $cols)) {
            $cols[$column] = Schema::connection('pgsql_crm')->hasColumn('crm_chat_messages', $column);
        }

        return (bool) $cols[$column];
    }

    public function chatRealtimeMeta(int $chatId): array
    {
        return $this->realtimeConfig($chatId);
    }

    public function markRead(int $id): void
    {
        $this->ensureTables();
        $actor = $this->actor();
        $now = now();
        $existing = $this->db()->table('crm_chat_reads')
            ->where('chat_id', $id)
            ->where('reader_type', $actor['type'])
            ->where('reader_id', $actor['id']);

        if ($existing->exists()) {
            $existing->update(['read_at' => $now, 'updated_at' => $now]);

            return;
        }

        $this->db()->table('crm_chat_reads')->insert([
            'chat_id' => $id,
            'reader_type' => $actor['type'],
            'reader_id' => $actor['id'],
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Mark chat unread for current user. */
    public function markUnread(int $id): void
    {
        $this->ensureTables();
        if (!$this->canSee($id)) {
            throw ValidationException::withMessages(['chat_id' => 'Chat not found.']);
        }

        $actor = $this->actor();
        $latest = $this->db()->table('crm_chat_messages')
            ->where('chat_id', $id)
            ->when($this->hasChatMessageColumn('deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderByDesc('id')
            ->first();

        // Set read_at before latest message so list shows unread.
        $readAt = $latest
            ? Carbon::parse($latest->created_at)->subSecond()
            : now()->subYear();

        $existing = $this->db()->table('crm_chat_reads')
            ->where('chat_id', $id)
            ->where('reader_type', $actor['type'])
            ->where('reader_id', (int) $actor['id']);

        if ($existing->exists()) {
            $existing->update(['read_at' => $readAt, 'updated_at' => now()]);

            return;
        }

        $now = now();
        $this->db()->table('crm_chat_reads')->insert([
            'chat_id' => $id,
            'reader_type' => $actor['type'],
            'reader_id' => (int) $actor['id'],
            'read_at' => $readAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function setPinned(int $id, bool $pinned): bool
    {
        $this->ensureTables();
        $actor = $this->actor();
        $now = now();

        $existing = $this->db()->table('crm_chat_pins')
            ->where('chat_id', $id)
            ->where('pinner_type', $actor['type'])
            ->where('pinner_id', (int) $actor['id'])
            ->first();

        if (!$pinned) {
            if ($existing) {
                $this->db()->table('crm_chat_pins')->where('id', $existing->id)->delete();
            }

            return false;
        }

        if ($existing) {
            $this->db()->table('crm_chat_pins')->where('id', $existing->id)->update([
                'pinned_at' => $now,
                'updated_at' => $now,
            ]);

            return true;
        }

        $this->db()->table('crm_chat_pins')->insert([
            'chat_id' => $id,
            'pinner_type' => $actor['type'],
            'pinner_id' => (int) $actor['id'],
            'pinned_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return true;
    }

    public function isPinned(int $chatId, array $actor): bool
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_pins')) {
            return false;
        }

        return $this->db()->table('crm_chat_pins')
            ->where('chat_id', $chatId)
            ->where('pinner_type', $actor['type'])
            ->where('pinner_id', $actor['id'])
            ->exists();
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    protected function pinnedChatIds(array $actor, $chatIds)
    {
        if ($chatIds->isEmpty() || !Schema::connection('pgsql_crm')->hasTable('crm_chat_pins')) {
            return collect();
        }

        return $this->db()->table('crm_chat_pins')
            ->where('pinner_type', $actor['type'])
            ->where('pinner_id', $actor['id'])
            ->whereIn('chat_id', $chatIds)
            ->pluck('chat_id')
            ->map(fn ($id) => (int) $id)
            ->flip();
    }

    public function touchPresence(): void
    {
        $this->ensureTables();
        $actor = $this->actor();
        if (($actor['type'] ?? '') === 'dummy') {
            return;
        }

        $now = now();
        $query = $this->db()->table('crm_chat_presence')
            ->where('user_type', $actor['type'])
            ->where('user_id', $actor['id']);

        if ($query->exists()) {
            $query->update(['last_seen_at' => $now, 'updated_at' => $now]);

            return;
        }

        $this->db()->table('crm_chat_presence')->insert([
            'user_type' => $actor['type'],
            'user_id' => $actor['id'],
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function isUserOnline(string $type, int $id): bool
    {
        if ($type === '' || $type === 'dummy' || !Schema::connection('pgsql_crm')->hasTable('crm_chat_presence')) {
            return false;
        }

        $row = $this->db()->table('crm_chat_presence')
            ->where('user_type', $type)
            ->where('user_id', $id)
            ->first();
        if (!$row || empty($row->last_seen_at)) {
            return false;
        }

        return Carbon::parse($row->last_seen_at)->gte(now()->subSeconds(90));
    }

    /** @return array{type:?string,id:?int,name:?string,online:bool,status:string,last_seen_at:?string} */
    public function peerPresenceForChat(int $chatId, $chat = null, ?array $actor = null): array
    {
        $actor = $actor ?: $this->actor();
        if (!$chat) {
            $chat = $this->visibleQuery($actor)->where('crm_chats.id', $chatId)->first();
        }
        $empty = [
            'type' => null,
            'id' => null,
            'name' => null,
            'online' => false,
            'status' => 'offline',
            'last_seen_at' => null,
        ];
        if (!$chat) {
            return $empty;
        }

        $peer = $this->otherPeer($chat, $actor);
        if (!$peer) {
            return $empty;
        }

        $lastSeen = null;
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_presence')) {
            $lastSeen = $this->db()->table('crm_chat_presence')
                ->where('user_type', $peer['type'])
                ->where('user_id', $peer['id'])
                ->value('last_seen_at');
        }
        $online = $lastSeen && Carbon::parse($lastSeen)->gte(now()->subSeconds(90));

        return [
            'type' => $peer['type'],
            'id' => (int) $peer['id'],
            'name' => $peer['name'],
            'online' => (bool) $online,
            'status' => $online ? 'online' : 'offline',
            'last_seen_at' => $lastSeen ? Carbon::parse($lastSeen)->toIso8601String() : null,
        ];
    }

    /** @return array<int, array{online:bool,status:string}> */
    protected function presenceMapForChats($chats, array $actor): array
    {
        $map = [];
        $peers = [];
        foreach ($chats as $chat) {
            $peer = $this->otherPeer($chat, $actor);
            if (!$peer) {
                $map[(int) $chat->id] = ['online' => false, 'status' => 'offline'];
                continue;
            }
            $key = $peer['type'] . ':' . $peer['id'];
            $peers[$key] = $peer;
            $map[(int) $chat->id] = $key;
        }

        if ($peers === [] || !Schema::connection('pgsql_crm')->hasTable('crm_chat_presence')) {
            foreach ($map as $chatId => $val) {
                if (is_string($val)) {
                    $map[$chatId] = ['online' => false, 'status' => 'offline'];
                }
            }

            return $map;
        }

        $rows = $this->db()->table('crm_chat_presence')->where(function ($q) use ($peers) {
            foreach ($peers as $peer) {
                $q->orWhere(function ($inner) use ($peer) {
                    $inner->where('user_type', $peer['type'])->where('user_id', $peer['id']);
                });
            }
        })->get()->keyBy(fn ($row) => $row->user_type . ':' . $row->user_id);

        $cutoff = now()->subSeconds(90);
        foreach ($map as $chatId => $key) {
            if (!is_string($key)) {
                continue;
            }
            $row = $rows->get($key);
            $online = $row && $row->last_seen_at && Carbon::parse($row->last_seen_at)->gte($cutoff);
            $map[$chatId] = ['online' => (bool) $online, 'status' => $online ? 'online' : 'offline'];
        }

        return $map;
    }

    /** @return array{type:string,id:int,name:?string}|null */
    protected function otherPeer(object $chat, array $actor): ?array
    {
        if ($chat->lead_id) {
            return null;
        }

        foreach (['a', 'b'] as $side) {
            $type = (string) ($chat->{'user_' . $side . '_type'} ?? '');
            $id = (int) ($chat->{'user_' . $side . '_id'} ?? 0);
            if ($type === '' || $type === 'dummy') {
                continue;
            }
            if ($type === $actor['type'] && $id === (int) $actor['id']) {
                continue;
            }

            return [
                'type' => $type,
                'id' => $id,
                'name' => $chat->{'user_' . $side . '_name'} ?? null,
            ];
        }

        return null;
    }

    protected function otherEmployeeId(object $chat, array $actor): ?int
    {
        if ($chat->lead_id) {
            return null;
        }

        foreach (['a', 'b'] as $side) {
            if ($chat->{'user_' . $side . '_type'} !== 'employee') {
                continue;
            }
            $id = (int) $chat->{'user_' . $side . '_id'};
            if ($actor['type'] === 'employee' && (int) $actor['id'] === $id) {
                continue;
            }

            return $id;
        }

        return null;
    }

    protected function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= strtoupper(substr($part, 0, 1));
        }

        return $letters !== '' ? $letters : 'C';
    }

    protected function avatarColor(string $name): string
    {
        $colors = ['#e0b03a', '#e15b64', '#7b61c9', '#3d9aa8', '#5c7cfa', '#d36b9a', '#de8a3c', '#6f9b45'];

        return $colors[abs(crc32($name)) % count($colors)];
    }

    protected function whenLabel($value): string
    {
        $at = Carbon::parse($value);
        if ($at->isToday()) {
            return $at->format('h:i A');
        }
        if ($at->isYesterday()) {
            return 'Yesterday';
        }
        if ($at->greaterThan(now()->subDays(6))) {
            return $at->format('l');
        }

        return $at->format('d M');
    }

    protected function actor(): array
    {
        $employee = auth('crm')->user();
        if ($employee) {
            return [
                'type' => 'employee',
                'id' => (int) $employee->id,
                'name' => $employee->name ?: 'Employee',
            ];
        }

        return [
            'type' => 'admin',
            'id' => (int) session('userId'),
            'name' => (string) session('userName', 'Admin'),
        ];
    }

    protected function leadChat(int $leadId): int
    {
        $existing = $this->db()->table('crm_chats')->where('lead_id', $leadId)->value('id');
        if ($existing) {
            $this->unhideChat((int) $existing);

            return (int) $existing;
        }

        try {
            return (int) $this->db()->table('crm_chats')->insertGetId([
                'lead_id' => $leadId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $again = $this->db()->table('crm_chats')->where('lead_id', $leadId)->value('id');
            if ($again) {
                return (int) $again;
            }
            throw $e;
        }
    }

    protected function directChat(array $actor, array $other): int
    {
        [$a, $b] = strcmp($actor['type'] . ':' . $actor['id'], $other['type'] . ':' . $other['id']) <= 0
            ? [$actor, $other]
            : [$other, $actor];

        $existing = $this->db()->table('crm_chats')
            ->whereNull('lead_id')
            ->where('user_a_type', $a['type'])->where('user_a_id', $a['id'])
            ->where('user_b_type', $b['type'])->where('user_b_id', $b['id'])
            ->value('id');
        if ($existing) {
            $this->unhideChat((int) $existing);

            return (int) $existing;
        }

        try {
            return (int) $this->db()->table('crm_chats')->insertGetId([
                'user_a_type' => $a['type'],
                'user_a_id' => $a['id'],
                'user_a_name' => $a['name'],
                'user_b_type' => $b['type'],
                'user_b_id' => $b['id'],
                'user_b_name' => $b['name'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $again = $this->db()->table('crm_chats')
                ->whereNull('lead_id')
                ->where('user_a_type', $a['type'])->where('user_a_id', $a['id'])
                ->where('user_b_type', $b['type'])->where('user_b_id', $b['id'])
                ->value('id');
            if ($again) {
                return (int) $again;
            }
            throw $e;
        }
    }

    /** Membership only (includes chats I hid). */
    protected function memberQuery(array $actor)
    {
        return $this->db()->table('crm_chats')->where(function ($query) use ($actor) {
            $query->whereNotNull('lead_id')
                ->orWhere(function ($query) use ($actor) {
                    $query->where('user_a_type', $actor['type'])->where('user_a_id', $actor['id']);
                })
                ->orWhere(function ($query) use ($actor) {
                    $query->where('user_b_type', $actor['type'])->where('user_b_id', $actor['id']);
                });
        });
    }

    /** Chats visible in my sidebar/list (excludes chats I deleted/hid). */
    protected function visibleQuery(array $actor)
    {
        $query = $this->memberQuery($actor);
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_hides')) {
            return $query;
        }

        $hiddenIds = $this->db()->table('crm_chat_hides')
            ->where('hider_type', $actor['type'])
            ->where('hider_id', (int) $actor['id'])
            ->pluck('chat_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($hiddenIds !== []) {
            $query->whereNotIn('crm_chats.id', $hiddenIds);
        }

        return $query;
    }

    protected function title(object $chat, array $actor, $leads): string
    {
        if ($chat->lead_id) {
            $lead = $leads->get($chat->lead_id);

            return $lead ? ($lead->company_name ?: ($lead->name ?: 'Lead')) : ('Lead #' . $chat->lead_id);
        }

        $mineIsA = $chat->user_a_type === $actor['type'] && (int) $chat->user_a_id === (int) $actor['id'];

        return $mineIsA ? ($chat->user_b_name ?: 'Chat') : ($chat->user_a_name ?: 'Chat');
    }

    protected function latestMessages($chatIds, ?array $actor = null)
    {
        if ($chatIds->isEmpty()) {
            return collect();
        }

        $actor = $actor ?: $this->actor();
        $query = $this->db()->table('crm_chat_messages')
            ->select('chat_id', DB::raw('max(id) as id'))
            ->whereIn('chat_id', $chatIds);
        if ($this->hasChatMessageColumn('deleted_at')) {
            $query->whereNull('deleted_at');
        }
        // Skip messages I deleted-for-me so sidebar doesn't show old last msg.
        if (Schema::connection('pgsql_crm')->hasTable('crm_chat_message_hides')) {
            $query->whereNotExists(function ($hides) use ($actor) {
                $hides->select(DB::raw(1))
                    ->from('crm_chat_message_hides')
                    ->whereColumn('crm_chat_message_hides.message_id', 'crm_chat_messages.id')
                    ->where('crm_chat_message_hides.hider_type', $actor['type'])
                    ->where('crm_chat_message_hides.hider_id', (int) $actor['id']);
            });
        }
        $ids = $query->groupBy('chat_id')->pluck('id');

        return $ids->isEmpty()
            ? collect()
            : $this->db()->table('crm_chat_messages')->whereIn('id', $ids)->get()->keyBy('chat_id');
    }

    protected function ensureTables(): void
    {
        if (!Schema::connection('pgsql_crm')->hasTable('crm_chats')) {
            Schema::connection('pgsql_crm')->create('crm_chats', function ($table) {
                $table->id();
                $table->unsignedBigInteger('lead_id')->nullable()->unique();
                $table->string('user_a_type', 20)->nullable();
                $table->unsignedBigInteger('user_a_id')->nullable();
                $table->string('user_a_name')->nullable();
                $table->string('user_b_type', 20)->nullable();
                $table->unsignedBigInteger('user_b_id')->nullable();
                $table->string('user_b_name')->nullable();
                $table->timestamps();
                $table->unique(['user_a_type', 'user_a_id', 'user_b_type', 'user_b_id'], 'crm_chats_direct_unique');
            });
        }

        if (!Schema::connection('pgsql_crm')->hasTable('crm_chat_messages')) {
            Schema::connection('pgsql_crm')->create('crm_chat_messages', function ($table) {
                $table->id();
                $table->unsignedBigInteger('chat_id')->index();
                $table->string('sender_type', 20);
                $table->unsignedBigInteger('sender_id')->default(0);
                $table->string('sender_name');
                $table->text('message');
                $table->string('attachment_path')->nullable();
                $table->string('attachment_name')->nullable();
                $table->unsignedBigInteger('reply_to_id')->nullable()->index();
                $table->timestamp('deleted_at')->nullable()->index();
                $table->timestamps();
            });
        }

        $schema = Schema::connection('pgsql_crm');
        if ($schema->hasTable('crm_chat_messages') && !$schema->hasColumn('crm_chat_messages', 'attachment_path')) {
            $schema->table('crm_chat_messages', function ($table) {
                $table->string('attachment_path')->nullable();
                $table->string('attachment_name')->nullable();
            });
        }
        if ($schema->hasTable('crm_chat_messages') && !$schema->hasColumn('crm_chat_messages', 'reply_to_id')) {
            $schema->table('crm_chat_messages', function ($table) {
                $table->unsignedBigInteger('reply_to_id')->nullable()->index();
            });
        }
        if ($schema->hasTable('crm_chat_messages') && !$schema->hasColumn('crm_chat_messages', 'deleted_at')) {
            $schema->table('crm_chat_messages', function ($table) {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }

        if (!$schema->hasTable('crm_chat_reads')) {
            $schema->create('crm_chat_reads', function ($table) {
                $table->id();
                $table->unsignedBigInteger('chat_id')->index();
                $table->string('reader_type', 20);
                $table->unsignedBigInteger('reader_id')->default(0);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->unique(['chat_id', 'reader_type', 'reader_id'], 'crm_chat_reads_unique');
            });
        }

        if (!$schema->hasTable('crm_chat_pins')) {
            $schema->create('crm_chat_pins', function ($table) {
                $table->id();
                $table->unsignedBigInteger('chat_id')->index();
                $table->string('pinner_type', 20);
                $table->unsignedBigInteger('pinner_id')->default(0);
                $table->timestamp('pinned_at')->nullable();
                $table->timestamps();
                $table->unique(['chat_id', 'pinner_type', 'pinner_id'], 'crm_chat_pins_unique');
            });
        }

        if (!$schema->hasTable('crm_chat_presence')) {
            $schema->create('crm_chat_presence', function ($table) {
                $table->id();
                $table->string('user_type', 20);
                $table->unsignedBigInteger('user_id')->default(0);
                $table->timestamp('last_seen_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['user_type', 'user_id'], 'crm_chat_presence_unique');
            });
        }

        if (!$schema->hasTable('crm_chat_hides')) {
            $schema->create('crm_chat_hides', function ($table) {
                $table->id();
                $table->unsignedBigInteger('chat_id')->index();
                $table->string('hider_type', 20);
                $table->unsignedBigInteger('hider_id')->default(0);
                $table->timestamp('hidden_at')->nullable();
                $table->timestamps();
                $table->unique(['chat_id', 'hider_type', 'hider_id'], 'crm_chat_hides_unique');
            });
        }

        if (!$schema->hasTable('crm_chat_message_hides')) {
            $schema->create('crm_chat_message_hides', function ($table) {
                $table->id();
                $table->unsignedBigInteger('chat_id')->index();
                $table->unsignedBigInteger('message_id')->index();
                $table->string('hider_type', 20);
                $table->unsignedBigInteger('hider_id')->default(0);
                $table->timestamp('hidden_at')->nullable();
                $table->timestamps();
                $table->unique(['message_id', 'hider_type', 'hider_id'], 'crm_chat_message_hides_unique');
            });
        }
    }

    protected function db()
    {
        return DB::connection('pgsql_crm');
    }
}
