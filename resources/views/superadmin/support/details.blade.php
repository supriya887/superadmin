@extends('superadmin.layouts.app')

@push('styles')
<link href="{{ asset('superadmin/css/support-details.css') }}?v={{ filemtime(public_path('superadmin/css/support-details.css')) }}" rel="stylesheet" type="text/css" />
<style>
    .st-layout-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 20px; align-items: start; }
    @media (max-width: 991px) { .st-layout-grid { grid-template-columns: 1fr; } }
    .st-stack > .st-card + .st-card { margin-top: 20px; }
    .st-side-body { padding: 0 20px 20px; }
    .st-quick-table { width: 100%; border-collapse: collapse; }
    .st-quick-table td:last-child { text-align: right; font-weight: 600; color: #1f2937; }
</style>
@endpush
@php
    $displayStatus = $currentStatus ?? ($ticket->status ?? 'Open');
    $priorityLabel = ucfirst((string) ($ticket->priority ?? 'Normal'));

    $companyName = $customer?->company_name
        ?: $customer?->name
        ?: $partner?->company_name
        ?: $partner?->name
        ?: ($ticket->requester ?? '-');

    $ticketDescription = '';
    if (!empty($ticket->description) && trim((string) $ticket->description) !== '') {
        $ticketDescription = $ticket->description;
    } elseif (isset($ticket->activities)) {
        $createdActivity = $ticket->activities->firstWhere('type', 'created');
        if ($createdActivity && !empty($createdActivity->message)) {
            $ticketDescription = $createdActivity->message;
        }
    }

    $tagsArr = [];
    if (is_array($ticket->tags ?? null)) {
        $tagsArr = array_values(array_filter(array_map('trim', $ticket->tags)));
    } elseif (is_string($ticket->tags ?? null) && $ticket->tags !== '') {
        $tagsArr = array_values(array_filter(array_map('trim', explode(',', $ticket->tags))));
    }

    $ccList = [];
    if (is_array($ticket->cc_emails ?? null)) {
        $ccList = array_values(array_filter($ticket->cc_emails));
    } elseif (is_string($ticket->cc_emails ?? null) && $ticket->cc_emails !== '') {
        $decoded = json_decode($ticket->cc_emails, true);
        $ccList = is_array($decoded) ? array_values(array_filter($decoded)) : [];
    }

    $allActivities = $ticket->activities ?? collect();
    $conversation = $allActivities->filter(function ($a) {
        $type = strtolower((string) ($a->type ?? ''));
        return in_array($type, ['created', 'reply', 'internal_note', 'comment', 'reopened', 'system'], true);
    })->values();
    $statusActivities = $allActivities->filter(function ($a) {
        $type = strtolower((string) ($a->type ?? ''));
        return in_array($type, ['status_change', 'closed', 'resolved', 'reopened', 'assignment'], true);
    })->values();

    $filesByActivity = ($ticket->attachments ?? collect())->groupBy(fn ($f) => (int) ($f->activity_id ?? 0));

    $statusBadgeClass = match (strtolower($displayStatus)) {
        'open' => 'st-badge-open',
        'in progress' => 'st-badge-progress',
        'waiting for customer' => 'st-badge-waiting',
        'resolved' => 'st-badge-resolved',
        'closed' => 'st-badge-closed',
        'reopened' => 'st-badge-reopened',
        'escalated' => 'st-badge-priority-high',
        'pending assignment' => 'st-badge-pending',
        default => 'st-badge-pending',
    };

    $priorityBadgeClass = match (strtolower($priorityLabel)) {
        'urgent', 'high' => 'st-badge-priority-high',
        'medium' => 'st-badge-priority-med',
        'low', 'normal' => 'st-badge-priority-low',
        default => 'st-badge-priority-med',
    };

    // Agent presence (Active Now / Last active / Inactive)
    $agentPresence = $agentPresence ?? [];
    $assignedAgentId = (int) ($ticket->assigned_to ?? 0);
    $assignedPresence = $assignedAgentId > 0 ? ($agentPresence[$assignedAgentId] ?? null) : null;
    $canManageAllAgents = (bool) ($canManageAllAgents ?? false);
    $sessionUserId = (int) ($sessionUserId ?? 0);
    $presenceColumnsReady = (bool) ($presenceColumnsReady ?? false);

    $reopenCount = $allActivities->where('type', 'reopened')->count();
    $closedAt = $ticket->closed_at ?? $ticket->resolved_at ?? $ticket->status_changed_at ?? $ticket->updated_at;
    $canReopen = in_array($displayStatus, ['Closed', 'Resolved'], true)
        && $reopenCount < 2
        && $closedAt
        && now()->lessThanOrEqualTo(\Carbon\Carbon::parse($closedAt)->addHours(72));
@endphp

@section('content')
<div class="st-details">

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('superadmin.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('superadmin.support.index') }}">Tickets</a>
                    <span>/</span>
                    <span>Ticket Details</span>
                </p>
            </div>
            <h2>Ticket #{{ $ticket->ticket_no ?? $ticket->id }}</h2>
        </div>

        <div class="back">
            @if($displayStatus !== 'Closed')
                <form method="POST" action="{{ route('superadmin.support.close', $ticket->id) }}" style="display:inline;"
                      onsubmit="return confirm('Close this ticket?')">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="reject-btn" style="border: 0; cursor: pointer; padding: 9px 18px; border-radius: 999px;">Close</button>
                </form>
            @endif
            @if($canReopen)
                <form method="POST" action="{{ route('superadmin.support.activity', $ticket->id) }}" style="display:inline;"
                      onsubmit="return confirm('Reopen this ticket?')">
                    @csrf
                    <input type="hidden" name="status" value="Reopened">
                    <button type="submit" class="chip">Reopen</button>
                </form>
            @endif
            <a href="{{ route('superadmin.support.edit', $ticket->id) }}" class="add-credit-btn">
                <i data-lucide="square-pen"></i>
                Edit
            </a>
            <a href="{{ route('superadmin.support.index') }}" class="back-btn">
                <i data-lucide="arrow-left"></i>
                <span>Back to Tickets</span>
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="common-table-card" style="margin-bottom: 16px; background: #dcfce7; border-color: #86efac;">
            <p style="margin: 0; color: #166534; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="circle-check"></i> {{ session('success') }}
            </p>
        </div>
    @endif
    @if(session('error'))
        <div class="common-table-card" style="margin-bottom: 16px; background: #fee2e2; border-color: #fca5a5;">
            <p style="margin: 0; color: #991b1b; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="alert-circle"></i> {{ session('error') }}
            </p>
        </div>
    @endif
    @if(!empty($assignmentToast['message']))
        <div class="common-table-card" id="stAssignToast" style="margin-bottom: 16px; background: #E6F1FD; border-color: #BCDAF9;">
            <p style="margin: 0; color: #0355AC; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="bell"></i> {{ $assignmentToast['message'] }}
            </p>
        </div>
    @endif

    <div class="st-layout-grid">
        {{-- Main --}}
        <div class="st-stack">
            <div class="st-card">
                <div class="st-card-head" style="display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span class="st-ticket-no">#{{ $ticket->ticket_no ?? $ticket->id }}</span>
                        <h4 class="st-subject" style="margin: 0;">{{ $ticket->subject ?? 'No Subject' }}</h4>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <span class="st-pill {{ $priorityBadgeClass }}">{{ $priorityLabel }}</span>
                        <span class="st-pill {{ $statusBadgeClass }}">{{ $displayStatus }}</span>
                    </div>
                </div>

                <div class="st-info-grid">
                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-purple"><i data-lucide="building-2"></i></span>
                        <div>
                            <div class="st-info-label">Company Name</div>
                            <div class="st-info-value">{{ $companyName }}</div>
                        </div>
                    </div>
                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-blue"><i data-lucide="globe"></i></span>
                        <div>
                            <div class="st-info-label">Domain</div>
                            <div class="st-info-value">{{ $ticket->domain ?: '-' }}</div>
                        </div>
                    </div>
                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-indigo"><i data-lucide="layout-grid"></i></span>
                        <div>
                            <div class="st-info-label">Service</div>
                            <div class="st-info-value">{{ $ticket->service ?: '-' }}</div>
                        </div>
                    </div>

                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-red"><i data-lucide="flag"></i></span>
                        <div>
                            <div class="st-info-label">Priority</div>
                            <div class="st-info-value">
                                <span class="st-pill {{ $priorityBadgeClass }} st-pill-sm">{{ $priorityLabel }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-amber"><i data-lucide="clock-3"></i></span>
                        <div>
                            <div class="st-info-label">Status</div>
                            <div class="st-info-value">
                                <span class="st-pill {{ $statusBadgeClass }} st-pill-sm">{{ $displayStatus }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-teal"><i data-lucide="calendar"></i></span>
                        <div>
                            <div class="st-info-label">Created On</div>
                            <div class="st-info-value">
                                {{ $ticket->created_at ? $ticket->created_at->format('d M, Y h:i A') : '-' }}
                            </div>
                        </div>
                    </div>

                    <div class="st-info-item">
                        <span class="st-info-icon st-icon-cyan"><i data-lucide="mail"></i></span>
                        <div>
                            <div class="st-info-label">Emails in Cc</div>
                            <div class="st-info-value">
                                @if(count($ccList))
                                    {{ implode(', ', $ccList) }}
                                @else
                                    —
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="st-info-item st-info-span-3">
                        <span class="st-info-icon st-icon-sky"><i data-lucide="tags"></i></span>
                        <div>
                            <div class="st-info-label">Tags</div>
                            <div class="st-info-value" style="display: flex; flex-wrap: wrap; gap: 6px;">
                                @forelse($tagsArr as $tag)
                                    <span class="st-tag">{{ $tag }}</span>
                                @empty
                                    <span style="color: #6b7280;">No tags</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                @if(($ticket->attachments ?? collect())->count() > 0)
                    <div style="padding: 0 20px 18px;">
                        <div class="st-info-label" style="margin-bottom: 8px;"><i data-lucide="paperclip" style="width:14px;height:14px;"></i> Attachments</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                            @foreach($ticket->attachments as $attachment)
                                <a href="{{ route('superadmin.support.attachment.download', $attachment->id) }}"
                                   class="st-attach-chip">
                                    <i data-lucide="file" style="width:14px;height:14px;"></i>
                                    {{ $attachment->filename ?? $attachment->original_name ?? 'File' }}
                                    <small>({{ round(($attachment->file_size ?? 0) / 1024, 1) }} KB)</small>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- Activity --}}
            <div class="st-card">
                <div class="st-section-title" style="display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="history" style="width:18px;height:18px;"></i> Activity
                </div>
                <div class="st-activity">
                    @forelse($statusActivities as $activity)
                        @php
                            $eventType = $activity->type ?? 'status_change';
                            $activityTitle = match ($eventType) {
                                'status_change' => 'Status Changed',
                                'closed' => 'Ticket Closed',
                                'resolved' => 'Ticket Resolved',
                                'reopened' => 'Ticket Reopened',
                                default => 'Status Changed',
                            };
                            $author = $activity->author_name
                                ?? (match (strtolower((string) ($activity->user_type ?? ''))) {
                                    'superadmin', 'admin', 'agent' => 'Support Team',
                                    'partner' => ($partner?->name ?? 'Partner'),
                                    default => ucfirst((string) ($activity->user_type ?? 'System')),
                                });
                            $initial = strtoupper(mb_substr($author, 0, 1, 'UTF-8'));
                            $when = $activity->created_at
                                ? \Carbon\Carbon::parse($activity->created_at)->format('d M, Y h:i A')
                                : '-';
                            $isInternal = !empty($activity->is_internal) || $eventType === 'internal_note';
                            $dotClass = match ($eventType) {
                                'created' => 'st-dot-green',
                                'reply' => 'st-dot-blue',
                                'status_change', 'resolved' => 'st-dot-amber',
                                'closed' => 'st-dot-red',
                                'internal_note' => 'st-dot-purple',
                                default => 'st-dot-gray',
                            };
                        @endphp
                        <div class="st-activity-item">
                            <div class="st-activity-rail">
                                <span class="st-dot {{ $dotClass }}">{{ $initial }}</span>
                            </div>
                            <div class="st-activity-body">
                                <div style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                    <strong>
                                        {{ $activityTitle }}
                                        @if($isInternal)
                                            <span class="st-pill st-badge-internal st-pill-sm">Internal</span>
                                        @endif
                                    </strong>
                                    <small style="color: #6b7280;">{{ $when }}</small>
                                </div>
                                @if(!empty($activity->message))
                                    <p style="margin: 4px 0; color: #6b7280; font-size: 13px;">{{ $activity->message }}</p>
                                @endif
                                <small style="color: #0355AC;">By {{ $author }}</small>
                            </div>
                        </div>
                    @empty
                        <p style="color: #6b7280; margin: 0;">No status changes yet.</p>
                    @endforelse
                </div>
            </div>

            {{-- Conversation --}}
            @php $lastConvId = $conversation->isNotEmpty() ? (int) $conversation->last()->id : 0; @endphp
            <div class="st-card" id="stConversation"
                 data-ticket="{{ $ticket->id }}"
                 data-poll="{{ route('superadmin.support.conversation', $ticket->id) }}"
                 data-last="{{ $lastConvId }}">
                <div class="st-section-title" style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="display: flex; align-items: center; gap: 8px;"><i data-lucide="messages-square" style="width:18px;height:18px;"></i> Conversation Thread</span>
                    <span class="st-msg-count"><span id="stMsgCount">{{ $conversation->count() }}</span> Messages</span>
                </div>

                <div class="st-thread" id="stThread">
                    @forelse($conversation as $msg)
                        @php
                            $userType = strtolower((string) ($msg->user_type ?? ''));
                            $msgRole = in_array($userType, ['superadmin', 'admin', 'agent'], true)
                                ? 'staff'
                                : ($userType === 'system' ? 'system' : 'partner');
                            $isInternalMsg = !empty($msg->is_internal) || ($msg->type ?? '') === 'internal_note';
                            $msgAuthor = $msg->author_name ?: match ($msgRole) {
                                'staff' => 'Support Team',
                                'system' => 'System',
                                default => $partner?->name ?? $ticket->requester ?? 'Partner',
                            };
                            $msgWhen = $msg->created_at
                                ? \Carbon\Carbon::parse($msg->created_at)->format('d M, h:i A')
                                : '';
                            $roleLabel = $isInternalMsg ? 'Internal' : ['staff' => 'Support', 'system' => 'System', 'partner' => 'Partner'][$msgRole];
                            $roleIcon = ['staff' => 'headset', 'system' => 'bot', 'partner' => 'user'][$msgRole];
                            $msgAuthorId = $msgRole === 'staff' ? (int) ($msg->user_id ?? 0) : 0;
                            $msgPresence = $msgAuthorId > 0 ? ($agentPresence[$msgAuthorId] ?? null) : null;
                        @endphp
                        <div class="st-msg st-msg-{{ $msgRole }} {{ $isInternalMsg ? 'st-msg-internal' : '' }}" data-id="{{ $msg->id }}">
                            <div class="st-avatar-wrap" @if($msgPresence) data-presence-id="{{ $msgAuthorId }}" @endif>
                                <div class="st-avatar st-avatar-{{ $msgRole }}"><i data-lucide="{{ $roleIcon }}" style="width:16px;height:16px;"></i></div>
                                @if($msgPresence)
                                    <span class="st-presence-dot st-presence-sm st-presence-{{ $msgPresence['state'] }}" title="{{ $msgPresence['label'] }}"></span>
                                @endif
                            </div>
                            <div class="st-msg-content">
                                <div class="st-msg-meta">
                                    <strong>{{ $msgAuthor }}</strong>
                                    <span class="st-role st-role-{{ $isInternalMsg ? 'internal' : $msgRole }}">{{ $roleLabel }}</span>
                                    <small>{{ $msgWhen }}</small>
                                </div>
                                @if(trim((string) ($msg->message ?? '')) !== '')
                                    <div class="st-bubble">{!! nl2br(e($msg->message)) !!}</div>
                                @endif
                                @php $msgFiles = $filesByActivity->get((int) $msg->id, collect()); @endphp
                                @if($msgFiles->count())
                                    <div class="st-msg-files">
                                        @foreach($msgFiles as $file)
                                            <a class="st-attach-chip" href="{{ route('superadmin.support.attachment.download', $file->id) }}">
                                                <i data-lucide="paperclip" style="width:14px;height:14px;"></i> {{ $file->filename ?? 'File' }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="st-empty" style="color: #6b7280; padding: 0 8px;">No conversation messages yet.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('superadmin.support.activity', $ticket->id) }}"
                      enctype="multipart/form-data" class="st-composer" id="stComposer">
                    @csrf
                    <label class="st-composer-attach" title="Attach files">
                        <i data-lucide="paperclip" style="width:16px;height:16px;"></i>
                        <input type="file" name="attachments[]" id="stFiles" multiple hidden
                               accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip">
                    </label>
                    <span class="st-file-hint" id="stFileHint"></span>
                    <input type="text" name="message" class="st-composer-input" style="flex:1;outline:none;"
                           placeholder="Type a message..." autocomplete="off">
                    <button type="submit" class="st-composer-send" title="Send">
                        <i data-lucide="send" style="width:16px;height:16px;"></i>
                    </button>
                </form>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="st-stack">
            <div class="st-card">
                <div class="st-section-title" style="display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="user-check" style="width:18px;height:18px;"></i> Assign / Reassign Agent
                </div>
                <div class="st-side-body">
                    <form method="POST" action="{{ route('superadmin.support.assign', $ticket->id) }}">
                        @csrf
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label>Current Agent</label>
                            @if($assignedPresence)
                                <div class="st-agent-row" data-presence-id="{{ $assignedAgentId }}">
                                    <span class="st-presence-dot st-presence-{{ $assignedPresence['state'] }}"
                                          title="{{ $assignedPresence['label'] }}"></span>
                                    <div class="min-w-0">
                                        <div style="font-weight: 600; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                            {{ $assignedAgentName }}
                                            <span class="st-pill st-pill-sm st-badge-inactive js-inactive-badge {{ $assignedPresence['state'] === 'inactive' ? '' : 'd-none' }}" style="{{ $assignedPresence['state'] === 'inactive' ? '' : 'display:none;' }}">Inactive</span>
                                        </div>
                                        <small class="js-presence-label" style="color: #6b7280;">{{ $assignedPresence['label'] }}</small>
                                    </div>
                                </div>
                            @else
                                <div style="font-weight: 600;">{{ $assignedAgentName ?: 'Unassigned' }}</div>
                            @endif
                        </div>

                        @if(!empty($ticket->first_response_due_at) && empty($ticket->first_response_at))
                            <div style="margin-bottom: 12px; font-size: 13px; color: {{ !empty($ticket->is_escalated) ? '#dc2626' : '#6b7280' }};">
                                First response due:
                                {{ \Carbon\Carbon::parse($ticket->first_response_due_at)->format('d M Y, g:i A') }}
                                @if(!empty($ticket->is_escalated))
                                    <span class="badge high">Escalated</span>
                                @endif
                            </div>
                        @endif

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label>Assign To</label>
                            <select name="assigned_to" required>
                                <option value="" disabled @selected(empty($ticket->assigned_to))>— Select agent —</option>
                                @foreach(($agents ?? []) as $agent)
                                    @php $p = $agentPresence[(int) $agent->id] ?? null; @endphp
                                    <option value="{{ $agent->id }}"
                                            data-presence-option="{{ $agent->id }}"
                                            data-name="{{ $agent->user_name }}"
                                            @selected($assignedAgentId === (int) $agent->id)>
                                        {{ $agent->user_name }}{{ $p ? ' — ' . $p['label'] : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @if(($agents ?? collect())->isEmpty())
                                <small class="text-danger">No support agents found (admin_user_creation.role = {{ config('services.support.agent_role_id', 3) }}).</small>
                            @endif
                        </div>

                        <button type="submit" class="submit-btn" style="width: 100%; padding: 10px 20px;">
                            Assign Agent
                        </button>
                    </form>
                </div>
            </div>

            {{-- Agent Availability: presence + manual Active/Inactive toggle --}}
            <div class="st-card" id="stAgentPanel"
                 data-presence-url="{{ route('superadmin.support.agents.presence') }}"
                 data-status-url="{{ url('superadmin/support/agents/__ID__/status') }}"
                 data-can-manage-all="{{ $canManageAllAgents ? '1' : '0' }}"
                 data-current-user="{{ $sessionUserId }}"
                 data-columns-ready="{{ $presenceColumnsReady ? '1' : '0' }}">
                <div class="st-section-title" style="display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="users" style="width:18px;height:18px;"></i> Users Availability
                </div>
                <div class="st-side-body">
                    @unless($presenceColumnsReady)
                        <div style="padding: 8px 12px; border-radius: 8px; background: #fef3c7; color: #92400e; font-size: 12px; margin-bottom: 10px;">
                            Availability columns are missing on <code>admin_user_creation</code>. Run the ALTER query to enable the toggle.
                        </div>
                    @endunless
                    <ul class="st-agent-list" style="list-style: none; padding: 0; margin: 0;">
                        @forelse(($agents ?? []) as $agent)
                            @php
                                $p = $agentPresence[(int) $agent->id] ?? null;
                                $canToggle = $presenceColumnsReady && ($canManageAllAgents || $sessionUserId === (int) $agent->id);
                            @endphp
                            @continue(!$p)
                            <li class="st-agent-item" data-presence-id="{{ $agent->id }}">
                                <span class="st-presence-dot st-presence-{{ $p['state'] }}" title="{{ $p['label'] }}"></span>
                                <div class="min-w-0" style="flex: 1;">
                                    <div style="font-weight: 600; display: flex; align-items: center; gap: 6px;">
                                        {{ $p['name'] }}
                                        @if($sessionUserId === (int) $agent->id)
                                            <span class="st-role st-role-staff">You</span>
                                        @endif
                                        <span class="st-pill st-pill-sm st-badge-inactive js-inactive-badge" style="{{ $p['state'] === 'inactive' ? '' : 'display:none;' }}">Inactive</span>
                                    </div>
                                    <small class="js-presence-label" style="color: #6b7280;">{{ $p['label'] }}</small>
                                </div>
                            </li>
                        @empty
                            <li style="color: #6b7280; font-size: 13px;">No support agents found.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="st-card">
                <div class="st-section-title" style="display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="refresh-cw" style="width:18px;height:18px;"></i> Update Status
                </div>
                <div class="st-side-body">
                    <form method="POST" action="{{ route('superadmin.support.activity', $ticket->id) }}" id="statusForm">
                        @csrf
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label>Current Status</label>
                            <div>
                                <span class="st-pill {{ $statusBadgeClass }}">{{ $displayStatus }}</span>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 14px;">
                            <label>Change To</label>
                            <select name="status" required>
                                <option value="" disabled selected>— Select status —</option>
                                @foreach(($allowedNextStatuses ?? []) as $s)
                                    <option value="{{ $s }}" @selected(old('status') === $s)>{{ $s }}</option>
                                @endforeach
                            </select>
                            @if(empty($allowedNextStatuses))
                                <small style="color: #6b7280;">No further status transitions available.</small>
                            @endif
                        </div>

                        <button type="submit" class="submit-btn" style="width: 100%; padding: 10px 20px;" @disabled(empty($allowedNextStatuses))>
                            Update Status
                        </button>
                    </form>
                </div>
            </div>

            <div class="st-card">
                <div class="st-section-title" style="display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="info" style="width:18px;height:18px;"></i> Quick Info
                </div>
                <div class="st-side-body">
                    <table class="st-quick-table">
                        <tr>
                            <td>Ticket ID</td>
                            <td>{{ $ticket->id }}</td>
                        </tr>
                        <tr>
                            <td>Ticket No</td>
                            <td>{{ $ticket->ticket_no ?? '-' }}</td>
                        </tr>
                        <tr>
                            <td>Created</td>
                            <td>{{ $ticket->created_at ? $ticket->created_at->format('d M Y') : '-' }}</td>
                        </tr>
                        <tr>
                            <td>Total Activities</td>
                            <td>{{ $allActivities->count() }}</td>
                        </tr>
                        <tr>
                            <td>Attachments</td>
                            <td>{{ ($ticket->attachments ?? collect())->count() }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var box = document.getElementById('stConversation');
    if (!box) return;
    var thread = document.getElementById('stThread');
    var form = document.getElementById('stComposer');
    var countEl = document.getElementById('stMsgCount');
    var fileInput = document.getElementById('stFiles');
    var fileHint = document.getElementById('stFileHint');
    var lastId = parseInt(box.dataset.last || '0', 10);
    var pollUrl = box.dataset.poll;
    var sending = false;

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
        });
    }

    function filesHtml(files) {
        if (!files || !files.length) return '';
        return '<div class="st-msg-files">' + files.map(function (f) {
            return '<a class="st-attach-chip" href="' + esc(f.url) + '" target="_blank" rel="noopener">'
                + '<i data-lucide="paperclip" style="width:14px;height:14px;"></i> ' + esc(f.filename || 'File') + '</a>';
        }).join('') + '</div>';
    }

    var ROLE = {
        staff:   { label: 'Support', icon: 'headset', name: 'Support Team' },
        partner: { label: 'Partner', icon: 'user',    name: 'Partner' },
        system:  { label: 'System',  icon: 'bot',     name: 'System' }
    };

    function render(m) {
        var role = ROLE[m.role] ? m.role : (m.is_staff ? 'staff' : 'partner');
        var r = ROLE[role];
        var name = m.author || r.name;
        var body = m.message
            ? '<div class="st-bubble">' + esc(m.message).replace(/\n/g, '<br>') + '</div>'
            : '';
        var authorId = role === 'staff' && m.author_id ? parseInt(m.author_id, 10) : 0;
        var avatar = '<div class="st-avatar-wrap"' + (authorId ? ' data-presence-id="' + authorId + '"' : '') + '>'
            + '<div class="st-avatar st-avatar-' + role + '"><i data-lucide="' + r.icon + '" style="width:16px;height:16px;"></i></div>'
            + (authorId ? '<span class="st-presence-dot st-presence-sm st-presence-offline"></span>' : '')
            + '</div>';
        if (authorId && window.stPresence) window.stPresence.refreshSoon();
        return '<div class="st-msg st-msg-' + role + (m.is_internal ? ' st-msg-internal' : '') + '" data-id="' + m.id + '">'
            + avatar
            + '<div class="st-msg-content"><div class="st-msg-meta">'
            + '<strong>' + esc(name) + '</strong>'
            + '<span class="st-role st-role-' + (m.is_internal ? 'internal' : role) + '">' + (m.is_internal ? 'Internal' : r.label) + '</span>'
            + '<small>' + esc(m.time || '') + '</small></div>'
            + body + filesHtml(m.attachments) + '</div></div>';
    }

    function append(list) {
        if (!list || !list.length) return;
        var empty = thread.querySelector('.st-empty');
        if (empty) empty.remove();
        list.forEach(function (m) {
            if (thread.querySelector('[data-id="' + m.id + '"]')) return;
            thread.insertAdjacentHTML('beforeend', render(m));
            lastId = Math.max(lastId, parseInt(m.id, 10));
        });
        box.dataset.last = String(lastId);
        countEl.textContent = thread.querySelectorAll('.st-msg').length;
        thread.scrollTop = thread.scrollHeight;
        if (window.lucide) lucide.createIcons();
    }

    function poll() {
        fetch(pollUrl + '?after_id=' + lastId, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (res.success) append(res.messages || []); })
        .catch(function () {});
    }

    fileInput.addEventListener('change', function () {
        var n = this.files ? this.files.length : 0;
        fileHint.textContent = n ? (n + ' file' + (n > 1 ? 's' : '')) : '';
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (sending) return;
        var input = form.querySelector('[name="message"]');
        var hasText = String(input.value || '').trim() !== '';
        var hasFiles = fileInput.files && fileInput.files.length > 0;
        if (!hasText && !hasFiles) return;
        sending = true;
        form.querySelector('.st-composer-send').disabled = true;
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
            if (!res.j.success) {
                var msg = res.j.message || 'Failed';
                if (res.j.errors) {
                    var first = Object.values(res.j.errors)[0];
                    msg = Array.isArray(first) ? first[0] : msg;
                }
                throw new Error(msg);
            }
            input.value = '';
            fileInput.value = '';
            fileHint.textContent = '';
            if (res.j.message_row) append([res.j.message_row]);
            else poll();
        })
        .catch(function (err) {
            if (typeof alertify !== 'undefined') alertify.error(err.message || 'Send failed');
            else alert(err.message || 'Send failed');
        })
        .finally(function () {
            sending = false;
            form.querySelector('.st-composer-send').disabled = false;
            input.focus();
        });
    });

    setInterval(poll, 5000);
})();

