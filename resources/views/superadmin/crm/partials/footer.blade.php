<!-- Add Credit -->
<div class="credit-modal" id="creditModal">
    <div class="credit-modal-box">

        <button class="credit-close" type="button" data-modal-close>
            &times;
        </button>

        <h2>Add Account Credit</h2>

        <p class="credit-info">
            Current allocation: ₹150,691.76 · Available: ₹50,000.00
        </p>

        <form>
            <div class="form-group">
                <label>
                    Amount to add (₹) <span>*</span>
                </label>

                <input type="number" placeholder="Eg. 50,000">
            </div>

            <div class="form-group">
                <label>
                    Description <span>*</span>
                </label>

                <textarea
                    rows="5"
                    placeholder="Reasoning for increase Credit"></textarea>
            </div>

            <div class="text-center">
                <button type="submit" class="submit-btn">
                    Submit
                </button>
            </div>
        </form>

    </div>
</div>


<!-- Approve Credit Allocation -->
<!-- Approve Credit Allocation -->
<div class="credit-modal" id="approveCreditModal">
    <div class="credit-modal-box approve-credit-box">

        <button class="credit-close" type="button" data-modal-close>
            &times;
        </button>

        <h2>Approve credit allocation</h2>

        <p class="credit-request-info">
            Request #10 · Mittal Solanki
        </p>

        <p class="credit-request-info">
            Current allocation: ₹150,691.76 · Available: ₹50,000.00
        </p>

        <form>

            <div class="form-group">
                <label>
                    Amount to add (₹) <span>*</span>
                </label>

                <input
                    type="number"
                    placeholder="Eg. 50,000">

                <small class="form-help">
                    You can approve a different amount than requested.
                    This value is added to credit allocation.
                </small>
            </div>


            <div class="form-group">
                <label>
                    Description <span>*</span>
                </label>

                <textarea
                    rows="5"
                    placeholder="Reasoning for increase Credit"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Approve</button>
            </div>

        </form>

    </div>
</div>
<!-- Reject Credit Request Modal -->
<div class="credit-modal" id="rejectCreditModal">
    <div class="credit-modal-box reject-credit-box">

        <button class="credit-close" type="button" data-modal-close>
            &times;
        </button>

        <h2>Reject this credit request?</h2>

        <p class="credit-request-info">
            Request #10 · Mittal Solanki
        </p>

        <p class="credit-request-info">
            Reject allocation: ₹150,691.76 · Available: ₹50,000.00
        </p>

        <form class="form-group reject-reason">
            <div class="form-group">
                <label>
                    rejection reason <span>*</span>
                </label>

                <textarea rows="5" placeholder="Reasoning for Reject this credit request"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Reject</button>
            </div>
        </form>



    </div>
</div>
<div class="quotation-popup">
    <div class="popup-title">Quotation</div>
    <div class="popup-actions">
        <a href="#" id="quotationPopupView" class="popup-action">
            <i data-lucide="eye"></i>
            <span>View</span>
        </a>
        <a href="#" id="quotationPopupHistory" class="popup-action">
            <i data-lucide="history"></i>
            <span>History</span>
        </a>
        <a href="#" id="quotationPopupEdit" class="popup-action">
            <i data-lucide="pencil"></i>
            <span>Edit</span>
        </a>
        <a href="#" id="quotationPopupDownload" class="popup-action">
            <i data-lucide="download"></i>
            <span>Download</span>
        </a>
        <button type="button" class="popup-action" id="quotationPopupSend" data-modal-open="sendQuotationModal" onclick="var f=document.getElementById('sendQuotationForm'); if(f){f.action='{{ route('crm.quotations.send') }}';} var h=document.querySelector('#sendQuotationModal h2'); if(h){h.textContent='Send Quotation';} if (window.closeQuotationPopup) { closeQuotationPopup(); }">
            <i data-lucide="mail"></i>
            <span>Send</span>
        </button>
    </div>
    <button type="button" class="discount-btn" id="quotationPopupDiscount" data-modal-open="sendDiscountModal" onclick="if (window.closeQuotationPopup) { closeQuotationPopup(); }">
        <i data-lucide="corner-up-right"></i>
        Send for more discount
    </button>
    <div id="quotationPopupInvoice" hidden>
        <div class="popup-title invoice-title">Invoice</div>
        <div class="popup-actions invoice-actions">
            <a href="#" class="popup-action" id="quotationPopupInvoiceDownload">
                <i data-lucide="download"></i>
                <span>Download</span>
            </a>
            <button type="button" class="popup-action" id="quotationPopupInvoiceEmail" data-modal-open="sendQuotationModal" onclick="var f=document.getElementById('sendQuotationForm'); if(f){f.action='{{ route('crm.quotations.invoice.send') }}';} var h=document.querySelector('#sendQuotationModal h2'); if(h){h.textContent='Send Invoice';} if (window.closeQuotationPopup) { closeQuotationPopup(); }">
                <i data-lucide="mail"></i>
                <span>Email</span>
            </button>
        </div>
    </div>
</div>

@php
    $discountApprovers = [];
    try {
        $quoCtrl = app(\App\Http\Controllers\SuperAdmin\Crm\QuotationController::class);
        $discountApprovers = $quoCtrl->discountApproverOptions();
    } catch (\Throwable $e) {
        $discountApprovers = [];
    }
@endphp
<div class="credit-modal" id="sendDiscountModal">
    <div class="credit-modal-box send-quote-box">

        <button class="credit-close" type="button" data-modal-close>
            &times;
        </button>

        <h2>SEND FOR MORE DISCOUNT</h2>

        <form method="POST" action="#" id="sendDiscountForm">
            @csrf
            <input type="hidden" name="quotation_id" id="sendDiscountQuotationId" value="">
            <div class="form-grid">
                <div class="form-group">
                    <label>Approver (Admin)</label>
                    <select name="employee" required>
                        <option value="">Select Admin</option>
                        @foreach ($discountApprovers as $approver)
                        <option value="{{ $approver['id'] ?? $approver['value'] ?? '' }}">
                            {{ $approver['label'] ?? ($approver['name'] ?? 'Admin') }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Requested Discount (%)</label>
                    <input type="number" name="discount" min="0" max="100" step="0.01" required>
                </div>
            </div>
            <div class="form-group">
                <label>Remark</label>
                <textarea name="remark" rows="3"></textarea>
            </div>
            <div class="text-center">
                <button type="submit" class="submit-btn">Submit</button>
            </div>
        </form>

    </div>
</div>

@php
    $gmailContacts = collect();
    $internalTeam = collect();
    $teamRoleLabels = [
        'admin' => 'Admin',
        'manager' => 'Team Manager',
        'executive' => 'Executive',
        'marketing_manager' => 'Marketing Manager',
        'product_designer' => 'Product Designer',
        'customer_support' => 'Customer Support',
        'user' => 'Team',
    ];
    try {
        $gmailContacts = \App\Models\Lead::query()
            ->orderBy('name')
            ->get(['name', 'email', 'company_name'])
            ->filter(fn ($row) => filled($row->email))
            ->map(fn ($row) => [
                'email' => strtolower(trim($row->email)),
                'name' => $row->name ?: $row->company_name,
                'meta' => $row->company_name,
            ])
            ->unique('email')
            ->values();
        $contactMails = \App\Models\LeadContact::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get(['name', 'email']);
        foreach ($contactMails as $contact) {
            $email = strtolower(trim($contact->email));
            if ($email === '' || $gmailContacts->contains(fn ($row) => $row['email'] === $email)) {
                continue;
            }
            $gmailContacts->push([
                'email' => $email,
                'name' => $contact->name ?: $email,
                'meta' => '',
            ]);
        }
        $internalTeam = \App\Models\CrmUser::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'status']);
        if ($internalTeam->contains(fn ($row) => filled($row->status))) {
            $internalTeam = $internalTeam->filter(fn ($row) => strtolower((string) $row->status) !== 'inactive')->values();
        }
        foreach ($internalTeam as $member) {
            $email = strtolower(trim((string) $member->email));
            $role = $teamRoleLabels[$member->role] ?? ucfirst(str_replace('_', ' ', (string) $member->role));
            if ($email === '' || $gmailContacts->contains(fn ($row) => $row['email'] === $email)) {
                continue;
            }
            $gmailContacts->push([
                'email' => $email,
                'name' => $member->name ?: $email,
                'meta' => $role,
            ]);
        }
    } catch (\Throwable $e) {
        $gmailContacts = collect();
        $internalTeam = collect();
    }
