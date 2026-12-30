@php
    $meetingMailContacts = collect();
    try {
        $meetingMailContacts = \App\Models\Lead::query()
            ->orderBy('name')
            ->limit(300)
            ->get(['name', 'email', 'company_name'])
            ->filter(fn ($row) => filled($row->email))
            ->map(fn ($row) => [
                'email' => strtolower(trim((string) $row->email)),
                'name' => $row->name ?: $row->company_name,
                'meta' => $row->company_name,
            ])
            ->unique('email')
            ->values();

        $team = \App\Models\CrmUser::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get(['name', 'email', 'role', 'status']);
        foreach ($team as $member) {
            if (filled($member->status) && strtolower((string) $member->status) === 'inactive') {
                continue;
            }
            $email = strtolower(trim((string) $member->email));
            if ($email === '' || $meetingMailContacts->contains(fn ($row) => $row['email'] === $email)) {
                continue;
            }
            $meetingMailContacts->push([
                'email' => $email,
                'name' => $member->name ?: $email,
                'meta' => ucfirst(str_replace('_', ' ', (string) $member->role)),
            ]);
        }
    } catch (\Throwable $e) {
        $meetingMailContacts = collect();
    }
@endphp

{{-- Share meeting link: same Gmail-style compose UI as Send Quotation --}}
<div class="credit-modal" id="shareMeetingModal">
    <div class="credit-modal-box send-quote-box gmail-send-box">
        <button class="credit-close" type="button" data-modal-close>&times;</button>
        <h2>Share Meeting Link</h2>

        <div class="form-group share-meeting-link-block">
            <label>Meeting link</label>
            <div class="share-meeting-link-row">
                <input type="url" id="shareMeetingLink" readonly>
                <button type="button" class="submit-btn" id="shareMeetingCopyBtn">Copy link</button>
            </div>
            <p class="share-meeting-copy-hint" id="shareMeetingCopyHint">Copied</p>
        </div>

        <form method="POST" action="" id="shareMeetingForm">
            @csrf
            <input type="hidden" name="meeting_link" id="shareMeetingLinkHidden" value="">
            <input type="hidden" name="followup_id" id="shareMeetingFollowupId" value="">
            <input type="hidden" id="shareMeetingPrimaryEmail" value="">

            <div class="gmail-compose">
                <div class="gmail-to-row">
                    <span class="gmail-to-label">To</span>
                    <div class="gmail-to-field" id="shareMeetingChipBox">
                        <div class="email-chip-list" id="shareMeetingChipList"></div>
                        <input type="text" id="shareMeetingChipInput" placeholder="Add another email" autocomplete="off" spellcheck="false">
                        <div class="gmail-to-suggest" id="shareMeetingSuggest" hidden></div>
                    </div>
                </div>
                <p class="gmail-to-hint">
                    Lead email is locked. Type to search suggestions, press <kbd>Enter</kbd> to add.
                </p>
                <textarea name="emails" id="shareMeetingEmails" rows="1" class="email-chip-source"></textarea>
            </div>

            <div class="gmail-send-actions">
                <button type="submit" class="submit-btn gmail-send-btn" id="shareMeetingSendBtn">Send meeting invite</button>
            </div>
        </form>
    </div>
</div>

<style>
    #shareMeetingModal .gmail-chip {
        background: #E8F0FE;
        border-color: #D2E3FC;
        color: #1967d2;
    }
    #shareMeetingModal .gmail-chip-locked {
        background: #E8F0FE;
        border-color: #D2E3FC;
        padding-right: 10px;
    }
    #shareMeetingModal .gmail-chip .gmail-chip-avatar {
        background: #1a73e8;
    }
    #shareMeetingModal .gmail-chip button:hover {
        background: #d2e3fc;
        color: #174ea6;
    }
    #shareMeetingModal #shareMeetingSendBtn:disabled {
        opacity: 0.7;
        cursor: not-allowed;
        pointer-events: none;
    }
</style>