(function () {
    var panel = document.getElementById('stAgentPanel');
    if (!panel) return;

    var presenceUrl = panel.dataset.presenceUrl;
    var statusUrl = panel.dataset.statusUrl;
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var POLL_MS = 30000;
    var STATES = ['online', 'offline', 'away', 'inactive'];
    var soonTimer = null;

    function notify(type, msg) {
        if (typeof alertify !== 'undefined') alertify[type](msg);
        else if (type === 'error') alert(msg);
    }

    function visibleIds() {
        var ids = {};
        document.querySelectorAll('[data-presence-id]').forEach(function (el) {
            ids[el.dataset.presenceId] = 1;
        });
        return Object.keys(ids).join(',');
    }

    function apply(agent) {
        var id = String(agent.id);
        document.querySelectorAll('[data-presence-id="' + id + '"]').forEach(function (el) {
            var dot = el.querySelector('.st-presence-dot');
            if (dot) {
                STATES.forEach(function (s) { dot.classList.remove('st-presence-' + s); });
                dot.classList.add('st-presence-' + agent.state);
                dot.title = agent.label;
            }
            var label = el.querySelector('.js-presence-label');
            if (label) label.textContent = agent.label;
            var badge = el.querySelector('.js-inactive-badge');
            if (badge) badge.style.display = agent.state === 'inactive' ? '' : 'none';
            var toggle = el.querySelector('.js-agent-toggle');
            if (toggle && !toggle.dataset.busy) toggle.checked = !!agent.is_active;
        });
        document.querySelectorAll('[data-presence-option="' + id + '"]').forEach(function (opt) {
            opt.textContent = (opt.dataset.name || agent.name) + ' — ' + agent.label;
        });
    }

    function refresh() {
        if (document.hidden) return;
        fetch(presenceUrl + '?ids=' + encodeURIComponent(visibleIds()), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function (res) {
            if (res.success) (res.agents || []).forEach(apply);
        })
        .catch(function () {});
    }

    function refreshSoon() {
        clearTimeout(soonTimer);
        soonTimer = setTimeout(refresh, 800);
    }

    panel.addEventListener('change', function (e) {
        var toggle = e.target;
        if (!toggle.classList.contains('js-agent-toggle')) return;

        var body = new FormData();
        body.append('status', toggle.checked ? 'active' : 'inactive');
        toggle.dataset.busy = '1';
        toggle.disabled = true;

        fetch(statusUrl.replace('__ID__', toggle.dataset.agentId), {
            method: 'POST',
            body: body,
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
            if (!res.ok || !res.j.success) throw new Error(res.j.message || 'Status update failed');
            apply(res.j.agent);
            notify('success', res.j.message);
        })
        .catch(function (err) {
            toggle.checked = !toggle.checked;
            notify('error', err.message || 'Status update failed');
        })
        .finally(function () {
            delete toggle.dataset.busy;
            toggle.disabled = false;
        });
    });

    window.stPresence = { refresh: refresh, refreshSoon: refreshSoon };
    setInterval(refresh, POLL_MS);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) refresh();
    });
})();
</script>
@endpush
