<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// CRM chat realtime (Echo / Reverb / Pusher) — CRM token + web session
Broadcast::channel('crm.chat.{chatId}', function ($user, $chatId) {
    try {
        return app(\App\Http\Controllers\SuperAdmin\Crm\ChatController::class)
            ->canSee((int) $chatId);
    } catch (\Throwable $e) {
        return false;
    }
}, ['guards' => ['crm', 'web']]);