@endphp
<div class="credit-modal" id="sendQuotationModal">
    <div class="credit-modal-box send-quote-box gmail-send-box">

        <button class="credit-close" type="button" data-modal-close>
            &times;
        </button>

        <h2>Send Quotation</h2>

        <form method="POST" action="{{ route('crm.quotations.send') }}" id="sendQuotationForm">
            @csrf
            <input type="hidden" name="quotation_id" id="sendQuotationId" value="">
            <input type="hidden" id="sendQuotationPrimaryEmail" value="">
            <div class="gmail-compose">
                <div class="gmail-to-row">
                    <span class="gmail-to-label">To</span>
                    <div class="gmail-to-field" id="sendEmailChipBox">
                        <div class="email-chip-list" id="sendEmailChipList"></div>
                        <input type="text" id="sendEmailChipInput" placeholder="Add another email" autocomplete="off" spellcheck="false">
                        <div class="gmail-to-suggest" id="sendEmailSuggest" hidden></div>
                    </div>
                </div>
                <div class="gmail-to-row">
                    <span class="gmail-to-label">Cc</span>
                    <div class="gmail-to-field" id="sendCcChipBox">
                        <div class="email-chip-list" id="sendCcChipList"></div>
                        <input type="text" id="sendCcChipInput" placeholder="Add CC email" autocomplete="off" spellcheck="false">
                        <div class="gmail-to-suggest" id="sendCcSuggest" hidden></div>
                    </div>
                </div>
                @if($internalTeam->isNotEmpty())
                <div class="gmail-team-picks">
                    <span>Internal team</span>
                    <div>
                        @foreach ($internalTeam as $member)
                            @php
                                $memberEmail = strtolower(trim((string) $member->email));
                                $memberRole = $teamRoleLabels[$member->role] ?? ucfirst(str_replace('_', ' ', (string) $member->role));
                            @endphp
                            <button type="button" class="gmail-team-chip" data-email="{{ $memberEmail }}">
                                {{ $member->name }}
                                <small>{{ $memberRole }}</small>
                            </button>
                        @endforeach
                    </div>
                </div>
                @endif
                <p class="gmail-to-hint">
                    Type an email and press <kbd>Enter</kbd>. Use CC for team manager and internal staff.
                </p>
                <textarea name="emails" id="sendQuotationEmails" rows="1" class="email-chip-source"></textarea>
                <textarea name="cc" id="sendQuotationCc" rows="1" class="email-chip-source"></textarea>
            </div>
            <div class="gmail-send-actions">
                <button type="submit" class="submit-btn gmail-send-btn">Send</button>
            </div>
        </form>

    </div>
</div>

<!-- Scripts -->
<!-- =========================
     BULK ACTION BAR
========================== -->

<div class="bulk-action-bar" id="bulkActionBar" data-download-url="{{ route('crm.leads.download') }}" data-delete-url="{{ route('crm.leads.delete') }}">

    <button type="button" id="assignEmployeeBtn">
        Assign Employee
    </button>

    <button type="button" id="downloadListBtn">
        Download List
    </button>

    <button type="button" id="deleteLeadsBtn">
        Delete Leads
    </button>

</div>

<!-- employee -->
<!-- =========================
     ASSIGN EMPLOYEE POPUP
========================= -->

<div id="assignEmployeeModal" data-assign-url="{{ route('crm.leads.assign') }}">

    <div id="assignEmployeeModalBox">

        <button type="button" id="closeAssignEmployeeModal">
            <i data-lucide="x"></i>
        </button>

        <h3>
            ASSIGN EMPLOYEE TO SELECTED LEADS
        </h3>


        <div id="assignEmployeeList">
            @php
                $assignEmployees = collect();
                $assignLeadCounts = collect();
                try {
                    // All active CRM users (not only role=executive)
                    $assignEmployees = \App\Models\CrmUser::query()
                        ->whereNotNull('name')
                        ->where('name', '!=', '')
                        ->where(function ($q) {
                            $q->whereNull('status')
                                ->orWhereIn('status', ['active', 'Active', '1', 1]);
                        })
                        ->orderBy('name')
                        ->get(['id', 'name']);
                    $assignLeadCounts = \App\Models\Lead::query()
                        ->selectRaw('assigned_to, count(*) as total')
                        ->whereNotNull('assigned_to')
                        ->where('assigned_to', '!=', '')
                        ->groupBy('assigned_to')
                        ->pluck('total', 'assigned_to');
                } catch (\Throwable $e) {
                    $assignEmployees = collect();
                }
            @endphp
            @forelse($assignEmployees as $assignEmp)
                @php
                    $assignCount = (int) $assignLeadCounts->get($assignEmp->name, 0) + (int) $assignLeadCounts->get((string) $assignEmp->id, 0);
                    $assignInitial = strtoupper(substr(trim($assignEmp->name), 0, 1)) ?: 'E';
                @endphp
                <label>
                    <input type="radio" name="assignEmployee" value="{{ $assignEmp->name }}">
                    <span>
                        <span class="assign-avatar">{{ $assignInitial }}</span>
                        {{ $assignEmp->name }}
                    </span>
                    <strong>{{ $assignCount }}</strong>
                </label>
            @empty
                <p>No employees found. Create an employee first.</p>
            @endforelse
        </div>

        <div class="submit-wrap">
            <button type="button" class="submit-btn" id="confirmAssignEmployee">
                Confirm
            </button>
        </div>
    </div>

</div>
<style>
    #leadToast {
        position: fixed;
        top: 18px;
        right: 18px;
        z-index: 99999;
        min-width: 280px;
        max-width: 380px;
        background: #fff;
        border: 1px solid #dbe7f5;
        border-left: 4px solid #075db5;
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.14);
        padding: 14px 40px 14px 14px;
        opacity: 0;
        pointer-events: none;
        transform: translateY(-8px);
        transition: opacity .2s ease, transform .2s ease;
    }
    #leadToast.show {
        opacity: 1;
        pointer-events: auto;
        transform: translateY(0);
    }
    #leadToast #toastTitle {
        margin: 0 0 4px;
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
    }
    #leadToast #toastMessage {
        margin: 0;
        font-size: 13px;
        color: #475569;
        line-height: 1.4;
    }
    #leadToast #closeToast {
        position: absolute;
        top: 8px;
        right: 10px;
        border: 0;
        background: transparent;
        font-size: 18px;
        line-height: 1;
        color: #64748b;
        cursor: pointer;
    }
</style>

<div id="leadToast" role="status" aria-live="polite">
    <button type="button" id="closeToast" aria-label="Close">&times;</button>
    <h4 id="toastTitle">Notification</h4>
    <p id="toastMessage"></p>
</div>

{{-- Follow-up due reminder (any CRM page; opened by poll JS) --}}
<div class="fu-due-modal" id="followupDueModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="followupDueTitle">
    <div class="fu-due-backdrop"></div>
    <div class="fu-due-card">
        <div class="fu-due-head">
            <div>
                <p class="fu-due-eyebrow">Reminders</p>
                <h3 id="followupDueTitle">Follow-up reminder</h3>
                <p class="fu-due-count" id="followupDueCount">Checking…</p>
            </div>
            <button type="button" class="fu-due-x" data-fu-dismiss aria-label="Close">&times;</button>
        </div>
        <div class="fu-due-list" id="followupDueList"></div>
        <div class="fu-due-actions">
            <button type="button" class="submit-btn back-btn" id="followupDueIgnoreBtn" data-fu-mute>Don't show again</button>
            <a href="{{ route('crm.followups') }}" class="submit-btn" id="followupDueViewBtn">View</a>
        </div>
    </div>
</div>

