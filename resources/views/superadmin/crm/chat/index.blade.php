@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
@if ($errors->any())
<div class="crm-chat-error">{{ $errors->first() }}</div>
@endif

<div class=" crm-chat-app {{ $active ? 'has-chat' : '' }}">
    <aside class=" crm-chat-list">
        <div class="crm-chat-list-head">
            <h2>CRM Chat</h2>
        </div>

        <div class="crm-chat-search">
            <i data-lucide="search"></i>
            <input id="crmChatSearch" type="text" placeholder="Search user..." autocomplete="off">
        </div>

        <div class="crm-chat-tabs">
            <button type="button" class="is-on" data-chat-tab="recent">Recent</button>
            <button type="button" data-chat-tab="unread">Unread</button>
        </div>

        <p class="crm-chat-section" id="crmUserLabel" hidden>Users</p>
        <div class="crm-chat-threads crm-chat-user-hits" id="crmUsers" hidden>
            <form method="POST" action="{{ route('crm.chat.store') }}" class="crm-chat-hit" data-find="dummy" hidden>
                @csrf
                <input type="hidden" name="employee_id" value="0">
                <button type="submit" class="crm-chat-row">
                    <span class="crm-chat-avatar" style="background:#94a3b8">D</span>
                    <span class="crm-chat-row-text">
                        <strong>Dummy</strong>
                        <small>Test chat</small>
                    </span>
                </button>
            </form>
            @foreach ($users as $user)
            <form method="POST" action="{{ route('crm.chat.store') }}" class="crm-chat-hit" data-find="{{ strtolower($user->name . ' ' . $user->role) }}" hidden>
                @csrf
                <input type="hidden" name="employee_id" value="{{ $user->id }}">
                <button type="submit" class="crm-chat-row">
                    <span class="crm-chat-avatar" style="background:#5c7cfa">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    <span class="crm-chat-row-text">
                        <strong>{{ $user->name }}</strong>
                        <small>{{ ucfirst(str_replace('_', ' ', (string) $user->role)) }}</small>
                    </span>
                </button>
            </form>
            @endforeach
        </div>

        <p class="crm-chat-section">Messages</p>
        <p class="crm-chat-empty" id="crmUnreadEmpty" hidden>No unread chats.</p>
        <div class="crm-chat-threads" id="crmChats">
            @forelse ($chats as $chat)
            <a href="{{ route('crm.chat', ['chat' => $chat['id']]) }}" data-chat-id="{{ $chat['id'] }}" data-unread="{{ $chat['unread'] ? '1' : '0' }}" data-pinned="{{ !empty($chat['pinned']) ? '1' : '0' }}" data-online="{{ !empty($chat['online']) ? '1' : '0' }}" data-find="{{ strtolower($chat['title'] . ' ' . $chat['preview']) }}" class="crm-chat-row {{ $active && $active['id'] === $chat['id'] ? 'active' : '' }} {{ !empty($chat['pinned']) ? 'is-pinned' : '' }}">
                <span class="crm-chat-avatar-wrap">
                    <span class="crm-chat-avatar" style="background: {{ $chat['color'] }}">{{ $chat['initials'] }}</span>
                    @if (!empty($chat['online']))
                    <i class="crm-chat-online-dot is-on"></i>
                    @endif
                </span>
                <span class="crm-chat-row-text">
                    <span class="crm-chat-row-top">
                        <strong>{{ $chat['title'] }}</strong>
                        @if (!empty($chat['pinned']))
                        <i data-lucide="pin" class="crm-chat-pin-ico"></i>
                        @endif
                    </span>
                    <small>{{ $chat['preview'] }}</small>
                </span>
                <span class="crm-chat-meta">
                    @if ($chat['time'])
                    <em>{{ $chat['time'] }}</em>
                    @endif
                    @if ($chat['unread'])
                    <i class="crm-chat-dot"></i>
                    @endif
                </span>
            </a>
            @empty
            <p class="crm-chat-empty">No conversations yet.</p>
            @endforelse
        </div>
    </aside>

    <section class="crm-chat-room">
        @if ($active)
        <header>
            <a href="{{ route('crm.chat') }}" class="crm-chat-back" title="Back">
                <i data-lucide="arrow-left"></i>
            </a>
            <span class="crm-chat-avatar-wrap">
                <span class="crm-chat-avatar" style="background: {{ $active['color'] }}">{{ $active['initials'] }}</span>
                <i class="crm-chat-online-dot {{ !empty($active['online']) ? 'is-on' : '' }}" id="crmPeerOnline" @if (empty($active['online'])) hidden @endif></i>
            </span>
            <div class="crm-chat-room-title">
                <h3>{{ $active['title'] }}</h3>
                <p id="crmPeerStatus" class="{{ !empty($active['online']) ? 'is-online' : 'is-offline' }}">{{ !empty($active['online']) ? 'Online' : 'Offline' }}</p>
            </div>
            <button type="button" class="crm-chat-pin-btn {{ !empty($active['pinned']) ? 'is-on' : '' }}" id="crmChatPin" title="{{ !empty($active['pinned']) ? 'Unpin chat' : 'Pin chat' }}" data-pinned="{{ !empty($active['pinned']) ? '1' : '0' }}">
                <i data-lucide="pin"></i>
            </button>
        </header>
        <div class="crm-chat-messages" id="crmChatMessages">
            @php $day = null; @endphp
            @forelse ($active['messages'] as $message)
            @if ($message['day'] !== $day)
            @php $day = $message['day']; @endphp
            <div class="crm-chat-day"><span>{{ $day }}</span></div>
            @endif
            <article class="{{ $message['mine'] ? 'mine' : '' }} {{ !empty($message['deleted']) ? 'is-deleted' : '' }}" data-message-id="{{ $message['id'] }}" data-mine="{{ $message['mine'] ? '1' : '0' }}">
                @if (!empty($message['reply_to']))
                <div class="crm-chat-reply-quote">
                    <strong>{{ $message['reply_to']['name'] ?? 'Message' }}</strong>
                    <span>{{ $message['reply_to']['message'] ?? '' }}</span>
                </div>
                @endif
                @if (!empty($message['deleted']))
                <p class="crm-chat-deleted-text">This message was deleted</p>
                @else
                @if ($message['message'] !== '')
                <p>{{ $message['message'] }}</p>
                @endif
                @if (!empty($message['attachment_url']))
                @if (!empty($message['attachment_image']))
                <a href="{{ $message['attachment_url'] }}" target="_blank" rel="noopener">
                    <img class="crm-chat-photo" src="{{ $message['attachment_url'] }}" alt="{{ $message['attachment_name'] }}">
                </a>
                @endif
                <a class="crm-chat-file" href="{{ $message['attachment_url'] }}" target="_blank" rel="noopener">{{ $message['attachment_name'] ?: 'Attachment' }}</a>
                @endif
                @endif
                @if (empty($message['deleted']))
                <span class="crm-chat-msg-actions">
                    <button type="button" class="crm-chat-msg-btn" data-reply-msg title="Reply"><i data-lucide="reply"></i></button>
                    <button type="button" class="crm-chat-msg-btn is-danger" data-del-msg title="Delete"><i data-lucide="trash-2"></i></button>
                </span>
                @endif
                <div class="crm-chat-msg-foot">
                    <time>{{ $message['clock'] }}</time>
                </div>
            </article>
            @empty
            <p class="crm-chat-empty">Send the first message.</p>
            @endforelse
        </div>
        <form method="POST" action="{{ route('crm.chat.message', $active['id']) }}" class="crm-chat-compose" enctype="multipart/form-data" id="crmChatForm">
            @csrf
            <input type="hidden" name="reply_to_id" id="crmReplyToId" value="">
            <div class="crm-chat-reply-bar" id="crmReplyBar" hidden>
                <i data-lucide="reply" class="crm-chat-reply-bar-ico"></i>
                <div class="crm-chat-reply-bar-text">
                    <strong id="crmReplyName">Reply</strong>
                    <span id="crmReplyPreview"></span>
                </div>
                <button type="button" id="crmReplyClear" title="Cancel reply"><i data-lucide="x"></i></button>
            </div>
            <p class="crm-chat-file-name" id="crmChatFileName" hidden></p>
            <div class="crm-chat-compose-row">
                <label class="crm-chat-attach" title="Attach file">
                    <i data-lucide="paperclip"></i>
                    <input type="file" name="attachment" id="crmChatFile" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip">
                </label>
                <input class="crm-chat-type" type="text" name="message" maxlength="5000" placeholder="Type a message" autocomplete="off">
                <button type="button" class="crm-chat-send" id="crmChatSend" title="Send">
                    <i data-lucide="send"></i>
                </button>
            </div>
        </form>
        @else
        <div class="crm-chat-placeholder">
            <div class="crm-chat-placeholder-ico"><i data-lucide="messages-square"></i></div>
            <h3>Select a conversation</h3>
            <p>Search a user to start a new chat, or open one from Recent.</p>
        </div>
        @endif
    </section>
