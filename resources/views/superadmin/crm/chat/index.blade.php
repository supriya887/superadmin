@extends('superadmin.layouts.crm')

@section('content')
@if ($errors->any())
    <div class="crm-chat-error">{{ $errors->first() }}</div>
@endif

<div class="crm-chat-app {{ $active ? 'has-chat' : '' }}">
    <aside class="crm-chat-list">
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
                <a href="{{ route('crm.chat', ['chat' => $chat['id']]) }}" data-unread="{{ $chat['unread'] ? '1' : '0' }}" data-find="{{ strtolower($chat['title'] . ' ' . $chat['preview']) }}" class="crm-chat-row {{ $active && $active['id'] === $chat['id'] ? 'active' : '' }}">
                    <span class="crm-chat-avatar" style="background: {{ $chat['color'] }}">{{ $chat['initials'] }}</span>
                    <span class="crm-chat-row-text">
                        <strong>{{ $chat['title'] }}</strong>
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
                <span class="crm-chat-avatar" style="background: {{ $active['color'] }}">{{ $active['initials'] }}</span>
                <div>
                    <h3>{{ $active['title'] }}</h3>
                    <p>{{ $active['kind'] }}</p>
                </div>
            </header>
            <div class="crm-chat-messages" id="crmChatMessages">
                @php $day = null; @endphp
                @forelse ($active['messages'] as $message)
                    @if ($message['day'] !== $day)
                        @php $day = $message['day']; @endphp
                        <div class="crm-chat-day"><span>{{ $day }}</span></div>
                    @endif
                    <article class="{{ $message['mine'] ? 'mine' : '' }}">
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
                        <time>{{ $message['clock'] }}</time>
                    </article>
                @empty
                    <p class="crm-chat-empty">Send the first message.</p>
                @endforelse
            </div>
            <form method="POST" action="{{ route('crm.chat.message', $active['id']) }}" class="crm-chat-compose" enctype="multipart/form-data" id="crmChatForm">
                @csrf
                <p class="crm-chat-file-name" id="crmChatFileName" hidden></p>
                <div class="crm-chat-compose-row">
                    <label class="crm-chat-attach" title="Attach file">
                        <i data-lucide="paperclip"></i>
                        <input type="file" name="attachment" id="crmChatFile" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip">
                    </label>
                    <input class="crm-chat-type" type="text" name="message" maxlength="5000" placeholder="Type a message" autocomplete="off">
                    <button type="submit" class="crm-chat-send" title="Send">
                        <i data-lucide="send"></i>
                    </button>
                </div>
            </form>
        @else
            <div class="crm-chat-placeholder">
                <h3>Select a conversation</h3>
                <p>Search a user to start a new chat.</p>
            </div>
        @endif
    </section>
</div>
<script>
    const box = document.getElementById('crmChatMessages');
    if (box) box.scrollTop = box.scrollHeight;

    const chatList = document.getElementById('crmChats');
    const chatRows = Array.from(chatList.querySelectorAll('.crm-chat-row'));
    const unreadEmpty = document.getElementById('crmUnreadEmpty');
    const search = document.getElementById('crmChatSearch');
    let chatTab = 'recent';

    function applyChats() {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        document.querySelectorAll('#crmUsers .crm-chat-hit').forEach(function (row) {
            const ok = q !== '' && row.dataset.find.includes(q);
            row.hidden = !ok;
            if (ok) shown++;
        });
        document.getElementById('crmUsers').hidden = shown === 0;
        document.getElementById('crmUserLabel').hidden = shown === 0;

        const matches = [];
        const rest = [];
        let visible = 0;
        chatRows.forEach(function (row) {
            const textOk = q === '' || row.dataset.find.includes(q);
            const unreadOk = chatTab !== 'unread' || row.dataset.unread === '1';
            const ok = textOk && unreadOk;
            row.hidden = !ok;
            if (ok) visible++;
            (ok ? matches : rest).push(row);
        });
        matches.concat(rest).forEach(function (row) {
            chatList.appendChild(row);
        });
        if (unreadEmpty) unreadEmpty.hidden = chatTab !== 'unread' || visible > 0;
    }

    search.addEventListener('input', applyChats);
    document.querySelectorAll('[data-chat-tab]').forEach(function (button) {
        button.addEventListener('click', function () {
            chatTab = button.getAttribute('data-chat-tab');
            document.querySelectorAll('[data-chat-tab]').forEach(function (item) {
                item.classList.toggle('is-on', item === button);
            });
            applyChats();
        });
    });

    const chatForm = document.getElementById('crmChatForm');
    const chatFile = document.getElementById('crmChatFile');
    const chatFileName = document.getElementById('crmChatFileName');

    function shrinkChatImage(file) {
        const limit = 700 * 1024;
        if (!file || !file.type || file.type.indexOf('image/') !== 0 || file.size <= limit) {
            return Promise.resolve(file);
        }
        return new Promise(function (resolve, reject) {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = function () {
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
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        reject();
                        return;
                    }
                    resolve(new File([blob], (file.name || 'photo').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.8);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject();
            };
            img.src = url;
        });
    }

    if (chatFile) {
        chatFile.addEventListener('change', function () {
            const file = chatFile.files && chatFile.files[0];
            if (!file) {
                chatFileName.hidden = true;
                chatFileName.textContent = '';
                return;
            }
            shrinkChatImage(file).then(function (small) {
                if (small !== file && window.DataTransfer) {
                    const list = new DataTransfer();
                    list.items.add(small);
                    chatFile.files = list.files;
                }
                const ready = chatFile.files[0] || small;
                if (ready.size > 800 * 1024) {
                    chatFile.value = '';
                    chatFileName.hidden = false;
                    chatFileName.textContent = 'Choose a file under 1MB.';
                    return;
                }
                chatFileName.hidden = false;
                chatFileName.textContent = ready.name;
            }).catch(function () {
                chatFile.value = '';
                chatFileName.hidden = false;
                chatFileName.textContent = 'Could not use that file.';
            });
        });
    }

    if (chatForm) {
        chatForm.addEventListener('submit', function (event) {
            const text = chatForm.querySelector('[name="message"]').value.trim();
            const file = chatFile && chatFile.files ? chatFile.files[0] : null;
            if (!text && !file) {
                event.preventDefault();
            }
        });
    }
</script>
@endsection