<style>
    .submit-btn.back-btn {
        background: #fff;
        border: 1px solid #d9d9d9 !important;
        color: #4a4a4a;
    }
    .fu-due-modal {
        position: fixed;
        inset: 0;
        z-index: 12000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .fu-due-modal.show { display: flex; }
    .fu-due-backdrop {
        position: absolute;
        inset: 0;
        background: rgba(15, 23, 42, .48);
        backdrop-filter: blur(2px);
    }
    .fu-due-card {
        position: relative;
        width: min(440px, 100%);
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .28);
        overflow: hidden;
        animation: fuDueIn .25s ease;
    }
    @keyframes fuDueIn {
        from { opacity: 0; transform: translateY(12px) scale(.98); }
        to { opacity: 1; transform: none; }
    }
    .fu-due-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        padding: 18px 18px 14px;
        background: linear-gradient(180deg, #f8fbff 0%, #fff 100%);
        border-bottom: 1px solid #eef2f7;
    }
    .fu-due-eyebrow {
        margin: 0;
        font-size: 11px;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #64748b;
        font-weight: 700;
    }
    .fu-due-head h3 {
        margin: 4px 0 0;
        font-size: 18px;
        line-height: 1.25;
        color: #0f172a;
    }
    .fu-due-count {
        margin: 6px 0 0;
        font-size: 13px;
        color: #075db5;
        font-weight: 600;
    }
    .fu-due-x {
        border: 0;
        background: #f1f5f9;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        color: #64748b;
        flex: 0 0 auto;
    }
    .fu-due-x:hover { background: #e2e8f0; color: #334155; }
    .fu-due-list {
        max-height: 360px;
        overflow: auto;
        padding: 12px;
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: #f8fafc;
    }
    .fu-due-item {
        display: block;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        background: #fff;
        text-decoration: none;
        color: inherit;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .fu-due-item:hover {
        border-color: #bfd7f5;
        box-shadow: 0 6px 16px rgba(8, 101, 181, .08);
    }
    .fu-due-item.is-meeting-row {
        border-color: #e9d5ff;
        background: linear-gradient(180deg, #faf5ff 0%, #fff 48%);
    }
    .fu-due-item.is-overdue-row {
        border-color: #fecaca;
    }
    .fu-due-item-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
    }
    .fu-due-item-copy {
        flex: 1 1 auto;
        min-width: 0;
    }
    .fu-due-item-copy strong {
        display: block;
        font-size: 14px;
        line-height: 1.35;
        color: #0f172a;
        overflow-wrap: anywhere;
    }
    .fu-due-item-copy small {
        display: block;
        margin-top: 4px;
        font-size: 12px;
        line-height: 1.4;
        color: #64748b;
    }
    .fu-due-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        justify-content: flex-end;
        flex: 0 0 auto;
        max-width: 46%;
    }
    .fu-due-tag {
        display: inline-flex;
        align-items: center;
        font-size: 11px;
        font-weight: 700;
        padding: 4px 8px;
        border-radius: 999px;
        white-space: nowrap;
        line-height: 1.2;
    }
    .fu-due-tag.is-overdue { background: #fee2e2; color: #b91c1c; }
    .fu-due-tag.is-today { background: #dbeafe; color: #1d4ed8; }
    .fu-due-tag.is-call { background: #ecfdf5; color: #047857; }
    .fu-due-tag.is-meeting { background: #f3e8ff; color: #7e22ce; }
    .fu-due-item-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
    }
    .fu-due-open-link,
    .fu-due-meet-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 34px;
        padding: 0 12px;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        line-height: 1;
        white-space: nowrap;
    }
    .fu-due-open-link {
        border: 1px solid #dbe3ee;
        background: #fff;
        color: #334155;
    }
    .fu-due-open-link:hover {
        border-color: #0865b5;
        color: #0865b5;
    }
    .fu-due-meet-link {
        border: 1px solid #0865b5;
        background: #0865b5;
        color: #fff;
        box-shadow: 0 4px 10px rgba(8, 101, 181, .18);
    }
    .fu-due-meet-link:hover {
        background: #075aa3;
        border-color: #075aa3;
        color: #fff;
        text-decoration: none;
    }
    .fu-due-meet-link i,
    .fu-due-meet-link svg,
    .fu-due-open-link i,
    .fu-due-open-link svg {
        width: 14px;
        height: 14px;
        flex: 0 0 auto;
    }
    .fu-due-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 14px 16px 16px;
        border-top: 1px solid #eef2f7;
        background: #fff;
        flex-wrap: wrap;
    }
    .fu-due-actions .submit-btn {
        min-width: 96px;
        height: 40px;
        border-radius: 8px;
    }
    .fu-due-empty {
        padding: 20px 16px;
        color: #64748b;
        margin: 0;
        text-align: center;
        background: #fff;
        border: 1px dashed #dbe3ee;
        border-radius: 12px;
    }
</style>

<script src="{{ asset('superadmin/crm/js/lucide.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.6/dist/sweetalert2.all.min.js"></script>
<script src="{{ asset('superadmin/crm/js/script.js') }}"></script>
<script src="{{ asset('superadmin/crm/js/crm.js') }}"></script>
<script src="{{ asset('superadmin/crm/js/global-search.js') }}"></script>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        if (window.lucide) {
            lucide.createIcons();
        }

        var successMsg = @json(session('success'));
        var errorMsg = @json(session('error'));
        var validationMsg = @json($errors->any() ? $errors->first() : null);

        function notifySuccess(title, message) {
            if (typeof window.showCrmToast === 'function') {
                window.showCrmToast(title, message || '');
                return;
            }
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: title,
                    text: message || '',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    showCloseButton: true,
                    timer: 8000,
                    timerProgressBar: true
                });
            }
        }

        if (successMsg) {
            var isFollowUp = /follow-?up/i.test(String(successMsg));
            notifySuccess(isFollowUp ? 'Follow-up Saved' : 'Success', successMsg);
        }

        if (typeof Swal !== 'undefined') {
            if (errorMsg || validationMsg) {
                Swal.fire({
                    icon: 'error',
                    title: errorMsg ? 'Error' : 'Check the form',
                    text: errorMsg || validationMsg,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#075db5'
                });
            }
        }

        // Poll for new JustDial leads and show popup
        var jdPollUrl = @json(route('crm.leads.jd-poll'));
        var jdSinceKey = 'crm_jd_poll_since';
        var jdSeenKey = 'crm_jd_seen_ids';
        try {
            if (!sessionStorage.getItem(jdSinceKey)) {
                sessionStorage.setItem(jdSinceKey, new Date().toISOString());
            }
        } catch (e) {}

        function seenJdIds() {
            try {
                return JSON.parse(sessionStorage.getItem(jdSeenKey) || '[]');
            } catch (e) {
                return [];
            }
        }

        function markJdSeen(ids) {
            try {
                var merged = seenJdIds().concat(ids || []);
                sessionStorage.setItem(jdSeenKey, JSON.stringify(merged.slice(-200)));
            } catch (e) {}
        }

        function pollJdLeads() {
            var since = null;
            try { since = sessionStorage.getItem(jdSinceKey); } catch (e) {}
            var url = jdPollUrl + (since ? ('?since=' + encodeURIComponent(since)) : '');
            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function (res) { return res.json(); }).then(function (data) {
                if (!data || !Array.isArray(data.leads) || !data.leads.length) {
                    if (data && data.server_time) {
                        try { sessionStorage.setItem(jdSinceKey, data.server_time); } catch (e) {}
                    }
                    return;
                }
                var already = seenJdIds();
                var fresh = data.leads.filter(function (lead) {
                    return already.indexOf(lead.id) === -1;
                });
                if (fresh.length) {
                    markJdSeen(fresh.map(function (l) { return l.id; }));
                    var first = fresh[0];
                    var name = first.company_name || first.name || 'Lead';
                    notifySuccess(
                        'New JD Lead',
                        fresh.length === 1
                            ? (name + ' just arrived from JustDial.')
                            : (fresh.length + ' new JustDial leads arrived.')
                    );
                }
                if (data.server_time) {
                    try { sessionStorage.setItem(jdSinceKey, data.server_time); } catch (e) {}
                }
            }).catch(function () {});
        }

        pollJdLeads();
        setInterval(pollJdLeads, 20000);

        // Follow-up due / overdue notifications + header bell + global popup
        var fuPollUrl = @json(route('crm.followups.poll'));
        var fuSeenKey = 'crm_fu_notified_ids';
        var fuDismissKey = 'crm_fu_dismissed_until';
        var fuIgnoredKey = 'crm_fu_ignored_ids'; // Dismiss hides this reminder stage for the session
        var fuMuteKey = 'crm_fu_dont_show'; // Don't show again hides every stage for this follow-up
        var fuActivePopupIds = [];
        var fuLastDueData = null;

        function fuSeenIds() {
            try { return JSON.parse(sessionStorage.getItem(fuSeenKey) || '[]'); } catch (e) { return []; }
        }
        function fuMarkSeen(ids) {
            try {
                var merged = fuSeenIds().concat(ids || []);
                sessionStorage.setItem(fuSeenKey, JSON.stringify(merged.slice(-300)));
            } catch (e) {}
        }
        function fuDismissed() {
            try {
                var until = parseInt(sessionStorage.getItem(fuDismissKey) || '0', 10);
                return until && Date.now() < until;
            } catch (e) { return false; }
        }
        function escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function renderFollowupNotifications(data) {
            var list = document.getElementById('notificationList');
            var countEl = document.getElementById('notificationCount');
            var sub = document.getElementById('notificationSubtitle');
            if (!list) return;

            var hiddenIds = [];
            try { hiddenIds = JSON.parse(sessionStorage.getItem('crm_fu_hidden_ids') || '[]'); } catch (e) { hiddenIds = []; }
            var overdue = (data.items || []).filter(function (i) { return i.is_overdue && hiddenIds.indexOf(i.id) === -1; });
            var today = (data.items || []).filter(function (i) { return i.is_today && hiddenIds.indexOf(i.id) === -1; });
            var soon = (data.soon || []).filter(function (i) { return hiddenIds.indexOf(i.id) === -1; });
            var notifications = data.notifications || [];
            var unreadNotifications = Number(data.notification_count || 0);
            var total = overdue.length + today.length;
            var badgeTotal = total + unreadNotifications;

            if (sub) {
                if (unreadNotifications > 0 && total > 0) {
                    sub.textContent = unreadNotifications + ' unread · ' + total + ' due follow-ups';
                } else if (unreadNotifications > 0) {
                    sub.textContent = unreadNotifications + ' unread notification' + (unreadNotifications === 1 ? '' : 's');
                } else if (total > 0) {
                    sub.textContent = total + ' due · ' + (data.counts.overdue || overdue.length) + ' overdue';
                } else {
                    sub.textContent = 'No new notifications';
                }
            }
            if (countEl) {
                if (badgeTotal > 0 && (unreadNotifications > 0 || !fuDismissed())) {
                    countEl.hidden = false;
                    countEl.textContent = badgeTotal > 99 ? '99+' : String(badgeTotal);
                } else {
                    countEl.hidden = true;
                }
            }
            var sideCount = document.getElementById('sidebarFollowupCount');
            if (sideCount) {
                if (total > 0) {
                    sideCount.hidden = false;
                    sideCount.textContent = total > 99 ? '99+' : String(total);
                } else {
                    sideCount.hidden = true;
                }
            }

            var html = '';
            function leadLine(item) {
                var parts = [item.company_name, item.lead_name].filter(function (v, i, a) { return v && a.indexOf(v) === i; });
                return parts.length ? '<small>' + escapeHtml(parts.join(' · ')) + '</small>' : '';
            }
            var feedRows = [];
            notifications.forEach(function (item) {
                var unread = !item.is_read;
                var title = item.title || 'CRM notification';
                var row = '<div class="side-notification' + (unread ? ' unread' : '') + '" data-crm-notif-id="' + escapeHtml(item.id) + '">'
                    + '<a href="' + escapeHtml(item.link || '#') + '" class="side-notification-content">'
                    + '<div class="side-notification-top"><h4>' + escapeHtml(title) + '</h4>'
                    + (unread ? '<span class="notification-dot"></span>' : '') + '</div>'
                    + '<p>' + escapeHtml(item.message || '') + '</p>'
                    + leadLine(item)
                    + '<small>' + escapeHtml(item.time_ago || '') + '</small>'
                    + '</a>'
                    + '<button type="button" class="crm-notif-del" data-crm-notif-id="' + escapeHtml(item.id) + '" title="Remove" aria-label="Delete notification">'
                    + '&times;</button></div>';
                feedRows.push({ at: item.created_at || '', html: row });
            });
            (data.chat_notifications || []).forEach(function (item) {
                var row = '<div class="side-notification unread">'
                    + '<a href="' + escapeHtml(item.link || '#') + '" class="side-notification-content">'
                    + '<div class="side-notification-top"><h4>' + escapeHtml(item.title || 'New CRM Chat Message') + '</h4>'
                    + '<span class="notification-dot"></span></div>'
                    + '<p>' + escapeHtml(item.message || '') + '</p>'
                    + leadLine(item)
                    + '<small>' + escapeHtml(item.time_ago || '') + '</small>'
                    + '</a></div>';
                feedRows.push({ at: item.created_at || '', html: row });
            });
            // CRM + chat together, newest first
            feedRows.sort(function (a, b) { return a.at < b.at ? 1 : (a.at > b.at ? -1 : 0); });
            feedRows.forEach(function (r) { html += r.html; });

            function rowHtml(item, label) {
                var title = item.company_name || item.name || ('Lead #' + item.id);
                var type = (item.follow_up_type || '').toLowerCase();
                var typeLabel = item.follow_up_type_label || (type === 'meeting' ? 'Meeting' : (type === 'call' ? 'Call' : ''));
                var meta = (item.follow_up_label || '') + (item.assigned_to ? (' · ' + item.assigned_to) : '');
                if (typeLabel) meta = typeLabel + (meta ? (' · ' + meta) : '');
                return '<div class="side-notification unread" data-fu-id="' + escapeHtml(item.id) + '">'
                    + '<a href="' + escapeHtml(item.url) + '" class="side-notification-content">'
                    + '<div class="side-notification-top"><h4>' + escapeHtml(title) + '</h4><span class="notification-dot"></span></div>'
                    + '<p>' + escapeHtml(label) + (item.lead_status ? (' · ' + escapeHtml(item.lead_status)) : '') + '</p>'
                    + '<small>' + escapeHtml(meta) + '</small>'
                    + '</a>'
                    + '<button type="button" class="fu-notif-del" data-fu-id="' + escapeHtml(item.id) + '" title="Remove" aria-label="Delete notification">'
                    + '&times;</button></div>';
            }
            overdue.slice(0, 8).forEach(function (i) { html += rowHtml(i, 'Overdue follow-up'); });
            today.slice(0, 8).forEach(function (i) { html += rowHtml(i, 'Due today'); });
            soon.slice(0, 4).forEach(function (i) { html += rowHtml(i, 'Due soon'); });

            if (!html) {
                html = '<div class="side-notification" id="notificationEmpty"><div class="side-notification-content">'
                    + '<div class="side-notification-top"><h4>No new notifications</h4></div>'
                    + '<p>You’re all caught up for now.</p></div></div>';
            }
            list.innerHTML = html;
        }

        function notifyFollowups(data) {
            if (fuDismissed()) return;
            var dueFresh = (data.due_now || []).filter(function (i) {
                return !fuIsHidden(i) && fuSeenIds().indexOf(fuStageKey(i)) === -1;
            });
            if (!dueFresh.length) return;

            var first = dueFresh[0];
            fuMarkSeen([fuStageKey(first)]);
            var name = first.company_name || first.name || 'Lead';
            var when = first.follow_up_label || 'now';
            notifySuccess(fuReminderTitle(first), name + ' · ' + when);
        }

        function fuReminderTitle(item) {
            if (item && item.is_overdue) return 'Follow-up overdue';
            if (item && item.remind_stage === '15') return 'Follow up in 15 minutes';
            if (item && item.remind_stage === '10') return 'Follow up in 10 minutes';
            if (item && item.remind_stage === '5') return 'Follow up in 5 minutes';
            return 'Time to follow up';
        }

        function fuIgnoredIds() {
            try { return JSON.parse(sessionStorage.getItem(fuIgnoredKey) || '[]'); } catch (e) { return []; }
        }
        function fuMutedIds() {
            try { return JSON.parse(localStorage.getItem(fuMuteKey) || '[]'); } catch (e) { return []; }
        }
        function fuFollowKey(item) {
            var id = parseInt(item && item.id, 10);
            if (!id) return '';
            return id + '|' + String((item && (item.follow_up_at || item.follow_up_date)) || '');
        }
        function fuStageKey(item) {
            var key = fuFollowKey(item);
            if (!key) return '';
            return key + '|' + String((item && item.remind_stage) || 'due');
        }
        function fuIgnoreKey(item) {
            return fuStageKey(item);
        }
        function fuIsHidden(item) {
            var followKey = fuFollowKey(item);
            var stageKey = fuStageKey(item);
            if (!followKey) return true;
            var ignored = fuIgnoredIds();
            return fuMutedIds().indexOf(followKey) !== -1
                || ignored.indexOf(stageKey) !== -1
                || ignored.indexOf(followKey) !== -1;
        }
        function fuIsIgnored(item, ignored) {
            return fuIsHidden(item);
        }
        function fuStoreKeys(storage, keyName, keys) {
            try {
                var current = [];
                try { current = JSON.parse(storage.getItem(keyName) || '[]'); } catch (e) { current = []; }
                var uniq = [];
                current.concat(keys || []).forEach(function (key) {
                    if (key === null || key === undefined || key === '') return;
                    if (uniq.indexOf(key) === -1) uniq.push(key);
                });
                storage.setItem(keyName, JSON.stringify(uniq.slice(-300)));
            } catch (e) {}
        }
        function fuMarkIgnored(keys) {
            fuStoreKeys(sessionStorage, fuIgnoredKey, keys);
        }
        function fuMarkMuted(keys) {
            fuStoreKeys(localStorage, fuMuteKey, keys);
        }

        function closeFollowupDueModal(dismissShown) {
            var modal = document.getElementById('followupDueModal');
            if (!modal) return;
            if (dismissShown && fuActivePopupIds.length) {
                fuMarkIgnored(fuActivePopupIds);
            }
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            fuActivePopupIds = [];
        }

        function showFollowupPopupOnce(data) {
            var modal = document.getElementById('followupDueModal');
            if (!modal) return;
            if (modal.classList.contains('show')) return;

            var dueItems = (data.due_now || []).filter(function (i) {
                return !fuIsHidden(i);
            });
            if (!dueItems.length) return;

            var items = dueItems.slice(0, 1);
            fuActivePopupIds = items.map(fuStageKey).filter(Boolean);
            fuLastDueData = data;

            var lines = items.map(function (i) {
                var title = i.company_name || i.name || ('#' + i.id);
                var tag = i.is_overdue ? 'Overdue' : (i.remind_stage === '15' ? 'In 15 min' : (i.remind_stage === '10' ? 'In 10 min' : (i.remind_stage === '5' ? 'In 5 min' : 'Due now')));
                var type = (i.follow_up_type || '').toLowerCase();
                var typeLabel = i.follow_up_type_label || (type === 'meeting' ? 'Meeting' : (type === 'call' ? 'Call' : ''));
                var meta = escapeHtml(i.follow_up_label || '');
                if (i.name) {
                    meta += (meta ? ' · ' : '') + escapeHtml(i.name);
                }
                if (i.assigned_to) {
                    meta += (meta ? ' · ' : '') + escapeHtml(i.assigned_to);
                }
                if (i.follow_up_note) {
                    meta += (meta ? '<br>' : '') + escapeHtml(i.follow_up_note);
                }
                var tagsHtml = '<span class="fu-due-tag ' + (i.is_overdue ? 'is-overdue' : 'is-today') + '">' + tag + '</span>';
                if (typeLabel) {
                    tagsHtml += '<span class="fu-due-tag ' + (type === 'meeting' ? 'is-meeting' : 'is-call') + '">'
                        + escapeHtml(typeLabel) + '</span>';
                }
                var actionsHtml = '<div class="fu-due-item-actions">'
                    + '<a class="fu-due-open-link" href="' + escapeHtml(i.url) + '">'
                    + '<i data-lucide="eye"></i><span>Open</span></a>';
                if (type === 'meeting' && i.meeting_link) {
                    actionsHtml += '<a class="fu-due-meet-link" href="' + escapeHtml(i.meeting_link)
                        + '" target="_blank" rel="noopener">'
                        + '<i data-lucide="video"></i><span>Join meeting</span></a>';
                }
                actionsHtml += '</div>';
                var rowClass = 'fu-due-item'
                    + (type === 'meeting' ? ' is-meeting-row' : '')
                    + (i.is_overdue ? ' is-overdue-row' : '');
                return '<div class="' + rowClass + '">'
                    + '<div class="fu-due-item-top">'
                    + '<div class="fu-due-item-copy">'
                    + '<strong>' + escapeHtml(title) + '</strong>'
                    + (meta ? ('<small>' + meta + '</small>') : '')
                    + '</div>'
                    + '<div class="fu-due-tags">' + tagsHtml + '</div>'
                    + '</div>'
                    + actionsHtml
                    + '</div>';
            }).join('');

            var overdueCount = items.filter(function (i) { return i.is_overdue; }).length;
            var dueCount = items.length - overdueCount;
            var countEl = document.getElementById('followupDueCount');
            var listEl = document.getElementById('followupDueList');
            var viewBtn = document.getElementById('followupDueViewBtn');
            if (countEl) {
                var only = items[0] || {};
                countEl.textContent = only.is_overdue
                    ? 'This follow-up is overdue'
                    : (only.remind_stage === '15' || only.remind_stage === '10' || only.remind_stage === '5'
                        ? fuReminderTitle(only)
                        : 'Time to follow up with this lead');
            }
            if (listEl) listEl.innerHTML = lines || '<p class="fu-due-empty">No items</p>';
            if (viewBtn) {
                if (items.length === 1 && items[0].url) {
                    viewBtn.href = items[0].url;
                } else if (overdueCount && !dueCount) {
                    viewBtn.href = data.overdue_url || @json(route('crm.followups', ['filter' => 'overdue']));
                } else {
                    viewBtn.href = data.today_url || data.list_url || @json(route('crm.followups'));
                }
            }

            if (modal.parentElement !== document.body) {
                document.body.appendChild(modal);
            }
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            if (window.lucide) lucide.createIcons();
        }

        document.addEventListener('click', function (e) {
            var muteBtn = e.target && e.target.closest ? e.target.closest('#followupDueModal [data-fu-mute]') : null;
            if (muteBtn) {
                e.preventDefault();
                var shown = ((fuLastDueData && fuLastDueData.due_now) || []).filter(function (item) {
                    return fuActivePopupIds.indexOf(fuStageKey(item)) !== -1;
                })[0];
                if (shown) fuMarkMuted([fuFollowKey(shown)]);
                closeFollowupDueModal(true);
                return;
            }
            var dismissBtn = e.target && e.target.closest ? e.target.closest('#followupDueModal [data-fu-dismiss]') : null;
            if (dismissBtn && !dismissBtn.classList.contains('fu-due-backdrop')) {
                e.preventDefault();
                closeFollowupDueModal(true);
                return;
            }
            var openLink = e.target && e.target.closest
                ? e.target.closest('#followupDueModal .fu-due-open-link, #followupDueModal .fu-due-meet-link, #followupDueViewBtn')
                : null;
            if (openLink) {
                fuMarkIgnored(fuActivePopupIds);
                return;
            }
            var bellLink = e.target && e.target.closest ? e.target.closest('.side-notification[data-fu-id] a') : null;
            if (!bellLink || !fuLastDueData) return;
            var row = bellLink.closest('.side-notification[data-fu-id]');
            var id = parseInt(row && row.getAttribute('data-fu-id') || '0', 10);
            var items = (fuLastDueData.due_now || []).concat(fuLastDueData.items || []);
            var item = items.filter(function (entry) { return parseInt(entry.id, 10) === id; })[0];
            if (item) fuMarkIgnored([fuStageKey(item)]);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var modal = document.getElementById('followupDueModal');
            if (modal && modal.classList.contains('show')) closeFollowupDueModal(true);
        });

        // Instant popup for new approval notices (approved / rejected / pending approval)
        var approvalPoppedKey = 'crm_approval_popped_ids';
        function popApprovalNotices(items) {
            var popped = [];
            try { popped = JSON.parse(localStorage.getItem(approvalPoppedKey) || '[]'); } catch (e) { popped = []; }
            var recentFrom = Date.now() - 30 * 60 * 1000;
            var fresh = (items || []).filter(function (item) {
                var created = Date.parse(item.created_at || '') || 0;
                return item.is_approval && !item.is_read && created >= recentFrom && popped.indexOf(item.id) === -1;
            });
            if (!fresh.length) return;

            var item = fresh[0];
            try { localStorage.setItem(approvalPoppedKey, JSON.stringify(popped.concat(fresh.map(function (i) { return i.id; })).slice(-200))); } catch (e) {}

            var colors = { approved: '#16a34a', rejected: '#dc2626', pending: '#d97706' };
            var color = colors[item.status] || '#075db5';
            var html = '<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;color:#fff;background:' + color + ';">'
                + escapeHtml(item.status_label || 'Update') + '</span>'
                + '<p style="margin:10px 0 0;font-size:13px;color:#334155;line-height:1.5;">' + escapeHtml(item.message || '') + '</p>'
                + (fresh.length > 1 ? '<p style="margin:6px 0 0;font-size:12px;color:#64748b;">+' + (fresh.length - 1) + ' more in notifications</p>' : '');

            if (typeof Swal === 'undefined') {
                notifySuccess(item.title || 'Approval update', item.message || '');
                return;
            }
            Swal.fire({
                icon: item.status === 'approved' ? 'success' : (item.status === 'rejected' ? 'error' : 'info'),
                title: item.title || 'Approval update',
                html: html,
                toast: true,
                position: 'top-end',
                showConfirmButton: !!item.link,
                confirmButtonText: 'View',
                showCloseButton: true,
                timer: 15000,
                timerProgressBar: true
            }).then(function (result) {
                if (result.isConfirmed && item.link) window.location.href = item.link;
            });
        }

        function pollFollowups() {
            fetch(fuPollUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function (res) { return res.json(); }).then(function (data) {
                if (!data || !data.success) return;
                fuLastDueData = data;
                renderFollowupNotifications(data);
                notifyFollowups(data);
                showFollowupPopupOnce(data);
                popApprovalNotices(data.notifications);
            }).catch(function () {});
        }

        var markReadBtn = document.getElementById('notificationMarkRead');
        var crmNotificationReadUrl = @json(route('crm.notifications.read'));
        var crmNotificationDeleteUrl = @json(route('crm.notifications.delete'));

        function postCrmNotificationAction(url, payload) {
            var token = document.querySelector('meta[name="csrf-token"]');
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : ''
                },
                body: JSON.stringify(payload || {})
            }).then(function (res) {
                return res.json().then(function (data) {
                    if (!res.ok || !data || !data.success) {
                        throw new Error((data && data.message) || 'Could not update notifications.');
                    }
                    return data;
                });
            });
        }

        if (markReadBtn) {
            markReadBtn.addEventListener('click', function () {
                postCrmNotificationAction(crmNotificationReadUrl, {})
                    .catch(function (error) {
                        notifySuccess('Notification update failed', error.message || 'Please try again.');
                    });
                try {
                    sessionStorage.setItem(fuDismissKey, String(Date.now() + (2 * 60 * 60 * 1000)));
                } catch (e) {}
                var countEl = document.getElementById('notificationCount');
                if (countEl) countEl.hidden = true;
                var list = document.getElementById('notificationList');
                if (list) {
                    list.querySelectorAll('.side-notification.unread').forEach(function (el) { el.remove(); });
                    if (!list.querySelector('.side-notification')) {
                        list.innerHTML = '<div class="side-notification" id="notificationEmpty"><div class="side-notification-content">'
                            + '<div class="side-notification-top"><h4>No new notifications</h4></div>'
                            + '<p>You’re all caught up for now.</p></div></div>';
                    }
                }
            });
        }

        // Per-item remove (hide for this browser session + sync ids)
        document.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest ? e.target.closest('.fu-notif-del') : null;
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt(btn.getAttribute('data-fu-id') || '0', 10);
            if (!id) return;
            try {
                var hidden = JSON.parse(sessionStorage.getItem('crm_fu_hidden_ids') || '[]');
                if (hidden.indexOf(id) === -1) hidden.push(id);
                sessionStorage.setItem('crm_fu_hidden_ids', JSON.stringify(hidden.slice(-300)));
            } catch (err) {}
            var row = btn.closest('.side-notification');
            if (row) row.remove();
            var list = document.getElementById('notificationList');
            if (list && !list.querySelector('.side-notification.unread')) {
                list.innerHTML = '<div class="side-notification" id="notificationEmpty"><div class="side-notification-content">'
                    + '<div class="side-notification-top"><h4>No new notifications</h4></div>'
                    + '<p>You’re all caught up for now.</p></div></div>';
                var countEl = document.getElementById('notificationCount');
                if (countEl) countEl.hidden = true;
            }
        });

        document.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest ? e.target.closest('.crm-notif-del') : null;
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt(btn.getAttribute('data-crm-notif-id') || '0', 10);
            if (!id) return;
            postCrmNotificationAction(crmNotificationDeleteUrl, { id: id })
                .then(function () {
                    var row = btn.closest('.side-notification');
                    if (row) row.remove();
                    pollFollowups();
                })
                .catch(function (error) {
                    notifySuccess('Notification delete failed', error.message || 'Please try again.');
                });
        });

        window.crmPollNow = pollFollowups;
        pollFollowups();
        setInterval(pollFollowups, 15000);

        var bulkBar = document.getElementById('bulkActionBar');
        var downloadBtn = document.getElementById('downloadListBtn');
        var deleteBtn = document.getElementById('deleteLeadsBtn');

        function selectedLeadBoxes() {
            return document.querySelectorAll('input[name="selected_leads[]"]:checked');
        }

        function postSelectedLeads(url) {
            var boxes = selectedLeadBoxes();
            if (!boxes.length) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: 'Select at least one lead.' });
                } else {
                    alert('Select at least one lead.');
                }
                return;
            }
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            var token = document.querySelector('meta[name="csrf-token"]');
            if (token) {
                var csrf = document.createElement('input');
                csrf.type = 'hidden';
                csrf.name = '_token';
                csrf.value = token.getAttribute('content');
                form.appendChild(csrf);
            }
            boxes.forEach(function (box) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'lead_ids[]';
                input.value = box.value;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        }

        function replaceButton(button) {
            if (!button || !button.parentNode) {
                return null;
            }
            var clone = button.cloneNode(true);
            button.parentNode.replaceChild(clone, button);
            return clone;
        }

        downloadBtn = replaceButton(downloadBtn);
        deleteBtn = replaceButton(deleteBtn);

        if (downloadBtn && bulkBar) {
            downloadBtn.addEventListener('click', function () {
                postSelectedLeads(bulkBar.getAttribute('data-download-url'));
            });
        }

        if (deleteBtn && bulkBar) {
            deleteBtn.addEventListener('click', function () {
                var count = selectedLeadBoxes().length;
                if (!count) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'warning', title: 'Select at least one lead.' });
                    } else {
                        alert('Select at least one lead.');
                    }
                    return;
                }
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Delete ' + count + ' lead(s)?',
                        showCancelButton: true,
                        confirmButtonText: 'Delete',
                        confirmButtonColor: '#dc2626'
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            postSelectedLeads(bulkBar.getAttribute('data-delete-url'));
                        }
                    });
                    return;
                }
                if (confirm('Delete ' + count + ' lead(s)?')) {
                    postSelectedLeads(bulkBar.getAttribute('data-delete-url'));
                }
            });
        }

        var sendEmailSource = document.getElementById('sendQuotationEmails');
        var sendEmailList = document.getElementById('sendEmailChipList');
        var sendEmailInput = document.getElementById('sendEmailChipInput');
        var sendEmailBox = document.getElementById('sendEmailChipBox');
        var sendEmailSuggest = document.getElementById('sendEmailSuggest');
        var sendCcSource = document.getElementById('sendQuotationCc');
        var sendCcList = document.getElementById('sendCcChipList');
        var sendCcInput = document.getElementById('sendCcChipInput');
        var sendCcBox = document.getElementById('sendCcChipBox');
        var sendCcSuggest = document.getElementById('sendCcSuggest');
        var sendQuoteModal = document.getElementById('sendQuotationModal');
        var sendQuoteForm = document.getElementById('sendQuotationForm');
        var sendPrimaryEmail = document.getElementById('sendQuotationPrimaryEmail');
        var gmailContacts = @json($gmailContacts);
        var suggestIndex = -1;
        var ccSuggestIndex = -1;

        function lockedSendEmail() {
            return String(sendPrimaryEmail && sendPrimaryEmail.value ? sendPrimaryEmail.value : '').trim().toLowerCase();
        }

        function withLockedEmail(emails) {
            var locked = lockedSendEmail();
            emails = emails.filter(function (item) { return item && item !== locked; });
            if (locked && locked.indexOf('@') !== -1) {
                emails.unshift(locked);
            }
            return emails;
        }

        function parseSendEmails(raw) {
            return String(raw || '')
                .split(/[\s,;]+/)
                .map(function (item) { return item.trim().toLowerCase(); })
                .filter(function (item, index, arr) {
                    return item.indexOf('@') !== -1 && arr.indexOf(item) === index;
                });
        }

        function currentSendEmails() {
            return withLockedEmail(parseSendEmails(sendEmailSource ? sendEmailSource.value : ''));
        }

        function syncSendEmailSource(emails) {
            if (sendEmailSource) {
                sendEmailSource.value = withLockedEmail(emails).join('\n');
            }
        }

        function hideSuggest() {
            if (sendEmailSuggest) {
                sendEmailSuggest.hidden = true;
                sendEmailSuggest.innerHTML = '';
            }
            suggestIndex = -1;
        }

        function hideCcSuggest() {
            if (sendCcSuggest) {
                sendCcSuggest.hidden = true;
                sendCcSuggest.innerHTML = '';
            }
            ccSuggestIndex = -1;
        }

        function currentCcEmails() {
            return parseSendEmails(sendCcSource ? sendCcSource.value : '');
        }

        function syncCcSource(emails) {
            if (sendCcSource) {
                sendCcSource.value = emails.join('\n');
            }
        }

        function markTeamPicks() {
            var selected = currentCcEmails();
            document.querySelectorAll('.gmail-team-chip').forEach(function (btn) {
                btn.classList.toggle('is-added', selected.indexOf(btn.dataset.email) !== -1);
            });
        }

        function renderCcChips() {
            if (!sendCcList || !sendCcSource) {
                return;
            }
            var emails = currentCcEmails();
            syncCcSource(emails);
            sendCcList.innerHTML = '';
            emails.forEach(function (email) {
                var info = contactFor(email);
                var chip = document.createElement('span');
                chip.className = 'gmail-chip';
                chip.innerHTML = '<span class="gmail-chip-avatar"></span><span class="gmail-chip-text"></span><button type="button" aria-label="Remove">&times;</button>';
                chip.querySelector('.gmail-chip-avatar').textContent = String(info.name || email).charAt(0).toUpperCase();
                chip.querySelector('.gmail-chip-text').textContent = info.name && info.name !== email ? info.name : email;
                chip.title = email;
                chip.querySelector('button').addEventListener('click', function (e) {
                    e.stopPropagation();
                    syncCcSource(emails.filter(function (item) { return item !== email; }));
                    renderCcChips();
                    if (sendCcInput) sendCcInput.focus();
                });
                sendCcList.appendChild(chip);
            });
            markTeamPicks();
        }

        function addCcEmails(raw) {
            var next = parseSendEmails(currentCcEmails().join('\n') + '\n' + raw)
                .filter(function (email) { return currentSendEmails().indexOf(email) === -1; });
            syncCcSource(next);
            renderCcChips();
            hideCcSuggest();
        }

        function showCcSuggest(query) {
            if (!sendCcSuggest) {
                return;
            }
            query = String(query || '').trim().toLowerCase();
            var selected = currentCcEmails().concat(currentSendEmails());
            var matches = gmailContacts.filter(function (row) {
                if (selected.indexOf(row.email) !== -1) {
                    return false;
                }
                if (!query) {
                    return false;
                }
                return String(row.email).indexOf(query) !== -1
                    || String(row.name || '').toLowerCase().indexOf(query) !== -1
                    || String(row.meta || '').toLowerCase().indexOf(query) !== -1;
            }).slice(0, 8);
            sendCcSuggest.innerHTML = '';
            if (!matches.length) {
                hideCcSuggest();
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
                    addCcEmails(row.email);
                    sendCcInput.value = '';
                    sendCcInput.focus();
                });
                sendCcSuggest.appendChild(btn);
            });
            ccSuggestIndex = 0;
            sendCcSuggest.hidden = false;
        }

        function contactFor(email) {
            return gmailContacts.find(function (row) {
                return String(row.email).toLowerCase() === String(email).toLowerCase();
            }) || { email: email, name: email, meta: '' };
        }

        function renderSendEmailChips() {
            if (!sendEmailList || !sendEmailSource) {
                return;
            }
            var emails = currentSendEmails();
            syncSendEmailSource(emails);
            sendEmailList.innerHTML = '';
            emails.forEach(function (email) {
                var info = contactFor(email);
                var chip = document.createElement('span');
                var isLocked = email === lockedSendEmail();
                chip.className = isLocked ? 'gmail-chip gmail-chip-locked' : 'gmail-chip';
                chip.innerHTML = '<span class="gmail-chip-avatar"></span><span class="gmail-chip-text"></span>' + (isLocked ? '' : '<button type="button" aria-label="Remove">&times;</button>');
                chip.querySelector('.gmail-chip-avatar').textContent = String(info.name || email).charAt(0).toUpperCase();
                chip.querySelector('.gmail-chip-text').textContent = info.name && info.name !== email ? info.name : email;
                chip.title = isLocked ? email + ' (required)' : email;
                var removeBtn = chip.querySelector('button');
                if (removeBtn) {
                    removeBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        syncSendEmailSource(emails.filter(function (item) { return item !== email; }));
                        renderSendEmailChips();
                        if (sendEmailInput) sendEmailInput.focus();
                    });
                }
                sendEmailList.appendChild(chip);
            });
        }

        function addSendEmails(raw) {
            var next = parseSendEmails(currentSendEmails().join('\n') + '\n' + raw);
            syncSendEmailSource(next);
            renderSendEmailChips();
            hideSuggest();
        }

        function showSuggest(query) {
            if (!sendEmailSuggest) {
                return;
            }
            query = String(query || '').trim().toLowerCase();
            var selected = currentSendEmails();
            var matches = gmailContacts.filter(function (row) {
                if (selected.indexOf(row.email) !== -1) {
                    return false;
                }
                if (!query) {
                    return false;
                }
                return String(row.email).indexOf(query) !== -1 || String(row.name || '').toLowerCase().indexOf(query) !== -1;
            }).slice(0, 8);
            sendEmailSuggest.innerHTML = '';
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
                btn.querySelector('small').textContent = row.email;
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    addSendEmails(row.email);
                    sendEmailInput.value = '';
                    sendEmailInput.focus();
                });
                sendEmailSuggest.appendChild(btn);
            });
            suggestIndex = 0;
            sendEmailSuggest.hidden = false;
        }

        function pickSuggest(dir) {
            var items = sendEmailSuggest ? sendEmailSuggest.querySelectorAll('button') : [];
            if (!items.length) {
                return;
            }
            suggestIndex = (suggestIndex + dir + items.length) % items.length;
            items.forEach(function (item, i) {
                item.classList.toggle('active', i === suggestIndex);
            });
        }

        if (sendEmailInput) {
            sendEmailInput.addEventListener('keydown', function (e) {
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
                    var active = sendEmailSuggest && !sendEmailSuggest.hidden
                        ? sendEmailSuggest.querySelector('button.active')
                        : null;
                    if (active) {
                        e.preventDefault();
                        addSendEmails(active.dataset.email);
                        sendEmailInput.value = '';
                        return;
                    }
                    if (sendEmailInput.value.trim()) {
                        e.preventDefault();
                        addSendEmails(sendEmailInput.value);
                        sendEmailInput.value = '';
                    }
                }
                if (e.key === 'Backspace' && !sendEmailInput.value) {
                    var emails = currentSendEmails();
                    if (emails.length && emails[emails.length - 1] !== lockedSendEmail()) {
                        emails.pop();
                        syncSendEmailSource(emails);
                        renderSendEmailChips();
                    }
                }
            });
            sendEmailInput.addEventListener('input', function () {
                showSuggest(sendEmailInput.value);
            });
            sendEmailInput.addEventListener('blur', function () {
                setTimeout(function () {
                    if (sendEmailInput.value.trim() && sendEmailInput.value.indexOf('@') !== -1) {
                        addSendEmails(sendEmailInput.value);
                        sendEmailInput.value = '';
                    }
                    hideSuggest();
                }, 120);
            });
            sendEmailInput.addEventListener('paste', function (e) {
                var text = (e.clipboardData || window.clipboardData).getData('text');
                if (text && /[@,;\s]/.test(text)) {
                    e.preventDefault();
                    addSendEmails(text);
                    sendEmailInput.value = '';
                }
            });
        }
        if (sendEmailBox && sendEmailInput) {
            sendEmailBox.addEventListener('click', function () {
                sendEmailInput.focus();
            });
        }
        if (sendCcInput) {
            sendCcInput.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    var items = sendCcSuggest ? sendCcSuggest.querySelectorAll('button') : [];
                    if (!items.length) return;
                    ccSuggestIndex = (ccSuggestIndex + 1 + items.length) % items.length;
                    items.forEach(function (item, i) { item.classList.toggle('active', i === ccSuggestIndex); });
                    return;
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    var upItems = sendCcSuggest ? sendCcSuggest.querySelectorAll('button') : [];
                    if (!upItems.length) return;
                    ccSuggestIndex = (ccSuggestIndex - 1 + upItems.length) % upItems.length;
                    upItems.forEach(function (item, i) { item.classList.toggle('active', i === ccSuggestIndex); });
                    return;
                }
                if (e.key === 'Enter' || e.key === 'Tab' || e.key === ',') {
                    var active = sendCcSuggest && !sendCcSuggest.hidden
                        ? sendCcSuggest.querySelector('button.active')
                        : null;
                    if (active) {
                        e.preventDefault();
                        addCcEmails(active.dataset.email);
                        sendCcInput.value = '';
                        return;
                    }
                    if (sendCcInput.value.trim()) {
                        e.preventDefault();
                        addCcEmails(sendCcInput.value);
                        sendCcInput.value = '';
                    }
                }
                if (e.key === 'Backspace' && !sendCcInput.value) {
                    var emails = currentCcEmails();
                    if (emails.length) {
                        emails.pop();
                        syncCcSource(emails);
                        renderCcChips();
                    }
                }
            });
            sendCcInput.addEventListener('input', function () {
                showCcSuggest(sendCcInput.value);
            });
            sendCcInput.addEventListener('blur', function () {
                setTimeout(function () {
                    if (sendCcInput.value.trim() && sendCcInput.value.indexOf('@') !== -1) {
                        addCcEmails(sendCcInput.value);
                        sendCcInput.value = '';
                    }
                    hideCcSuggest();
                }, 120);
            });
            sendCcInput.addEventListener('paste', function (e) {
                var text = (e.clipboardData || window.clipboardData).getData('text');
                if (text && /[@,;\s]/.test(text)) {
                    e.preventDefault();
                    addCcEmails(text);
                    sendCcInput.value = '';
                }
            });
        }
        if (sendCcBox && sendCcInput) {
            sendCcBox.addEventListener('click', function () {
                sendCcInput.focus();
            });
        }
        document.querySelectorAll('.gmail-team-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var email = btn.dataset.email;
                if (currentCcEmails().indexOf(email) !== -1) {
                    syncCcSource(currentCcEmails().filter(function (item) { return item !== email; }));
                    renderCcChips();
                    return;
                }
                addCcEmails(email);
            });
        });
        if (sendQuoteForm) {
            var invoiceSending = false;
            sendQuoteForm.addEventListener('submit', function (e) {
                var sendBtn = sendQuoteForm.querySelector('button[type="submit"]');
                if (invoiceSending) {
                    e.preventDefault();
                    return;
                }
                if (sendEmailInput && sendEmailInput.value.trim()) {
                    addSendEmails(sendEmailInput.value);
                    sendEmailInput.value = '';
                }
                if (sendCcInput && sendCcInput.value.trim()) {
                    addCcEmails(sendCcInput.value);
                    sendCcInput.value = '';
                }
                invoiceSending = true;
                window.setTimeout(function () {
                    if (!sendBtn) return;
                    sendBtn.disabled = true;
                    sendBtn.textContent = 'Sending...';
                }, 0);
            });
        }
        if (sendQuoteModal) {
            new MutationObserver(function () {
                if (sendQuoteModal.classList.contains('active')) {
                    if (sendCcSource) {
                        sendCcSource.value = '';
                    }
                    renderSendEmailChips();
                    renderCcChips();
                    hideSuggest();
                    hideCcSuggest();
                    if (sendEmailInput) {
                        sendEmailInput.focus();
                    }
                }
            }).observe(sendQuoteModal, { attributes: true, attributeFilter: ['class'] });
        }
    });