</div>

<div class="crm-chat-ctx" id="crmChatCtx" hidden>
    <button type="button" data-ctx="unread">Mark unread</button>
    <button type="button" data-ctx="pin">Pin chat</button>
    <button type="button" data-ctx="delete" class="is-danger">Delete chat</button>
</div>

@php
$realtime = $realtime ?? [];
$activeChatId = $active['id'] ?? 0;
$lastMessageId = 0;
if (!empty($active['messages'])) {
$lastMessageId = (int) ($active['messages'][count($active['messages']) - 1]['id'] ?? 0);
}
@endphp
<script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.1/dist/echo.iife.js"></script>
<script>
    const box = document.getElementById('crmChatMessages');
    if (box) box.scrollTop = box.scrollHeight;

    const chatList = document.getElementById('crmChats');
    const unreadEmpty = document.getElementById('crmUnreadEmpty');
    const search = document.getElementById('crmChatSearch');
    let chatTab = 'recent';
    const realtime = @json($realtime);
    const activeChatId = {
        {
            (int) $activeChatId
        }
    };
    const chatListUrl = @json(route('crm.chat.list'));
    const chatBaseUrl = @json(url('/crm/chat'));
    const presenceUrl = @json(route('crm.chat.presence'));
    const pinUrl = activeChatId ? (chatBaseUrl + '/' + activeChatId + '/pin') : '';
    const meActor = (realtime && realtime.me) ? realtime.me : {
        type: 'admin',
        id: {
            {
                (int) session('userId')
            }
        }
    };
    let latestMessageId = {
        {
            (int) $lastMessageId
        }
    };
    let seenMessageIds = {};
    let hiddenMessageIds = {};
    let listPollTimer = null;
    let presenceTimer = null;
    let crmPusherSocketId = '';
    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function crmHeaders(extra) {
        return Object.assign({
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken
        }, extra || {});
    }

    function chatRows() {
        return Array.from(chatList.querySelectorAll('.crm-chat-row'));
    }

    function applyChats() {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        document.querySelectorAll('#crmUsers .crm-chat-hit').forEach(function(row) {
            const ok = q !== '' && row.dataset.find.includes(q);
            row.hidden = !ok;
            if (ok) shown++;
        });
        document.getElementById('crmUsers').hidden = shown === 0;
        document.getElementById('crmUserLabel').hidden = shown === 0;

        const matches = [];
        const rest = [];
        let visible = 0;
        chatRows().forEach(function(row) {
            const textOk = q === '' || row.dataset.find.includes(q);
            const unreadOk = chatTab !== 'unread' || row.dataset.unread === '1';
            const ok = textOk && unreadOk;
            row.hidden = !ok;
            if (ok) visible++;
            (ok ? matches : rest).push(row);
        });
        matches.concat(rest).forEach(function(row) {
            chatList.appendChild(row);
        });
        if (unreadEmpty) unreadEmpty.hidden = chatTab !== 'unread' || visible > 0;
    }

    function previewTextFromMessage(message) {
        if (!message) return 'No messages yet';
        const text = String(message.message || '').trim();
        if (text) return text.length > 80 ? text.slice(0, 77) + '...' : text;
        return message.attachment_name || 'Attachment';
    }

    function setChatRowUnread(row, unread) {
        row.dataset.unread = unread ? '1' : '0';
        let meta = row.querySelector('.crm-chat-meta');
        if (!meta) {
            meta = document.createElement('span');
            meta.className = 'crm-chat-meta';
            row.appendChild(meta);
        }
        let dot = meta.querySelector('.crm-chat-dot');
        if (unread && !dot) {
            dot = document.createElement('i');
            dot.className = 'crm-chat-dot';
            meta.appendChild(dot);
        } else if (!unread && dot) {
            dot.remove();
        }
    }

    function ensureChatRow(chat) {
        let row = chatList.querySelector('.crm-chat-row[data-chat-id="' + chat.id + '"]');
        if (row) return row;

        const empty = chatList.querySelector(':scope > .crm-chat-empty');
        if (empty) empty.remove();

        row = document.createElement('a');
        row.href = chatBaseUrl + '?chat=' + encodeURIComponent(chat.id);
        row.className = 'crm-chat-row' + (activeChatId === Number(chat.id) ? ' active' : '');
        row.dataset.chatId = String(chat.id);
        row.innerHTML =
            '<span class="crm-chat-avatar-wrap"><span class="crm-chat-avatar" style="background:' + escapeHtml(chat.color || '#5c7cfa') + '">' + escapeHtml(chat.initials || '?') + '</span></span>' +
            '<span class="crm-chat-row-text"><span class="crm-chat-row-top"><strong></strong></span><small></small></span>' +
            '<span class="crm-chat-meta"><em></em></span>';
        chatList.prepend(row);
        refreshIcons(row);
        return row;
    }

    function refreshIcons(root) {
        if (window.lucide && lucide.createIcons) {
            lucide.createIcons(root ? {
                nodes: root.querySelectorAll ? root.querySelectorAll('[data-lucide]') : [root]
            } : undefined);
        }
    }

    function paintChatRow(row, chat) {
        const title = chat.title || 'Chat';
        const preview = chat.preview || 'No messages yet';
        const time = chat.time || '';
        const unread = !!chat.unread && Number(chat.id) !== activeChatId;
        const pinned = !!chat.pinned;
        const online = !!chat.online;

        row.dataset.find = (title + ' ' + preview).toLowerCase();
        row.dataset.pinned = pinned ? '1' : '0';
        row.dataset.online = online ? '1' : '0';
        row.classList.toggle('is-pinned', pinned);
        const avatar = row.querySelector('.crm-chat-avatar');
        if (avatar) {
            if (chat.color) avatar.style.background = chat.color;
            if (chat.initials) avatar.textContent = chat.initials;
        }
        const wrap = row.querySelector('.crm-chat-avatar-wrap');
        let onlineDot = row.querySelector('.crm-chat-online-dot');
        if (online) {
            if (!onlineDot && wrap) {
                onlineDot = document.createElement('i');
                onlineDot.className = 'crm-chat-online-dot is-on';
                wrap.appendChild(onlineDot);
            } else if (onlineDot) {
                onlineDot.classList.add('is-on');
                onlineDot.hidden = false;
            }
        } else if (onlineDot) {
            onlineDot.remove();
        }
        let top = row.querySelector('.crm-chat-row-top');
        if (!top) {
            const text = row.querySelector('.crm-chat-row-text');
            top = document.createElement('span');
            top.className = 'crm-chat-row-top';
            const strongOld = row.querySelector('.crm-chat-row-text strong');
            if (strongOld && text) {
                top.appendChild(strongOld);
                text.insertBefore(top, text.firstChild);
            }
        }
        let strong = top ? top.querySelector('strong') : row.querySelector('.crm-chat-row-text strong');
        if (strong) strong.textContent = title;
        if (top) {
            let pin = top.querySelector('.crm-chat-pin-ico');
            if (pinned && !pin) {
                pin = document.createElement('i');
                pin.setAttribute('data-lucide', 'pin');
                pin.className = 'crm-chat-pin-ico';
                top.appendChild(pin);
                refreshIcons(top);
            } else if (!pinned && pin) {
                pin.remove();
            }
        }
        const small = row.querySelector('.crm-chat-row-text small');
        if (small) small.textContent = preview;
        let em = row.querySelector('.crm-chat-meta em');
        if (time) {
            if (!em) {
                em = document.createElement('em');
                const meta = row.querySelector('.crm-chat-meta') || row;
                meta.insertBefore(em, meta.firstChild);
            }
            em.textContent = time;
        } else if (em) {
            em.textContent = '';
        }
        setChatRowUnread(row, unread);
    }

    function bumpChatList(chatId, message) {
        if (!chatId || !chatList) return;
        let row = chatList.querySelector('.crm-chat-row[data-chat-id="' + chatId + '"]');
        if (!row) {
            refreshChatList();
            return;
        }
        const preview = previewTextFromMessage(message);
        const titleEl = row.querySelector('.crm-chat-row-text strong');
        const title = titleEl ? titleEl.textContent : 'Chat';
        const small = row.querySelector('.crm-chat-row-text small');
        if (small) small.textContent = preview;
        row.dataset.find = (title + ' ' + preview).toLowerCase();
        let em = row.querySelector('.crm-chat-meta em');
        if (!em) {
            em = document.createElement('em');
            const meta = row.querySelector('.crm-chat-meta') || row;
            meta.insertBefore(em, meta.firstChild);
        }
        em.textContent = (message && (message.clock || message.time)) || '';
        setChatRowUnread(row, !!(message && !message.mine) && Number(chatId) !== activeChatId);
        chatList.prepend(row);
        applyChats();
    }

    function syncChatList(chats) {
        if (!chatList || !Array.isArray(chats)) return;
        const keep = {};
        chats.forEach(function(chat) {
            keep[String(chat.id)] = true;
            paintChatRow(ensureChatRow(chat), chat);
        });
        chatRows().forEach(function(row) {
            const id = String(row.dataset.chatId || '');
            if (id && !keep[id]) row.remove();
        });
        for (let i = chats.length - 1; i >= 0; i--) {
            const row = chatList.querySelector('.crm-chat-row[data-chat-id="' + chats[i].id + '"]');
            if (row) chatList.prepend(row);
        }
        applyChats();
    }


    function refreshChatList() {
        let url = chatListUrl;
        if (activeChatId) {
            url += (url.indexOf('?') >= 0 ? '&' : '?') +
                'active_chat_id=' + encodeURIComponent(activeChatId) +
                '&after_id=' + encodeURIComponent(latestMessageId);
        }
        fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            const data = (payload || {}).data || {};
            syncChatList(data.chats || []);
            // Keep open chatbox in sync with sidebar (same refresh).
            (data.messages || []).forEach(appendChatMessage);
            if (data.peer) setPeerStatus(data.peer);
        }).catch(function() {});
    }

    function setPeerStatus(peer) {
        const online = !!(peer && peer.online);
        const dot = document.getElementById('crmPeerOnline');
        const status = document.getElementById('crmPeerStatus');
        if (dot) {
            dot.classList.toggle('is-on', online);
            dot.hidden = !online;
        }
        if (status) {
            status.textContent = online ? 'Online' : 'Offline';
            status.classList.toggle('is-online', online);
            status.classList.toggle('is-offline', !online);
        }
    }

    function clearReply() {
        const replyId = document.getElementById('crmReplyToId');
        const bar = document.getElementById('crmReplyBar');
        if (replyId) replyId.value = '';
        if (bar) bar.hidden = true;
    }

    function setReply(messageId, name, preview) {
        const replyId = document.getElementById('crmReplyToId');
        const bar = document.getElementById('crmReplyBar');
        const nameEl = document.getElementById('crmReplyName');
        const previewEl = document.getElementById('crmReplyPreview');
        if (!replyId || !bar) return;
        replyId.value = String(messageId);
        if (nameEl) nameEl.textContent = name || 'Reply';
        if (previewEl) previewEl.textContent = preview || '';
        bar.hidden = false;
        const textInput = chatForm ? chatForm.querySelector('[name="message"]') : null;
        if (textInput) textInput.focus();
    }

    function removeMessageFromView(messageId) {
        const id = String(messageId);
        hiddenMessageIds[id] = true;
        if (!box) return;
        const article = box.querySelector('article[data-message-id="' + id + '"]');
        if (article) article.remove();
    }

    function markMessageDeleted(messageId) {
        const id = String(messageId);
        // Others still see a stub; if I deleted it myself it's removed via removeMessageFromView.
        if (hiddenMessageIds[id]) return;
        if (!box) return;
        const article = box.querySelector('article[data-message-id="' + id + '"]');
        if (!article) return;
        article.classList.add('is-deleted');
        article.innerHTML = '<p class="crm-chat-deleted-text">This message was deleted</p><div class="crm-chat-msg-foot"><time></time></div>';
    }

    function messageHtml(message, mine) {
        let html = '';
        if (message.reply_to) {
            html += '<div class="crm-chat-reply-quote"><strong>' + escapeHtml(message.reply_to.name || 'Message') + '</strong><span>' + escapeHtml(message.reply_to.message || '') + '</span></div>';
        }
        if (message.deleted) {
            html += '<p class="crm-chat-deleted-text">This message was deleted</p>';
        } else {
            if (message.message) html += '<p>' + escapeHtml(message.message) + '</p>';
            if (message.attachment_url) {
                if (message.attachment_image) {
                    html += '<a href="' + escapeHtml(message.attachment_url) + '" target="_blank" rel="noopener"><img class="crm-chat-photo" src="' + escapeHtml(message.attachment_url) + '" alt=""></a>';
                }
                html += '<a class="crm-chat-file" href="' + escapeHtml(message.attachment_url) + '" target="_blank" rel="noopener">' + escapeHtml(message.attachment_name || 'Attachment') + '</a>';
            }
            html += '<span class="crm-chat-msg-actions">';
            html += '<button type="button" class="crm-chat-msg-btn" data-reply-msg title="Reply"><i data-lucide="reply"></i></button>';
            html += '<button type="button" class="crm-chat-msg-btn is-danger" data-del-msg title="Delete"><i data-lucide="trash-2"></i></button>';
            html += '</span>';
        }
        html += '<div class="crm-chat-msg-foot"><time>' + escapeHtml(message.clock || message.time || '') + '</time></div>';
        return html;
    }

    function startChatListPoll() {
        if (listPollTimer) clearInterval(listPollTimer);
        refreshChatList();
        listPollTimer = setInterval(refreshChatList, 3000);
    }

    search.addEventListener('input', applyChats);
    document.querySelectorAll('[data-chat-tab]').forEach(function(button) {
        button.addEventListener('click', function() {
            chatTab = button.getAttribute('data-chat-tab');
            document.querySelectorAll('[data-chat-tab]').forEach(function(item) {
                item.classList.toggle('is-on', item === button);
            });
            applyChats();
        });
    });

    const chatCtx = document.getElementById('crmChatCtx');
    let ctxChatId = 0;
    let ctxRow = null;

    function hideChatCtx() {
        if (!chatCtx) return;
        chatCtx.hidden = true;
        ctxChatId = 0;
        ctxRow = null;
    }

    function showChatCtx(row, x, y) {
        if (!chatCtx || !row) return;
        ctxRow = row;
        ctxChatId = Number(row.dataset.chatId || 0);
        if (!ctxChatId) return;

        const pinned = row.dataset.pinned === '1';
        const pinBtn = chatCtx.querySelector('[data-ctx="pin"]');
        if (pinBtn) pinBtn.textContent = pinned ? 'Unpin chat' : 'Pin chat';

        chatCtx.hidden = false;
        const menuW = chatCtx.offsetWidth || 160;
        const menuH = chatCtx.offsetHeight || 120;
        const left = Math.min(x, window.innerWidth - menuW - 8);
        const top = Math.min(y, window.innerHeight - menuH - 8);
        chatCtx.style.left = Math.max(8, left) + 'px';
        chatCtx.style.top = Math.max(8, top) + 'px';
    }

    function markChatUnread(chatId) {
        fetch(chatBaseUrl + '/' + chatId + '/unread', {
            method: 'POST',
            headers: crmHeaders({
                'Content-Type': 'application/json'
            }),
            credentials: 'same-origin',
            body: '{}'
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            if (!payload || !payload.success) return;
            const row = chatList.querySelector('.crm-chat-row[data-chat-id="' + chatId + '"]');
            if (row) setChatRowUnread(row, true);
            applyChats();
        }).catch(function() {});
    }

    function toggleChatPin(chatId, row) {
        const pinned = row && row.dataset.pinned === '1';
        const url = pinned ?
            (chatBaseUrl + '/' + chatId + '/unpin') :
            (chatBaseUrl + '/' + chatId + '/pin');
        fetch(url, {
            method: 'POST',
            headers: crmHeaders({
                'Content-Type': 'application/json'
            }),
            credentials: 'same-origin',
            body: '{}'
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            if (!payload || !payload.success) return;
            const next = !!(payload.data && payload.data.pinned);
            const target = chatList.querySelector('.crm-chat-row[data-chat-id="' + chatId + '"]') || row;
            if (target) {
                paintChatRow(target, {
                    id: chatId,
                    title: (target.querySelector('.crm-chat-row-text strong') || {}).textContent || 'Chat',
                    preview: (target.querySelector('.crm-chat-row-text small') || {}).textContent || '',
                    time: (target.querySelector('.crm-chat-meta em') || {}).textContent || '',
                    color: ((target.querySelector('.crm-chat-avatar') || {}).style || {}).background || '#5c7cfa',
                    initials: (target.querySelector('.crm-chat-avatar') || {}).textContent || '?',
                    unread: target.dataset.unread === '1',
                    pinned: next,
                    online: target.dataset.online === '1'
                });
                if (next) chatList.prepend(target);
                applyChats();
            }
            if (Number(activeChatId) === chatId) {
                const pinBtn = document.getElementById('crmChatPin');
                if (pinBtn) {
                    pinBtn.dataset.pinned = next ? '1' : '0';
                    pinBtn.classList.toggle('is-on', next);
                    pinBtn.title = next ? 'Unpin chat' : 'Pin chat';
                }
            }
        }).catch(function() {});
    }

    function deleteChatForMe(chatId) {
        if (!window.confirm('Delete this chat from your list?')) return;
        fetch(chatBaseUrl + '/' + chatId + '/delete', {
            method: 'POST',
            headers: crmHeaders({
                'Content-Type': 'application/json'
            }),
            credentials: 'same-origin',
            body: JSON.stringify({
                scope: 'me'
            })
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            if (!payload || !payload.success) {
                console.error('[crm-chat] delete chat failed', payload);
                return;
            }
            const row = chatList.querySelector('.crm-chat-row[data-chat-id="' + chatId + '"]');
            if (row) row.remove();
            if (!chatList.querySelector('.crm-chat-row')) {
                const empty = document.createElement('p');
                empty.className = 'crm-chat-empty';
                empty.textContent = 'No conversations yet.';
                chatList.appendChild(empty);
            }
            if (Number(activeChatId) === chatId) {
                window.location.href = chatBaseUrl;
            }
        }).catch(function(err) {
            console.error('[crm-chat] delete chat error', err);
        });
    }

    if (chatList) {
        chatList.addEventListener('contextmenu', function(event) {
            const row = event.target.closest('.crm-chat-row[data-chat-id]');
            if (!row || !chatList.contains(row)) return;
            event.preventDefault();
            event.stopPropagation();
            showChatCtx(row, event.clientX, event.clientY);
        }, true);
    }

    if (chatCtx) {
        chatCtx.addEventListener('contextmenu', function(event) {
            event.preventDefault();
            event.stopPropagation();
        });
        chatCtx.addEventListener('click', function(event) {
            event.stopPropagation();
            const action = event.target.closest('[data-ctx]');
            if (!action || !ctxChatId) return;
            const chatId = ctxChatId;
            const row = ctxRow;
            const kind = action.getAttribute('data-ctx');
            hideChatCtx();
            if (kind === 'unread') markChatUnread(chatId);
            else if (kind === 'pin') toggleChatPin(chatId, row);
            else if (kind === 'delete') deleteChatForMe(chatId);
        });
    }

    document.addEventListener('click', hideChatCtx);
    document.addEventListener('contextmenu', function(event) {
        if (chatCtx && !chatCtx.hidden && !event.target.closest('#crmChatCtx, #crmChats .crm-chat-row')) {
            hideChatCtx();
        }
    });
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') hideChatCtx();
    });
    window.addEventListener('scroll', hideChatCtx, true);

    const chatForm = document.getElementById('crmChatForm');
    const chatFile = document.getElementById('crmChatFile');
    const chatFileName = document.getElementById('crmChatFileName');

    function shrinkChatImage(file) {
        const limit = 700 * 1024;
        if (!file || !file.type || file.type.indexOf('image/') !== 0 || file.size <= limit) {
            return Promise.resolve(file);
        }
        return new Promise(function(resolve, reject) {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = function() {
                URL.revokeObjectURL(url);
                let width = img.width;
                let height = img.height;
                const max = 1280;
                if (width > max || height > max) {
                    if (width > height) {
                        height = Math.round(height * max / width);
                        width = max;
                    } else {
                        width = Math.round(width * max / height);
                        height = max;
                    }
                }
                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                canvas.toBlob(function(blob) {
                    if (!blob) {
                        reject();
                        return;
                    }
                    resolve(new File([blob], (file.name || 'photo').replace(/\.\w+$/, '') + '.jpg', {
                        type: 'image/jpeg'
                    }));
                }, 'image/jpeg', 0.8);
            };
            img.onerror = function() {
                URL.revokeObjectURL(url);
                reject();
            };
            img.src = url;
        });
    }

    if (chatFile) {
        chatFile.addEventListener('change', function() {
            const file = chatFile.files && chatFile.files[0];
            if (!file) {
                chatFileName.hidden = true;
                chatFileName.textContent = '';
                return;
            }
            shrinkChatImage(file).then(function(small) {
                if (small !== file && window.DataTransfer) {
                    const list = new DataTransfer();
                    list.items.add(small);
                    chatFile.files = list.files;
                }
                const ready = chatFile.files[0] || small;
                if (ready.size > 5 * 1024 * 1024) {
                    chatFile.value = '';
                    chatFileName.hidden = false;
                    chatFileName.textContent = 'Choose a file under 5MB.';
                    return;
                }
                chatFileName.hidden = false;
                chatFileName.textContent = ready.name;
            }).catch(function() {
                chatFile.value = '';
                chatFileName.hidden = false;
                chatFileName.textContent = 'Could not use that file.';
            });
        });
    }

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function isMineMessage(message) {
        if (!message) return false;
        if (message.mine === true) return true;
        // Pusher wire payload forces mine=false for receivers — re-detect for sender UI.
        return message.sender_type === meActor.type &&
            Number(message.sender_id) === Number(meActor.id);
    }

    function appendChatMessage(message) {
        if (!box || !message || !message.id) return;
        const id = String(message.id);
        if (hiddenMessageIds[id] || message.hidden || message.deleted_for_me) return;
        if (seenMessageIds[id]) return;
        seenMessageIds[id] = true;
        latestMessageId = Math.max(latestMessageId, parseInt(id, 10) || 0);
        const mine = isMineMessage(message);

        const empty = box.querySelector('.crm-chat-empty');
        if (empty) empty.remove();

        const days = box.querySelectorAll('.crm-chat-day span');
        const lastDay = days.length ? days[days.length - 1].textContent : null;
        if (message.day && message.day !== lastDay) {
            const day = document.createElement('div');
            day.className = 'crm-chat-day';
            day.innerHTML = '<span>' + escapeHtml(message.day) + '</span>';
            box.appendChild(day);
        }

        const article = document.createElement('article');
        article.setAttribute('data-message-id', id);
        article.dataset.mine = mine ? '1' : '0';
        article.className = (mine ? 'mine ' : '') + (message.deleted ? 'is-deleted' : '');
        article.innerHTML = messageHtml(message, mine);
        box.appendChild(article);
        refreshIcons(article);
        box.scrollTop = box.scrollHeight;
        if (activeChatId) bumpChatList(activeChatId, Object.assign({}, message, {
            mine: mine
        }));
    }

    function showChatSendError(text) {
        if (!chatFileName) {
            window.alert(text || 'Could not send message.');
            return;
        }
        chatFileName.hidden = false;
        chatFileName.textContent = text || 'Could not send message.';
    }

    if (box) {
        box.querySelectorAll('article[data-message-id]').forEach(function(el) {
            seenMessageIds[String(el.getAttribute('data-message-id'))] = true;
        });
    }

    function startWebsocket() {
        if (!activeChatId || !realtime || !realtime.key) {
            console.warn('[crm-chat] Pusher not configured');
            return false;
        }
        if (typeof Pusher === 'undefined') {
            console.warn('[crm-chat] Pusher JS missing');
            return false;
        }

        const csrf = document.querySelector('meta[name="csrf-token"]');
        const channelName = 'private-crm.chat.' + activeChatId;
        const authEndpoint = realtime.auth_endpoint_web || @json(url('/crm/chat/broadcasting/auth'));

        // Native Pusher (same as RN) — avoids Echo event-name quirks.
        const pusher = new Pusher(realtime.key, {
            cluster: realtime.cluster || 'ap2',
            forceTLS: realtime.force_tls !== false,
            authEndpoint: authEndpoint,
            auth: {
                headers: {
                    'X-CSRF-TOKEN': csrf ? csrf.content : '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }
        });

        function onLiveMessage(payload) {
            const msg = payload && payload.message ? payload.message : payload;
            if (msg) appendChatMessage(msg);
        }

        pusher.connection.bind('connected', function() {
            crmPusherSocketId = pusher.connection.socket_id || '';
        });

        const channel = pusher.subscribe(channelName);
        channel.bind('pusher:subscription_succeeded', function() {
            crmPusherSocketId = pusher.connection.socket_id || crmPusherSocketId;
            console.log('[crm-chat] subscribed', channelName);
        });
        channel.bind('pusher:subscription_error', function(err) {
            console.error('[crm-chat] subscribe error', err);
        });
        channel.bind('message.sent', onLiveMessage);
        channel.bind('message.deleted', function(payload) {
            const msg = payload && payload.message ? payload.message : payload;
            const mid = msg && (msg.id || msg.message_id || (payload && payload.message_id));
            if (mid) markMessageDeleted(mid);
        });
        window.__crmChatPusher = pusher;
        window.__crmChatChannel = channel;
        return true;
    }

    if (box) {
        box.addEventListener('click', function(event) {
            const replyBtn = event.target.closest('[data-reply-msg]');
            const delBtn = event.target.closest('[data-del-msg]');
            const article = event.target.closest('article[data-message-id]');
            if (!article) return;
            const mid = article.getAttribute('data-message-id');
            if (replyBtn) {
                const p = article.querySelector('p:not(.crm-chat-deleted-text)');
                const name = article.classList.contains('mine') ? 'You' : (document.querySelector('.crm-chat-room-title h3') || {}).textContent || 'Message';
                setReply(mid, name, p ? p.textContent : '');
            }
            if (delBtn) {
                if (!window.confirm('Delete this message for you?')) return;
                const headers = crmHeaders({
                    'Content-Type': 'application/json'
                });
                if (crmPusherSocketId) headers['X-Socket-Id'] = crmPusherSocketId;
                fetch(chatBaseUrl + '/' + activeChatId + '/messages/' + mid + '/delete', {
                    method: 'POST',
                    headers: headers,
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        scope: 'me'
                    })
                }).then(function(res) {
                    return res.json();
                }).then(function(payload) {
                    if (!payload || !payload.success) {
                        console.error('[crm-chat] delete message failed', payload);
                        return;
                    }
                    removeMessageFromView(mid);
                }).catch(function(err) {
                    console.error('[crm-chat] delete message error', err);
                });
            }
        });
    }

    const replyClear = document.getElementById('crmReplyClear');
    if (replyClear) replyClear.addEventListener('click', clearReply);

    const pinBtn = document.getElementById('crmChatPin');
    if (pinBtn && activeChatId) {
        pinBtn.addEventListener('click', function() {
            const pinned = pinBtn.dataset.pinned === '1';
            const url = pinned ?
                (chatBaseUrl + '/' + activeChatId + '/unpin') :
                (chatBaseUrl + '/' + activeChatId + '/pin');
            pinBtn.disabled = true;
            fetch(url, {
                method: 'POST',
                headers: crmHeaders({
                    'Content-Type': 'application/json'
                }),
                credentials: 'same-origin',
                body: '{}'
            }).then(function(res) {
                return res.json().then(function(payload) {
                    return {
                        ok: res.ok,
                        payload: payload
                    };
                }).catch(function() {
                    return {
                        ok: false,
                        payload: null
                    };
                });
            }).then(function(result) {
                const payload = result.payload;
                if (!result.ok || !payload || !payload.success) {
                    console.error('[crm-chat] pin failed', payload);
                    return;
                }
                const next = !!(payload.data && payload.data.pinned);
                pinBtn.dataset.pinned = next ? '1' : '0';
                pinBtn.classList.toggle('is-on', next);
                pinBtn.title = next ? 'Unpin chat' : 'Pin chat';
                const row = chatList && chatList.querySelector('.crm-chat-row[data-chat-id="' + activeChatId + '"]');
                if (row) {
                    paintChatRow(row, {
                        id: activeChatId,
                        title: (row.querySelector('.crm-chat-row-text strong') || {}).textContent || 'Chat',
                        preview: (row.querySelector('.crm-chat-row-text small') || {}).textContent || '',
                        time: (row.querySelector('.crm-chat-meta em') || {}).textContent || '',
                        unread: row.dataset.unread === '1',
                        pinned: next,
                        online: row.dataset.online === '1',
                        color: (row.querySelector('.crm-chat-avatar') || {}).style.background,
                        initials: (row.querySelector('.crm-chat-avatar') || {}).textContent
                    });
                    if (next) chatList.prepend(row);
                }
                refreshChatList();
            }).catch(function(err) {
                console.error('[crm-chat] pin error', err);
            }).finally(function() {
                pinBtn.disabled = false;
            });
        });
    }

    function beatPresence() {
        let url = presenceUrl;
        if (activeChatId) url += (url.indexOf('?') >= 0 ? '&' : '?') + 'chat_id=' + encodeURIComponent(activeChatId);
        fetch(url, {
            method: 'POST',
            headers: crmHeaders(),
            credentials: 'same-origin'
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            const peer = payload && payload.data ? payload.data.peer : null;
            if (peer) setPeerStatus(peer);
        }).catch(function() {});
    }

    function startPresence() {
        beatPresence();
        if (presenceTimer) clearInterval(presenceTimer);
        presenceTimer = setInterval(beatPresence, 30000);
    }

    if (chatForm) {
        let sending = false;
        const sendBtn = document.getElementById('crmChatSend') || chatForm.querySelector('.crm-chat-send');
        const textInput = chatForm.querySelector('[name="message"]');

        // Never allow native form POST (that causes browser "reload / resubmit" prompts).
        chatForm.addEventListener('submit', function(event) {
            event.preventDefault();
            event.stopPropagation();
            sendChatMessage();
            return false;
        });

        function sendChatMessage() {
            if (sending) return;

            const text = textInput ? textInput.value.trim() : '';
            const file = chatFile && chatFile.files ? chatFile.files[0] : null;
            if (!text && !file) return;

            sending = true;
            if (sendBtn) sendBtn.disabled = true;

            const csrf = document.querySelector('meta[name="csrf-token"]');
            const body = new FormData(chatForm);
            const headers = {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf ? csrf.content : ''
            };
            if (crmPusherSocketId) {
                headers['X-Socket-Id'] = crmPusherSocketId;
            }
            fetch(chatForm.action, {
                method: 'POST',
                body: body,
                headers: headers,
                credentials: 'same-origin'
            }).then(function(res) {
                return res.json().then(function(payload) {
                    return {
                        ok: res.ok,
                        status: res.status,
                        payload: payload
                    };
                }).catch(function() {
                    return {
                        ok: false,
                        status: res.status,
                        payload: null
                    };
                });
            }).then(function(result) {
                const payload = result.payload;
                if (!result.ok || !payload || !payload.success) {
                    if (result.status === 419) {
                        showChatSendError('Session expired. Refresh the page and try again.');
                        return;
                    }
                    const msg = (payload && (payload.message || (payload.errors && Object.values(payload.errors)[0] && Object.values(payload.errors)[0][0]))) || 'Could not send message.';
                    showChatSendError(msg);
                    return;
                }
                if (payload.data && payload.data.message) {
                    appendChatMessage(payload.data.message);
                }
                if (textInput) textInput.value = '';
                if (chatFile) chatFile.value = '';
                if (chatFileName) {
                    chatFileName.hidden = true;
                    chatFileName.textContent = '';
                }
                clearReply();
            }).catch(function() {
                showChatSendError('Could not send message.');
            }).finally(function() {
                sending = false;
                if (sendBtn) sendBtn.disabled = false;
            });
        }

        if (sendBtn) {
            sendBtn.addEventListener('click', function(event) {
                event.preventDefault();
                sendChatMessage();
            });
        }
        if (textInput) {
            textInput.addEventListener('keydown', function(event) {
                if (event.key === 'Enter' && !event.shiftKey) {
                    event.preventDefault();
                    sendChatMessage();
                }
            });
        }
    }

    if (activeChatId) {
        // Pusher only — no long-poll.
        if (!startWebsocket()) {
            console.error('[crm-chat] realtime unavailable (Pusher required)');
        }
    }
    startChatListPoll();
    startPresence();
</script>
</main>
@endsection
