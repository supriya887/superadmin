@extends('superadmin.layouts.crm')

@section('content')
<main class="content">
    @php
    $company = $lead->company_name ?: $lead->name ?: 'Lead';
    $initial = strtoupper(substr($company, 0, 1));
    $shareMeetingLink = '';
    if (!empty($lead->meeting_link) && strtolower(trim((string) ($lead->follow_up_type ?? ''))) === 'meeting') {
    $shareMeetingLink = (string) $lead->meeting_link;
    } else {
    foreach ($followups as $fuRow) {
    if (!empty($fuRow->meeting_link) && strtolower(trim((string) ($fuRow->follow_up_type ?? ''))) === 'meeting') {
    $shareMeetingLink = (string) $fuRow->meeting_link;
    break;
    }
    }
    }
    $meetingShared = !empty($lead->meeting_shared_at);
    $meetingSharedAt = $meetingShared
    ? \Carbon\Carbon::parse($lead->meeting_shared_at)->format('d M Y, g:i A')
    : null;
    $meetingSharedEmails = collect($lead->meeting_shared_emails ?? [])
    ->map(fn ($e) => strtolower(trim((string) $e)))
    ->filter()
    ->unique()
    ->values();
    $meetingSharedRecipients = $meetingSharedEmails->map(function ($email) use ($lead) {
    $name = null;
    if ($email === strtolower(trim((string) $lead->email))) {
    $name = trim((string) ($lead->name ?? '')) ?: null;
    }
    return ['email' => $email, 'name' => $name];
    });
    $legacySharedId = null;
    $hasRowShare = $followups->contains(fn ($row) => !empty($row->meeting_shared_at));
    $legacySharedLink = trim((string) ($lead->meeting_link ?? '')) ?: $shareMeetingLink;
    if ($meetingShared && !$hasRowShare && $legacySharedLink !== '') {
    $legacyRow = $followups->first(function ($row) use ($legacySharedLink) {
    return strtolower(trim((string) ($row->follow_up_type ?? ''))) === 'meeting'
    && trim((string) ($row->meeting_link ?? '')) === $legacySharedLink;
    });
    $legacySharedId = $legacyRow->id ?? null;
    }
    @endphp

    <div class="page-header">
        <div>
            <div class="breadcrumb welcome-text">
                <p>
                    <a href="{{ route('crm.dashboard') }}">Dashboard</a>
                    <span>/</span>
                    <a href="{{ route('crm.followups') }}">Follow-Ups</a>
                </p>
            </div>
            <h2>Follow-Up Detail</h2>
        </div>
        <div class="crm-actions" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <a href="{{ route('crm.followups') }}" class="back-btn">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 12H5" />
                    <path d="M12 19l-7-7 7-7" />
                </svg>
                <span>Back</span>
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="followup-detail">
        <section class="common-table-section">
            <div class="common-table-card p-16">
                <div class="card-header">
                    <h3>{{ $company }}</h3>
                    <a href="{{ route('crm.leads.show', $lead) }}" class="add-credit-btn">View Lead</a>
                </div>
                <div class="followup-lead-meta">
                    <p>{{ $lead->name }}@if($lead->designation) — {{ $lead->designation }}@endif</p>
                    <p>{{ $lead->email }} @if($lead->mobile)· {{ $lead->mobile }}@endif</p>
                    <p>
                        Status: <strong>{{ $lead->lead_status ?: 'New' }}</strong>
                        · Assigned: <strong>{{ $lead->assigned_to ?: 'Unassigned' }}</strong>
                    </p>
                    @if($lead->follow_up_date)
                    <p>Next follow-up: <strong>{{ $lead->follow_up_date->format('d M Y, g:i A') }}</strong></p>
                    @endif
                </div>

                <style>
                    .fu-meeting-share-card {
                        margin-top: 14px;
                        padding: 16px;
                        border: 1px solid #e2e8f0;
                        border-radius: 12px;
                        background: #f8fafc;
                    }

                    .fu-meeting-share-card.is-shared {
                        border-color: #bbf7d0;
                        background: #f0fdf4;
                    }

                    .fu-meeting-share-card.is-pending {
                        border-color: #fdba74;
                        background: #fff7ed;
                    }

                    .fu-meeting-share-top {
                        display: flex;
                        align-items: flex-start;
                        justify-content: space-between;
                        gap: 16px;
                    }

                    .fu-meeting-share-main {
                        flex: 1 1 auto;
                        min-width: 0;
                    }

                    .fu-meeting-share-actions {
                        flex: 0 0 auto;
                    }

                    .fu-meeting-share-label {
                        display: flex;
                        align-items: center;
                        gap: 8px;
                        margin-bottom: 8px;
                        font-size: 12px;
                        font-weight: 600;
                        color: #64748b;
                        text-transform: uppercase;
                        letter-spacing: .03em;
                    }

                    .fu-meeting-shared-pill {
                        display: inline-flex;
                        align-items: center;
                        padding: 2px 8px;
                        border-radius: 999px;
                        background: #dcfce7;
                        color: #15803d;
                        font-size: 11px;
                        font-weight: 700;
                        text-transform: none;
                        letter-spacing: 0;
                    }

                    .fu-meeting-pending-pill {
                        display: inline-flex;
                        align-items: center;
                        padding: 2px 8px;
                        border-radius: 999px;
                        background: #ffedd5;
                        border: 1px solid #fed7aa;
                        color: #c2410c;
                        font-size: 11px;
                        font-weight: 700;
                        text-transform: none;
                        letter-spacing: 0;
                    }

                    .fu-meeting-link-box {
                        padding: 10px 12px;
                        border: 1px solid #e2e8f0;
                        border-radius: 8px;
                        background: #fff;
                    }

                    .fu-meeting-share-card.is-pending .fu-meeting-link-box {
                        border-color: #fed7aa;
                    }

                    .fu-meeting-share-card.is-shared .fu-meeting-link-box {
                        border-color: #bbf7d0;
                    }

                    .fu-meeting-link {
                        display: block;
                        max-width: 100%;
                        overflow-wrap: anywhere;
                        word-break: break-word;
                        color: #0355ac;
                        font-size: 13.5px;
                        font-weight: 500;
                        text-decoration: none;
                        line-height: 1.45;
                    }

                    .fu-meeting-link:hover {
                        text-decoration: underline;
                    }

                    .fu-meeting-shared-meta {
                        margin-top: 8px;
                        font-size: 12px;
                        color: #166534;
                    }

                    .fu-meeting-pending-meta {
                        margin-top: 8px;
                        font-size: 13px;
                        line-height: 1.45;
                        color: #9a3412;
                    }

                    .fu-meeting-shared-emails {
                        display: flex;
                        flex-wrap: wrap;
                        gap: 6px;
                        margin-top: 8px;
                    }

                    .fu-meeting-shared-emails span {
                        display: inline-flex;
                        align-items: center;
                        gap: 6px;
                        padding: 4px 10px;
                        border-radius: 999px;
                        background: #dcfce7;
                        border: 1px solid #bbf7d0;
                        color: #166534;
                        font-size: 12px;
                        font-weight: 500;
                    }

                    .fu-meeting-shared-emails span small {
                        color: #15803d;
                        font-size: 11px;
                        font-weight: 400;
                        opacity: .85;
                    }

                    .fu-meeting-share-btn {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        gap: 8px;
                        min-width: 148px;
                        height: 42px;
                        padding: 0 16px;
                        border-radius: 8px;
                        border: 1px solid transparent;
                        font-size: 13px;
                        font-weight: 600;
                        cursor: pointer;
                        white-space: nowrap;
                    }

                    .fu-meeting-share-btn i,
                    .fu-meeting-share-btn svg {
                        width: 16px;
                        height: 16px;
                    }

                    .fu-meeting-share-btn.is-primary {
                        background: #0865b5;
                        border-color: #0865b5;
                        color: #fff;
                        box-shadow: 0 5px 12px rgba(8, 101, 181, 0.22);
                    }

                    .fu-meeting-share-btn.is-primary:hover {
                        background: #075aa3;
                    }

                    .fu-meeting-share-btn.is-secondary {
                        background: #fff;
                        border-color: #cfd5dc;
                        color: #334155;
                    }

                    .fu-meeting-share-btn.is-secondary:hover {
                        border-color: #0865b5;
                        color: #0865b5;
                    }

                    .fu-log-meeting {
                        display: flex;
                        flex-wrap: wrap;
                        align-items: center;
                        gap: 8px 10px;
                        margin-top: 6px;
                    }

                    .fu-log-meeting a {
                        color: #0355ac;
                        font-size: 13px;
                        font-weight: 500;
                        text-decoration: none;
                    }

                    .fu-log-meeting a:hover {
                        text-decoration: underline;
                    }

                    .fu-log-share-btn {
                        border: 1px solid #bfd7f5;
                        background: #eff6ff;
                        color: #0355ac;
                        border-radius: 999px;
                        padding: 4px 10px;
                        font-size: 12px;
                        font-weight: 600;
                        cursor: pointer;
                    }

                    .fu-log-share-btn:hover {
                        background: #dbeafe;
                    }

                    .fu-log-pending {
                        display: inline-flex;
                        align-items: center;
                        padding: 3px 8px;
                        border-radius: 999px;
                        background: #ffedd5;
                        border: 1px solid #fed7aa;
                        color: #c2410c;
                        font-size: 11px;
                        font-weight: 700;
                    }

                    @media (max-width: 900px) {
                        .fu-meeting-share-top {
                            flex-direction: column;
                            align-items: stretch;
                        }

                        .fu-meeting-share-btn {
                            width: 100%;
                        }
                    }
                </style>

                <div class="card-header" style="margin-top:18px;">
                    <h3>Follow-Up History ({{ $followups->count() }})</h3>
                </div>

                <div class="followup-log">
                    @forelse($followups as $row)
                    <div class="followup-log-item">
                        <div class="followup-log-top">
                            <strong>
                                @php $fuType = strtolower(trim((string) ($row->follow_up_type ?? ''))); @endphp
                                @if($fuType === 'call' || $fuType === 'meeting')
                                <span class="badge {{ $fuType === 'meeting' ? 'active' : 'inactive' }}" style="margin-right:6px;">
                                    {{ $fuType === 'meeting' ? 'Meeting' : 'Call' }}
                                </span>
                                @endif
                                @if($row->follow_up_date)
                                {{ \Carbon\Carbon::parse($row->follow_up_date)->format('d M Y, g:i A') }}
                                @else
                                No date
                                @endif
                            </strong>
                            <span class="badge {{ strtolower(str_replace(' ', '-', $row->lead_status ?: 'new')) }}">
                                {{ $row->lead_status ?: 'New' }}
                            </span>
                        </div>
                        <p>{{ $row->assigned_to ?: 'Unassigned' }}</p>
                        @if($row->note)
                        <p class="followup-log-note">{{ $row->note }}</p>
                        @endif
                        @if(!empty($row->meeting_link) && $fuType === 'meeting')
                        @php
                        $rowShared = !empty($row->meeting_shared_at) || ((int) ($row->id ?? 0) === (int) $legacySharedId);
                        $rowSharedAt = !empty($row->meeting_shared_at)
                        ? \Carbon\Carbon::parse($row->meeting_shared_at)->timezone(config('app.timezone'))->format('d M Y, g:i A')
                        : $meetingSharedAt;
                        $rowEmails = collect($row->meeting_shared_emails ?? []);
                        if ($rowShared && $rowEmails->isEmpty()) {
                        $rowEmails = $meetingSharedEmails;
                        }
                        $rowRecipients = $rowEmails->map(function ($email) use ($lead) {
                        $email = strtolower(trim((string) $email));
                        $name = $email === strtolower(trim((string) $lead->email))
                        ? (trim((string) ($lead->name ?? '')) ?: null)
                        : null;
                        return ['email' => $email, 'name' => $name];
                        })->filter(fn ($recipient) => $recipient['email'] !== '')->values();
                        @endphp
                        @if($rowShared)
                        <div class="fu-meeting-share-card is-shared">
                            <div class="fu-meeting-share-top">
                                <div class="fu-meeting-share-main">
                                    <div class="fu-meeting-share-label">
                                        Meeting link
                                        <span class="fu-meeting-shared-pill">Shared</span>
                                    </div>
                                    <div class="fu-meeting-link-box">
                                        <a class="fu-meeting-link" href="{{ $row->meeting_link }}" target="_blank" rel="noopener">{{ $row->meeting_link }}</a>
                                    </div>
                                    <div class="fu-meeting-shared-meta">
                                        Shared on {{ $rowSharedAt }}
                                        @if($rowEmails->isNotEmpty())
                                        · {{ $rowEmails->count() }} recipient{{ $rowEmails->count() === 1 ? '' : 's' }}
                                        @endif
                                    </div>
                                    @if($rowRecipients->isNotEmpty())
                                    <div class="fu-meeting-shared-emails">
                                        @foreach($rowRecipients as $recipient)
                                        <span title="{{ $recipient['email'] }}">
                                            {{ $recipient['name'] ?: $recipient['email'] }}
                                            @if(!empty($recipient['name']))
                                            <small>{{ $recipient['email'] }}</small>
                                            @endif
                                        </span>
                                        @endforeach
                                    </div>
                                    @endif
                                </div>
                                <div class="fu-meeting-share-actions">
                                    <button type="button"
                                        class="fu-meeting-share-btn is-secondary"
                                        data-share-meeting
                                        data-lead-id="{{ $lead->id }}"
                                        data-followup-id="{{ $row->id }}"
                                        data-meeting-link="{{ $row->meeting_link }}"
                                        data-lead-email="{{ strtolower(trim((string) $lead->email)) }}">
                                        <i data-lucide="refresh-cw"></i>
                                        <span>Share again</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        @else
                        <div class="fu-log-meeting">
                            <a href="{{ $row->meeting_link }}" target="_blank" rel="noopener">Join meeting</a>
                            <button type="button"
                                class="fu-log-share-btn"
                                data-share-meeting
                                data-lead-id="{{ $lead->id }}"
                                data-followup-id="{{ $row->id }}"
                                data-meeting-link="{{ $row->meeting_link }}"
                                data-lead-email="{{ strtolower(trim((string) $lead->email)) }}">
                                Share invite
                            </button>
                            <span class="fu-log-pending">Not shared yet</span>
                        </div>
                        @endif
                        @endif
                        @if($row->created_at)
                        <small>Added {{ \Carbon\Carbon::parse($row->created_at)->format('d M Y, g:i A') }}</small>
                        @endif
                    </div>
                    @empty
                    <p class="lead-empty-note">No follow-ups yet. Add one on the right.</p>
                    @endforelse
                </div>
            </div>
        </section>

        <section class="common-table-section followup-sticky-section">
            <div class="common-table-card p-16">
                <div class="card-header">
                    <h3>Add Follow-Up</h3>
                </div>
                <form method="POST" action="{{ route('crm.followups.store', $lead) }}" class="followup-form" novalidate>
                    @csrf
                    <div class="form-group">
                        <label>Lead Status <span>*</span></label>
                        <select name="lead_status" required>
                            <option value="">Select Status</option>
                            @foreach (['New', 'Contacted', 'Qualified', 'Negotiation', 'Quote Send', 'Won', 'Lost', 'Nurturing'] as $st)
                            <option value="{{ $st }}" {{ in_array((string) $lead->lead_status, $st === 'Quote Send' ? ['Quote Send', 'Quote Sent', 'Quotation Sent'] : [$st], true) ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Assigned To</label>
                        <select name="assigned_to">
                            <option value="">Select Employee</option>
                            @foreach(($assignees ?? collect()) as $assignee)
                            <option value="{{ $assignee }}" {{ (string) $lead->assigned_to === (string) $assignee ? 'selected' : '' }}>{{ $assignee }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Follow Up Type</label>
                        <select name="follow_up_type" id="followUpTypeFu">
                            <option value="">Select Type</option>
                            <option value="call">Call</option>
                            <option value="meeting">Meeting</option>
                        </select>
                    </div>
                    <div class="form-group" id="meetingLinkWrapFu" style="display:none;">
                        <label>Meeting Link</label>
                        <input type="url" name="meeting_link" placeholder="https://meet.google.com/...">
                    </div>
                    <div class="form-group">
                        <label>Follow Up Date & Time</label>
                        <div class="date-input">
                            <input type="datetime-local" name="follow_up_date" min="1000-01-01T00:00" max="9999-12-31T23:59" value="{{ old('follow_up_date') }}">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Note</label>
                        <textarea name="follow_up_note" placeholder="What was discussed / next step"></textarea>
                    </div>
                    <div class="submit-wrap">
                        <button type="submit" class="submit-btn">Save Follow-Up</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            function bindMeetingLink(selectId, wrapId) {
                var sel = document.getElementById(selectId);
                var wrap = document.getElementById(wrapId);
                if (!sel || !wrap) return;
                var sync = function() {
                    wrap.style.display = sel.value === 'meeting' ? '' : 'none';
                };
                sel.addEventListener('change', sync);
                sync();
            }
            bindMeetingLink('followUpTypeFu', 'meetingLinkWrapFu');
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>
    @include('superadmin.crm.followups.partials.share-meeting-modal')
</main>
@endsection