</script>

@if ((auth('crm')->check() || (int) session('userId') > 0) && config('services.firebase_crm.web.api_key') && config('services.firebase_crm.web.vapid_key'))
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js"></script>
<script>
    // Browser push (FCM): register this browser so the CRM user gets notifications when the tab is closed.
    (function () {
        if (!('serviceWorker' in navigator) || !('Notification' in window) || !window.firebase) return;

        var deviceId = localStorage.getItem('crm_push_device_id');
        if (!deviceId) {
            deviceId = 'web-' + Math.random().toString(36).slice(2) + Date.now().toString(36);
            localStorage.setItem('crm_push_device_id', deviceId);
        }

        function saveToken(token) {
            var csrf = document.querySelector('meta[name="csrf-token"]');
            return fetch(@json(route('crm.device-token.store')), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                },
                body: JSON.stringify({
                    device_id: deviceId,
                    fcm_token: token,
                    platform: 'web',
                    device_name: (navigator.userAgent || 'Browser').slice(0, 110)
                })
            });
        }

        function startPush() {
            firebase.initializeApp({
                apiKey: @json(config('services.firebase_crm.web.api_key')),
                projectId: @json(config('services.firebase_crm.project_id')),
                messagingSenderId: @json(config('services.firebase_crm.web.sender_id')),
                appId: @json(config('services.firebase_crm.web.app_id'))
            });
            var messaging = firebase.messaging();
            // CRM tab is in front: show an in-page toast (the OS popup only appears in the background).
            messaging.onMessage(function (payload) {
                var d = (payload && payload.data) || {};
                if (['quotation_decision', 'invoice_decision', 'discount_decision', 'discount_approval'].indexOf(d.type) !== -1
                    && typeof window.crmPollNow === 'function') {
                    window.crmPollNow();
                    return;
                }
                var n = (payload && payload.notification) || {};
                var title = n.title || 'Tizzy CRM';
                var body = n.body || '';
                if (typeof window.showCrmToast === 'function') {
                    window.showCrmToast(title, body);
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info', title: title, text: body, toast: true, position: 'top-end',
                        showConfirmButton: false, showCloseButton: true, timer: 8000, timerProgressBar: true
                    });
                }
            });
            navigator.serviceWorker.register(@json(route('crm.firebase-sw', [], false)), { scope: '/crm/' })
                .then(function (registration) {
                    return messaging.getToken({
                        vapidKey: @json(config('services.firebase_crm.web.vapid_key')),
                        serviceWorkerRegistration: registration
                    });
                })
                .then(function (token) { if (token) return saveToken(token); })
                .catch(function () {});
        }

        if (Notification.permission === 'granted') {
            startPush();
        } else if (Notification.permission === 'default') {
            // Ask after the first click so browsers do not block the prompt.
            document.addEventListener('click', function ask() {
                document.removeEventListener('click', ask);
                Notification.requestPermission().then(function (p) { if (p === 'granted') startPush(); });
            });
        }
    })();
</script>
@endif

</body>

</html>
