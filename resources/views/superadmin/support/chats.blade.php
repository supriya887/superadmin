@extends('superadmin.layouts.app')

@push('styles')
<style>
    .sc-wrap { display: grid; grid-template-columns: 360px 1fr; gap: 20px; height: calc(100vh - 220px); min-height: 520px; }
    @media (max-width: 991px) { .sc-wrap { grid-template-columns: 1fr; height: auto; } }
    .sc-panel { display: flex; flex-direction: column; height: 100%; min-height: 0; padding: 0; }
    .sc-panel-head { padding: 16px 20px; border-bottom: 1px solid #e5e7eb; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .sc-panel-head h3 { margin: 0; font-size: 18px; font-weight: 600; color: #1E1E1E; }
    .sc-list, .sc-stream { overflow-y: auto; flex: 1; }
    .sc-stream { background: #f7f8fa; padding: 16px 20px; }
    .sc-thread { cursor: pointer; padding: 12px 16px; border-bottom: 1px solid #edf0f4; border-left: 3px solid transparent; transition: .2s ease; }
    .sc-thread:hover { background: #f8fafc; }
    .sc-thread.active { background: #eef4ff; border-left-color: #1e58b4; }
    .sc-thread.sc-new { background: #fff8e1; border-left-color: #f59f00; }
    .sc-thread.sc-new .sc-name, .sc-thread.sc-new .sc-last { font-weight: 700; color: #212529 !important; }
    .sc-group-title { padding: 8px 16px; background: #E6F1FD; color: #374151; font-size: 12px; font-weight: 600; border-bottom: 1px solid #dbe4f0; }
    .sc-msg { width: fit-content; max-width: 70%; padding: 10px 14px; border-radius: 10px; margin-bottom: 10px; white-space: pre-wrap; word-break: break-word; font-size: 14px; }
    .sc-partner { background: #fff; border: 1px solid #e5e7eb; margin-right: auto; }
    .sc-agent { background: #1e58b4; color: #fff; margin-left: auto; }
    .sc-note { background: #fff3cd; color: #664d03; border: 1px dashed #e0b84c; margin-left: auto; }
    .sc-system { color: #6c757d; font-size: 12px; text-align: center; margin: 0 auto 10px; }
    .sc-meta { font-size: 11px; opacity: .75; margin-bottom: 4px; }
    .sc-msg a { color: inherit; text-decoration: underline; }
    .sc-img { display: block; max-width: 220px; max-height: 180px; border-radius: 6px; margin-top: 6px; }
    .sc-composer { position: relative; padding: 14px 20px; border-top: 1px solid #e5e7eb; background: #fff; }
    .sc-canned { position: absolute; bottom: 100%; left: 20px; right: 20px; z-index: 5; max-height: 220px; overflow: auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12); }
    .sc-canned button { display: block; width: 100%; text-align: left; padding: 8px 12px; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; font-size: 13px; cursor: pointer; }
    .sc-canned button:hover { background: #E6F1FD; }
</style>
@endpush

@section('content')
<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('superadmin.support.index') }}">Support</a>
                <span>/</span>
                <span>Live Chats</span>
            </p>
        </div>
        <h2>Live Chats</h2>
    </div>
</div>

<div class="sc-wrap" id="scApp" data-feed="{{ route('superadmin.support.chats.feed') }}" data-base="{{ url('superadmin/support/chats') }}">
    <div class="common-table-card sc-panel">
        <div class="sc-panel-head">
            <h3>Live Chats</h3>
            <div class="form-group" style="min-width: 110px;">
                <select id="scStatus" style="padding: 6px 10px;">
                    <option value="open">Open</option>
                    <option value="closed">Closed</option>
                </select>
            </div>
        </div>
        <div class="sc-list" id="scThreads"></div>
    </div>

    <div class="common-table-card sc-panel">
        <div class="sc-panel-head" id="scHeader">
            <span style="color: #6b7280;">Select a chat</span>
        </div>
        <div class="sc-stream" id="scStream"></div>
        <div class="sc-composer" id="scComposer" hidden>
            <div class="sc-canned" id="scCanned" hidden></div>
            <div class="form-group">
                <textarea id="scInput" rows="2" placeholder="Type a reply... use / for canned replies (Enter to send, Shift+Enter for new line)"></textarea>
            </div>
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 10px;">
                <label class="module-name" for="scInternal" style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" id="scInternal">
                    <span>Internal note (agents only)</span>
                </label>
                <button type="button" class="submit-btn" id="scSend" style="padding: 8px 24px;">Send</button>
            </div>
        </div>
    </div>
</div>

<div class="credit-modal" id="scTransferModal" aria-hidden="true">
    <div class="credit-modal-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Transfer chat</h2>
        <form id="scTransferForm">
            <div class="form-group">
                <label>Agent</label>
                <select name="agent_id" id="scAgentSel"></select>
            </div>
            <div class="form-group" style="margin-top: 14px;">
                <label>or Department</label>
                <select name="team_id">
                    <option value="">-</option>
                    @foreach($teams as $team)
                        <option value="{{ $team->id }}">{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-top: 14px;">
                <label>Internal note <span>*</span></label>
                <textarea name="note" rows="3" required minlength="5"></textarea>
            </div>
            <div class="submit-wrap">
                <button type="submit" class="submit-btn">Transfer</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const $ = id => document.getElementById(id);
    const app = $('scApp'), base = app.dataset.base, canned = @json($canned);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const toast = (msg, ok = true) => window.alertify ? alertify[ok ? 'success' : 'error'](msg) : alert(msg);
    let chatId = null, lastCount = -1, agents = [];

    function openTransferModal() {
        const m = $('scTransferModal');
        if (m) {
            m.classList.add('active');
            m.setAttribute('aria-hidden', 'false');
        }
    }
    function closeTransferModal() {
        const m = $('scTransferModal');
        if (m) {
            m.classList.remove('active');
            m.setAttribute('aria-hidden', 'true');
        }
    }
    $('scTransferModal').addEventListener('click', e => {
        if (e.target === $('scTransferModal')) closeTransferModal();
    });

    // Unread tracking: last message id the agent has seen per chat (first visit marks everything as seen).
    const pageTitle = document.title;
    let firstVisit = !localStorage.getItem('scSeen');
    const seen = JSON.parse(localStorage.getItem('scSeen') || '{}');
    const markSeen = t => {
        if (t.last_message_id > (seen[t.id] || 0)) {
            seen[t.id] = t.last_message_id;
            localStorage.setItem('scSeen', JSON.stringify(seen));
        }
    };
    const isNew = t => t.last_sender === 'partner' && t.last_message_id > (seen[t.id] || 0);

    async function post(url, body) {
        const r = await fetch(url, {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'}, body: JSON.stringify(body)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.success) throw new Error(j.message || 'Request failed');
        return j;
    }

    async function load() {
        const r = await fetch(app.dataset.feed + '?' + new URLSearchParams({status: $('scStatus').value, chat_id: chatId || ''}), {headers: {Accept: 'application/json'}});
        if (!r.ok) return;
        const d = await r.json();
        agents = d.agents || [];
        renderThreads(d.threads || []);
        renderChat(d.selected);
    }

    function renderThreads(threads) {
        threads.forEach(t => { if (firstVisit || t.id === chatId) markSeen(t); });
        firstVisit = false;

        threads.sort((a, b) => isNew(b) - isNew(a));
        const groups = new Map();
        threads.forEach(t => {
            if (!groups.has(t.partner_id)) groups.set(t.partner_id, {name: t.partner_name, items: []});
            groups.get(t.partner_id).items.push(t);
        });

        const unread = threads.filter(isNew).length;
        document.title = (unread ? `(${unread}) ` : '') + pageTitle;

        $('scThreads').innerHTML = [...groups].map(([pid, g]) => `
            <div class="sc-group-title">${esc(g.name)} <span style="opacity:.7;">· Partner #${pid}</span></div>
            ${g.items.map(t => `
                <div class="sc-thread ${t.id === chatId ? 'active' : ''} ${isNew(t) ? 'sc-new' : ''}" data-id="${t.id}">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                        <span class="sc-name" style="font-weight:600;color:#111827;">${esc(t.user_name || 'Company thread')}${isNew(t) ? ' <span class="badge high">New</span>' : ''}</span>
                        <span class="sc-meta">${esc(t.updated_at)}</span>
                    </div>
                    <div class="sc-last" style="font-size:13px;color:#6b7280;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin:4px 0;">${esc(t.last_message || '-')}</div>
                    <span class="badge ${t.assigned_agent_id ? 'open-tab' : 'pending'}">${esc(t.agent_name || 'In queue')}</span>
                </div>`).join('')}`).join('') || '<p style="color:#6b7280;text-align:center;margin:24px 0;">No chats</p>';
    }

    function renderChat(sel) {
        $('scComposer').hidden = !sel || sel.chat.status !== 'open';
        if (!sel) {
            $('scHeader').innerHTML = '<span style="color:#6b7280;">Select a chat</span>';
            $('scStream').innerHTML = '';
            return;
        }
        const c = sel.chat;
        $('scHeader').innerHTML = `
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;width:100%;">
                <div style="margin-right:auto;">
                    <h3 style="margin:0 0 4px;">${esc(c.partner_name)}${c.user_name ? ' · ' + esc(c.user_name) : ''}</h3>
                    <div class="sc-meta" style="margin:0;">Partner ID: ${c.partner_id} · User ID: ${c.partner_user_id ?? '-'} · Status: <b>${esc(c.status)}</b> · Agent: ${esc(c.agent_name || 'Queue')} · Created: ${esc(c.created_at)} · Updated: ${esc(c.updated_at)}</div>
                </div>
                ${c.status === 'open' ? '<button type="button" class="chip active" data-act="transfer">Transfer</button><button type="button" class="reject-btn" data-act="close" style="border:0;cursor:pointer;">Close</button>' : ''}
            </div>`;
        if (sel.messages.length === lastCount) return;
        lastCount = sel.messages.length;
        $('scStream').innerHTML = sel.messages.map(m => {
            const cls = m.type === 'system' ? 'sc-system' : (m.is_internal ? 'sc-note' : (m.type === 'agent' ? 'sc-agent' : 'sc-partner'));
            const files = (m.attachments || []).map(a => /^image\//.test(a.mime)
                ? `<a href="${esc(a.url)}" target="_blank"><img src="${esc(a.url)}" alt="${esc(a.name)}" class="sc-img"></a>`
                : `<a href="${esc(a.url)}" target="_blank" style="display:block;">&#128206; ${esc(a.name)}</a>`).join('');
            return `<div class="sc-msg ${cls}"><div class="sc-meta">${esc(m.author)}${m.is_internal ? ' · Internal note' : ''} · ${esc(m.time)}</div>${esc(m.message)}${files}</div>`;
        }).join('');
        $('scStream').scrollTop = $('scStream').scrollHeight;
    }

    async function send() {
        const message = $('scInput').value.trim();
        if (!message || !chatId) return;
        try {
            await post(`${base}/${chatId}/send`, {message, is_internal: $('scInternal').checked});
            $('scInput').value = '';
            $('scInternal').checked = false;
            lastCount = -1;
            load();
        } catch (err) { toast(err.message, false); }
    }

    $('scThreads').addEventListener('click', e => {
        const t = e.target.closest('.sc-thread');
        if (!t) return;
        chatId = +t.dataset.id;
        lastCount = -1;
        load();
    });
    $('scStatus').addEventListener('change', () => { chatId = null; lastCount = -1; load(); });
    $('scSend').addEventListener('click', send);

    $('scHeader').addEventListener('click', async e => {
        const act = e.target.dataset.act;
        if (act === 'transfer') {
            $('scAgentSel').innerHTML = '<option value="">-</option>' + agents.map(a => `<option value="${a.id}">${esc(a.name)} - ${esc(a.label)}</option>`).join('');
            openTransferModal();
        } else if (act === 'close' && confirm('Close this chat?')) {
            try { toast((await post(`${base}/${chatId}/close`, {})).message); lastCount = -1; load(); } catch (err) { toast(err.message, false); }
        }
    });

    $('scTransferForm').addEventListener('submit', async e => {
        e.preventDefault();
        const f = Object.fromEntries(new FormData(e.target));
        if (!f.agent_id) delete f.agent_id;
        if (!f.team_id) delete f.team_id;
        if (!f.agent_id && !f.team_id) return toast('Choose an agent or a department.', false);
        try {
            toast((await post(`${base}/${chatId}/transfer`, f)).message);
            closeTransferModal();
            e.target.reset();
            lastCount = -1;
            load();
        } catch (err) { toast(err.message, false); }
    });

    // "/" canned replies: type /gre -> pick -> text is inserted.
    const box = $('scCanned');
    $('scInput').addEventListener('input', e => {
        const m = e.target.value.match(/^\/(\w*)$/);
        const keys = m ? Object.keys(canned).filter(k => k.startsWith(m[1].toLowerCase())) : [];
        box.hidden = !keys.length;
        box.innerHTML = keys.map(k => `<button type="button" data-key="${k}"><b>/${k}</b> - ${esc(canned[k])}</button>`).join('');
    });
    box.addEventListener('click', e => {
        const b = e.target.closest('[data-key]');
        if (!b) return;
        $('scInput').value = canned[b.dataset.key];
        box.hidden = true;
        $('scInput').focus();
    });
    $('scInput').addEventListener('keydown', e => {
        if (e.key !== 'Enter' || e.shiftKey) return;
        e.preventDefault();
        const first = box.hidden ? null : box.querySelector('[data-key]');
        first ? first.click() : send();
    });

    load();
    setInterval(() => { if (!document.hidden) load(); }, 5000);
})();
</script>
@endpush
