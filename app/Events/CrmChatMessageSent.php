<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fallback Laravel broadcast event.
 * Primary delivery is ChatController::pushChatRealtime() (direct Pusher HTTP).
 * No queue worker required (ShouldBroadcastNow).
 */
class CrmChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public int $chatId,
        public array $message
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('crm.chat.' . $this->chatId)];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return [
            'chat_id' => $this->chatId,
            'message' => $this->message,
        ];
    }
}