<script>
(function () {
    var modal = document.getElementById('shareMeetingModal');
    if (!modal) return;

    var linkInput = document.getElementById('shareMeetingLink');
    var linkHidden = document.getElementById('shareMeetingLinkHidden');
    var followupInput = document.getElementById('shareMeetingFollowupId');
    var primaryInput = document.getElementById('shareMeetingPrimaryEmail');
    var emailsSource = document.getElementById('shareMeetingEmails');
    var chipList = document.getElementById('shareMeetingChipList');
    var chipInput = document.getElementById('shareMeetingChipInput');
    var suggestBox = document.getElementById('shareMeetingSuggest');
    var form = document.getElementById('shareMeetingForm');
    var sendBtn = document.getElementById('shareMeetingSendBtn');
    var copyBtn = document.getElementById('shareMeetingCopyBtn');
    var copyHint = document.getElementById('shareMeetingCopyHint');
    var contacts = @json($meetingMailContacts);
    var shareUrlTemplate = @json(url('/crm/followups') . '/__LEAD__/share-meeting');
    var suggestIndex = -1;
    var sending = false;

    function resetSendBtn() {
        sending = false;
        if (!sendBtn) return;
        sendBtn.disabled = false;
        sendBtn.textContent = 'Send meeting invite';
    }

    function lockedEmail() {
        return String(primaryInput && primaryInput.value ? primaryInput.value : '').trim().toLowerCase();
    }

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
    }

    function parseEmails(raw) {
        return String(raw || '')
            .split(/[\s,;]+/)
            .map(function (item) { return item.trim().toLowerCase(); })
            .filter(function (item, index, arr) {
                return isValidEmail(item) && arr.indexOf(item) === index;
            });
    }

    function withLocked(emails) {
        var locked = lockedEmail();
        emails = emails.filter(function (item) { return item && item !== locked; });
        if (locked && isValidEmail(locked)) {
            emails.unshift(locked);
        }
        return emails;
    }

    function currentEmails() {
        return withLocked(parseEmails(emailsSource ? emailsSource.value : ''));
    }

    function syncSource(emails) {
        if (emailsSource) {
            emailsSource.value = withLocked(emails).join('\n');
        }
    }

    function contactFor(email) {
        return contacts.find(function (row) {
            return String(row.email).toLowerCase() === String(email).toLowerCase();
        }) || { email: email, name: email, meta: '' };
    }

    function hideSuggest() {
        if (!suggestBox) return;
        suggestBox.hidden = true;
        suggestBox.innerHTML = '';
        suggestIndex = -1;
    }

    function renderChips() {
        if (!chipList || !emailsSource) return;
        var emails = currentEmails();
        syncSource(emails);
        chipList.innerHTML = '';
        emails.forEach(function (email) {
            var info = contactFor(email);
            var locked = email === lockedEmail();
            var chip = document.createElement('span');
            chip.className = locked ? 'gmail-chip gmail-chip-locked' : 'gmail-chip';
            chip.innerHTML = '<span class="gmail-chip-avatar"></span><span class="gmail-chip-text"></span>'
                + (locked ? '' : '<button type="button" aria-label="Remove">&times;</button>');
            chip.querySelector('.gmail-chip-avatar').textContent = String(info.name || email).charAt(0).toUpperCase();
            chip.querySelector('.gmail-chip-text').textContent = info.name && info.name !== email ? info.name : email;
            chip.title = locked ? email + ' (required)' : email;
            var removeBtn = chip.querySelector('button');
            if (removeBtn) {
                removeBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    syncSource(emails.filter(function (item) { return item !== email; }));
                    renderChips();
                    if (chipInput) chipInput.focus();
                });
            }
            chipList.appendChild(chip);
        });
    }

    function addEmails(raw) {
        var next = parseEmails(currentEmails().join('\n') + '\n' + raw);
        syncSource(next);
        renderChips();
        hideSuggest();
    }

    function showSuggest(query) {
        if (!suggestBox) return;
        query = String(query || '').trim().toLowerCase();
        var selected = currentEmails();
        var matches = contacts.filter(function (row) {
            if (selected.indexOf(row.email) !== -1) return false;
            if (!query) return false;
            return String(row.email).indexOf(query) !== -1
                || String(row.name || '').toLowerCase().indexOf(query) !== -1
                || String(row.meta || '').toLowerCase().indexOf(query) !== -1;
        }).slice(0, 8);

        suggestBox.innerHTML = '';
        if (!matches.length) {
            hideSuggest();
            return;
        }

        matches.forEach(function (row, i) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.email = row.email;
            if (i === 0) btn.className = 'active';
            btn.innerHTML = '<span class="gmail-suggest-avatar"></span><span><strong></strong><small></small></span>';
            btn.querySelector('.gmail-suggest-avatar').textContent = String(row.name || row.email).charAt(0).toUpperCase();
            btn.querySelector('strong').textContent = row.name || row.email;
            btn.querySelector('small').textContent = (row.meta ? row.meta + ' · ' : '') + row.email;
            btn.addEventListener('mousedown', function (e) {
                e.preventDefault();
                addEmails(row.email);
                chipInput.value = '';
                chipInput.focus();
            });
            suggestBox.appendChild(btn);
        });
        suggestIndex = 0;
        suggestBox.hidden = false;
    }

    function pickSuggest(dir) {
        var items = suggestBox ? suggestBox.querySelectorAll('button') : [];
        if (!items.length) return;
        suggestIndex = (suggestIndex + dir + items.length) % items.length;
        items.forEach(function (item, i) {
            item.classList.toggle('active', i === suggestIndex);
        });
    }

    window.openShareMeetingModal = function (opts) {
        opts = opts || {};
        var link = String(opts.link || '').trim();
        var email = String(opts.email || '').trim().toLowerCase();
        var leadId = opts.leadId || '';
        if (!link || !leadId) {
            alert('No meeting link available for this follow-up.');
            return;
        }
        if (!email || !isValidEmail(email)) {
            alert('This lead has no valid email address.');
            return;
        }
        if (linkInput) linkInput.value = link;
        if (linkHidden) linkHidden.value = link;
        if (followupInput) followupInput.value = opts.followupId || '';
        if (primaryInput) primaryInput.value = email;
        if (emailsSource) emailsSource.value = email;
        if (form) form.action = shareUrlTemplate.replace('__LEAD__', encodeURIComponent(leadId));
        if (copyHint) copyHint.style.display = 'none';
        if (chipInput) chipInput.value = '';
        resetSendBtn();
        hideSuggest();
        renderChips();
        modal.classList.add('active');
        setTimeout(function () {
            if (chipInput) chipInput.focus();
        }, 50);
    };

    document.querySelectorAll('[data-share-meeting]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            window.openShareMeetingModal({
                leadId: btn.getAttribute('data-lead-id'),
                link: btn.getAttribute('data-meeting-link'),
                followupId: btn.getAttribute('data-followup-id') || '',
                email: btn.getAttribute('data-lead-email') || ''
            });
        });
    });

    if (chipInput) {
        chipInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                pickSuggest(1);
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                pickSuggest(-1);
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab' || e.key === ',') {
                var active = suggestBox && !suggestBox.hidden
                    ? suggestBox.querySelector('button.active')
                    : null;
                if (active) {
                    e.preventDefault();
                    addEmails(active.dataset.email);
                    chipInput.value = '';
                    return;
                }
                if (chipInput.value.trim()) {
                    e.preventDefault();
                    if (!isValidEmail(chipInput.value.trim())) {
                        return;
                    }
                    addEmails(chipInput.value);
                    chipInput.value = '';
                }
            }
            if (e.key === 'Backspace' && !chipInput.value) {
                var emails = currentEmails();
                if (emails.length && emails[emails.length - 1] !== lockedEmail()) {
                    emails.pop();
                    syncSource(emails);
                    renderChips();
                }
            }
        });
        chipInput.addEventListener('input', function () {
            showSuggest(chipInput.value);
        });
        chipInput.addEventListener('blur', function () {
            setTimeout(function () {
                if (chipInput.value.trim() && isValidEmail(chipInput.value.trim())) {
                    addEmails(chipInput.value);
                    chipInput.value = '';
                }
                hideSuggest();
            }, 120);
        });
        chipInput.addEventListener('paste', function (e) {
            var text = (e.clipboardData || window.clipboardData).getData('text');
            if (text && /[@,\s;]/.test(text)) {
                e.preventDefault();
                addEmails(text);
                chipInput.value = '';
            }
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            syncSource(currentEmails());
            if (sending) {
                e.preventDefault();
                return;
            }
            if (!currentEmails().length) {
                e.preventDefault();
                alert('Lead email is required.');
                return;
            }
            sending = true;
            if (sendBtn) {
                sendBtn.disabled = true;
                sendBtn.textContent = 'Sending...';
            }
        });
    }

    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var text = linkInput ? linkInput.value : '';
            if (!text) return;
            var done = function () {
                if (copyHint) {
                    copyHint.style.display = 'block';
                    setTimeout(function () { copyHint.style.display = 'none'; }, 1500);
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {
                    linkInput.select();
                    try { document.execCommand('copy'); done(); } catch (err) {}
                });
            } else {
                linkInput.select();
                try { document.execCommand('copy'); done(); } catch (err) {}
            }
        });
    }
})();
</script>
