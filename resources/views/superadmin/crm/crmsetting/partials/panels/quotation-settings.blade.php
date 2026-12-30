@php
    $settings = $quotationSettings ?? \App\Models\Quotation::validitySettings();
    $maxDays = \App\Models\Quotation::MAX_VALIDITY_DAYS;
    $labelStyle = 'display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;';
    $inputStyle = 'display: block; width: 100%; max-width: 220px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;';
    $hintStyle = 'margin: 6px 0 0; font-size: 12px; color: #94a3b8;';
@endphp

<div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #0f172a;">Quotation &amp; invoice defaults</h3>
    <p style="margin: 0 0 18px; font-size: 13px; color: #64748b; line-height: 1.5;">
        New quotations get this validity automatically. Users with the <strong>Change Quotation Validity</strong> permission can change it per quotation.
    </p>

    <form method="POST" action="{{ route('crm.quotation-settings.update') }}">
        @csrf
        <div style="display: flex; gap: 24px; flex-wrap: wrap;">
            <div>
                <label style="{{ $labelStyle }}">Default quotation validity (days) <span style="color: #ef4444;">*</span></label>
                <input type="number" name="quotation_validity_days" min="1" max="{{ $maxDays }}" required
                    value="{{ old('quotation_validity_days', $settings['quotation_validity_days']) }}" style="{{ $inputStyle }}">
                <p style="{{ $hintStyle }}">e.g. 15 or 30. Expiry date = quotation date + these days.</p>
            </div>
            <div>
                <label style="{{ $labelStyle }}">Invoice payment due (days) <span style="color: #ef4444;">*</span></label>
                <input type="number" name="invoice_payment_due_days" min="0" max="{{ $maxDays }}" required
                    value="{{ old('invoice_payment_due_days', $settings['invoice_payment_due_days']) }}" style="{{ $inputStyle }}">
                <p style="{{ $hintStyle }}">Payment due date = invoice date + these days.</p>
            </div>
        </div>
        @if (!empty($settings['updated_at']))
            <p style="{{ $hintStyle }} margin-top: 14px;">Last updated {{ $settings['updated_at'] }}</p>
        @endif
        <button type="submit"
            style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
            Save settings
        </button>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var addBtn = document.querySelector('.page-header button[onclick="openAddModal()"]');
        if (addBtn) addBtn.style.display = 'none';
    });
</script>
