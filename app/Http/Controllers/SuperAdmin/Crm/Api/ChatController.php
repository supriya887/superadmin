<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\SuperAdmin\Crm\ChatController as WebChatController;
use Illuminate\Http\Request;

class ChatController extends WebChatController
{
    public function index(Request $request)
    {
        $this->touchPresence();
        $q = trim((string) $request->query('q', $request->query('search', '')));
        if ($q !== '') {
            return $this->search($request);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chats fetched successfully.',
            'data' => [
                'chats' => $this->chatList(),
                'realtime' => $this->realtimeConfig(),
            ],
        ]);
    }

    /**
     * Search chats + people (admins excluded, Dummy included).
     * GET /api/crm/chat/search?q=john&limit=20
     */
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', $request->input('search', $request->query('search', ''))));
        $limit = (int) $request->query('limit', $request->input('limit', 20));

        return response()->json([
            'success' => true,
            'message' => 'Chat search results.',
            'data' => array_merge($this->searchChatApi($q, $limit), [
                'realtime' => $this->realtimeConfig(),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'employee_id' => 'nullable|integer|min:0|required_without:lead_id',
            'lead_id' => 'nullable|integer|required_without:employee_id',
            'dummy' => 'nullable|boolean',
        ]);

        $employeeId = (int) $request->input('employee_id', 0);
        if ($request->boolean('dummy')) {
            $employeeId = 0;
        }

        $id = $this->openChat($employeeId, (int) $request->input('lead_id', 0));

        return response()->json([
            'success' => true,
            'message' => 'Chat ready.',
            'data' => $this->chatDetail($id),
        ]);
    }

    public function show(int $id)
    {
        $this->touchPresence();
        if ($this->canSee($id)) {
            // Re-open after delete-for-me → restore chat in list with old history.
            $this->unhideChat($id);
            $this->markRead($id);
        }
        $chat = $this->chatDetail($id);
        if (!$chat) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat fetched successfully.',
            'data' => $chat,
        ]);
    }

    public function message(Request $request, int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        try {
            $sent = $this->saveChatMessage($request, $id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Validation failed.',
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        return $this->messageResponse($id, $sent, 'Message sent.');
    }

    /** Reply = send with reply_to_id (alias of message). */
    public function reply(Request $request, int $id)
    {
        if (!$request->filled('reply_to_id') && !$request->filled('reply_to')) {
            return response()->json([
                'success' => false,
                'message' => 'reply_to_id is required.',
                'data' => null,
            ], 422);
        }

        return $this->message($request, $id);
    }

    /** Delete message for me only (everyone not supported). */
    public function destroyMessage(Request $request, int $id, int $messageId)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        try {
            $deleted = $this->deleteChatMessage($id, $messageId, 'me');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        unset($deleted['broadcasted'], $deleted['broadcast_error']);
        $realtime = $this->chatRealtimeMeta($id);

        return response()->json([
            'success' => true,
            'message' => 'Message deleted for you.',
            'data' => [
                'message' => $deleted,
                'scope' => 'me',
                'broadcasted' => false,
                'me' => $realtime['me'] ?? null,
                'realtime' => $realtime,
            ],
        ]);
    }

    /** Bulk delete for me only. Body: { "message_ids": [1,2] } */
    public function destroyMessagesBulk(Request $request, int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        $ids = $request->input('message_ids', $request->input('ids', []));
        if (!is_array($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'message_ids must be an array.',
                'data' => null,
            ], 422);
        }

        try {
            $result = $this->deleteChatMessagesBulk($id, $ids, 'me');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        $realtime = $this->chatRealtimeMeta($id);

        return response()->json([
            'success' => true,
            'message' => 'Messages deleted for you.',
            'data' => [
                'chat_id' => $id,
                'scope' => 'me',
                'messages' => $result['deleted'],
                'skipped' => $result['skipped'],
                'broadcasted' => false,
                'me' => $realtime['me'] ?? null,
                'realtime' => $realtime,
            ],
        ]);
    }

    /** Bulk pin chats. Body: { "chat_ids": [1,2,3] } */
    public function pinBulk(Request $request)
    {
        $ids = $request->input('chat_ids', $request->input('ids', []));
        if (!is_array($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'chat_ids must be an array.',
                'data' => null,
            ], 422);
        }

        try {
            $result = $this->setPinnedBulk($ids, true);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chats pinned.',
            'data' => [
                'chat_ids' => $result['chat_ids'],
                'pinned' => true,
                'skipped' => $result['skipped'],
            ],
        ]);
    }

    /** Bulk unpin chats. Body: { "chat_ids": [1,2,3] } */
    public function unpinBulk(Request $request)
    {
        $ids = $request->input('chat_ids', $request->input('ids', []));
        if (!is_array($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'chat_ids must be an array.',
                'data' => null,
            ], 422);
        }

        try {
            $result = $this->setPinnedBulk($ids, false);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chats unpinned.',
            'data' => [
                'chat_ids' => $result['chat_ids'],
                'pinned' => false,
                'skipped' => $result['skipped'],
            ],
        ]);
    }

    /** Delete chat from my list only (always scope=me — no delete for everyone). */
    public function destroy(Request $request, int $id)
    {
        try {
            $result = $this->deleteChat($id, 'me');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Chat not found.',
                'errors' => $e->errors(),
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat deleted for you.',
            'data' => $result,
        ]);
    }

    /** Bulk delete chats from my list only. Body: { "chat_ids": [1,2] } */
    public function destroyBulk(Request $request)
    {
        $ids = $request->input('chat_ids', $request->input('ids', []));
        if (!is_array($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'chat_ids must be an array.',
                'data' => null,
            ], 422);
        }

        try {
            $result = $this->deleteChatsBulk($ids, 'me');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(),
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chats deleted for you.',
            'data' => [
                'chat_ids' => $result['chat_ids'],
                'scope' => 'me',
                'skipped' => $result['skipped'],
            ],
        ]);
    }

    /** Mark chat as read for the current user. */
    public function read(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        $this->markRead($id);

        return response()->json([
            'success' => true,
            'message' => 'Chat marked as read.',
            'data' => [
                'chat_id' => $id,
                'unread' => false,
                'pinned' => $this->isPinned($id, $this->actor()),
            ],
        ]);
    }

    /** Mark chat as unread for the current user. */
    public function unread(int $id)
    {
        try {
            $this->markUnread($id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Chat not found.',
                'errors' => $e->errors(),
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Chat marked as unread.',
            'data' => [
                'chat_id' => $id,
                'unread' => true,
                'pinned' => $this->isPinned($id, $this->actor()),
            ],
        ]);
    }

    /** Pin chat for the current user. */
    public function pin(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        $this->setPinned($id, true);

        return response()->json([
            'success' => true,
            'message' => 'Chat pinned.',
            'data' => [
                'chat_id' => $id,
                'pinned' => true,
            ],
        ]);
    }

    /** Unpin chat for the current user. */
    public function unpin(int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        $this->setPinned($id, false);

        return response()->json([
            'success' => true,
            'message' => 'Chat unpinned.',
            'data' => [
                'chat_id' => $id,
                'pinned' => false,
            ],
        ]);
    }

    /** Heartbeat — mark self online (call every ~30s while app is open). */
    public function presence(Request $request)
    {
        $this->touchPresence();
        $chatId = (int) $request->query('chat_id', $request->input('chat_id', 0));
        $peer = $chatId > 0 && $this->canSee($chatId)
            ? $this->peerPresenceForChat($chatId)
            : null;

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

    /** Peer online/offline for one chat. */
    public function presenceShow(int $id)
    {
        $this->touchPresence();
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        $peer = $this->peerPresenceForChat($id);

        return response()->json([
            'success' => true,
            'message' => 'Presence fetched.',
            'data' => [
                'chat_id' => $id,
                'peer' => $peer,
                'online' => (bool) ($peer['online'] ?? false),
                'status' => $peer['status'] ?? 'offline',
            ],
        ]);
    }

    protected function messageResponse(int $id, array $sent, string $okMessage)
    {
        $broadcasted = (bool) ($sent['broadcasted'] ?? false);
        $broadcastError = $sent['broadcast_error'] ?? null;
        unset($sent['broadcasted'], $sent['broadcast_error']);
        $sent['mine'] = true;
        $realtime = $this->chatRealtimeMeta($id);

        return response()->json([
            'success' => true,
            'message' => $okMessage,
            'data' => [
                'message' => $sent,
                'broadcasted' => $broadcasted,
                'broadcast' => [
                    'channel' => 'private-crm.chat.' . $id,
                    'event' => 'message.sent',
                    'ok' => $broadcasted,
                    'error' => $broadcastError,
                ],
                'me' => $realtime['me'] ?? null,
                'chat' => $this->chatDetail($id),
                'realtime' => $realtime,
            ],
        ]);
    }

    /**
     * Realtime long-poll: waits until a newer message appears (or timeout).
     * Query: after_id (last message id you have), timeout (1–30 seconds).
     */
    public function updates(Request $request, int $id)
    {
        if (!$this->canSee($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Chat not found.',
                'data' => null,
            ], 404);
        }

        // Unlock session so other API calls are not blocked for the full poll window.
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

            usleep(700000); // 0.7s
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
}
