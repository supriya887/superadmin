@php
    $file = $attachment ?? ['exists' => false];
    $logo = $logo ?? \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::logoPayload();
    $maxMb = $maxMb ?? 30;
    $logoMaxMb = $logoMaxMb ?? 2;
    $btnStyle = 'display: inline-flex; align-items: center; justify-content: center; padding: 8px 14px; border-radius: 6px; border: none; background: #e2e8f0; color: #0f172a; font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2;';
    $logoName = $logo['name'] ?? 'logo.png';
    $logoUrl = $logo['url'] ?? '';
    $logoMetaParts = [];
    if (!empty($logo['source'])) {
        $logoMetaParts[] = $logo['source'];
    }
    if (!empty($logo['updated_at'])) {
        $logoMetaParts[] = 'Updated ' . $logo['updated_at'];
    }
    $logoMeta = implode(' · ', $logoMetaParts);
@endphp

{{-- Company logo (quotations, invoices, emails, CRM header) --}}
<div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7; margin-bottom: 18px;">
    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #0f172a;">Company logo</h3>
    <p style="margin: 0 0 8px; font-size: 13px; color: #64748b; line-height: 1.5;">
        Used on quotations, invoices, CRM emails, and the CRM header. PNG / JPG / GIF / WebP, max <strong>{{ $logoMaxMb }} MB</strong>.
    </p>

    <div style="margin: 18px 0; padding: 14px 16px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 14px;">
            <div style="width: 120px; height: 56px; border-radius: 8px; background: #fff; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 6px;">
                <img id="companyLogoPreview"
                    src="{{ $logoUrl }}"
                    alt="Company logo"
                    data-original-src="{{ $logoUrl }}"
                    style="max-width: 100%; max-height: 100%; object-fit: contain;{{ $logoUrl === '' ? ' display:none;' : '' }}">
            </div>
            <div>
                <div id="companyLogoName" style="font-size: 13px; font-weight: 600; color: #0f172a;"
                    data-original-name="{{ $logoName }}">{{ $logoName }}</div>
                <div id="companyLogoMeta" style="font-size: 12px; color: #64748b; margin-top: 4px;"
                    data-original-meta="{{ $logoMeta }}">{{ $logoMeta }}</div>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px;">
            @if (!empty($logo['is_custom']))
                <form method="POST" action="{{ route('crm.company-profile.logo.destroy') }}" onsubmit="return confirm('Remove custom logo and use default?');" style="margin: 0;">
                    @csrf
                    <button type="submit" style="{{ $btnStyle }}">Remove</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('crm.company-profile.logo.update') }}" enctype="multipart/form-data">
        @csrf
        <label style="display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;">
            {{ !empty($logo['is_custom']) ? 'Replace logo' : 'Upload logo' }}
        </label>
        <input type="file" id="companyLogoInput" name="company_logo" accept="image/png,image/jpeg,image/gif,image/webp,.png,.jpg,.jpeg,.gif,.webp" required
            style="display: block; width: 100%; max-width: 420px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;">
        @error('company_logo')
            <p style="margin: 8px 0 0; font-size: 12px; color: #dc2626;">{{ $message }}</p>
        @enderror
        <button type="submit"
            style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
            Save company logo
        </button>
    </form>
</div>

{{-- Company bank details (all invoices) --}}
@php
    $bank = $bank ?? \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::bankDetails();
    $bankInput = 'display: block; width: 100%; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;';
    $bankLabel = 'display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;';
@endphp
<div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7; margin-bottom: 18px;">
    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #0f172a;">Company bank details</h3>
    <p style="margin: 0 0 18px; font-size: 13px; color: #64748b; line-height: 1.5;">
        Shown under "Company's Bank Details" on all invoices (CRM tax / proforma invoices, order invoices, PO tax invoices).
        @if (empty($bank['is_custom']))
            <br><strong>Not saved yet</strong> — invoices currently use the default values below.
        @elseif (!empty($bank['updated_at']))
            <br>Updated {{ $bank['updated_at'] }}
        @endif
    </p>

    <form method="POST" action="{{ route('crm.company-profile.bank.update') }}">
        @csrf
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; max-width: 860px;">
            <div>
                <label style="{{ $bankLabel }}">Bank Name <span style="color: #ef4444;">*</span></label>
                <input type="text" name="bank_name" maxlength="120" required value="{{ old('bank_name', $bank['bank_name']) }}" style="{{ $bankInput }}">
            </div>
            <div>
                <label style="{{ $bankLabel }}">Account No. <span style="color: #ef4444;">*</span></label>
                <input type="text" name="account_no" maxlength="40" required value="{{ old('account_no', $bank['account_no']) }}" style="{{ $bankInput }}">
            </div>
            <div>
                <label style="{{ $bankLabel }}">Branch <span style="color: #ef4444;">*</span></label>
                <input type="text" name="branch" maxlength="120" required value="{{ old('branch', $bank['branch']) }}" style="{{ $bankInput }}">
            </div>
            <div>
                <label style="{{ $bankLabel }}">IFSC <span style="color: #ef4444;">*</span></label>
                <input type="text" name="ifsc" maxlength="11" required value="{{ old('ifsc', $bank['ifsc']) }}" style="{{ $bankInput }} text-transform: uppercase;">
            </div>
        </div>
        @foreach (['bank_name', 'account_no', 'branch', 'ifsc'] as $bankField)
            @error($bankField)
                <p style="margin: 8px 0 0; font-size: 12px; color: #dc2626;">{{ $message }}</p>
            @enderror
        @endforeach
        <button type="submit"
            style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
            Save bank details
        </button>
    </form>
</div>

{{-- Company profile PDF --}}
<div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #0f172a;">Company profile PDF</h3>
    <p style="margin: 0 0 8px; font-size: 13px; color: #64748b; line-height: 1.5;">
        This is the PDF attached on quotation / invoice emails. Replace it below (max <strong>{{ $maxMb }} MB</strong>).
    </p>

    @if (!empty($file['exists']))
        <div style="margin: 18px 0; padding: 14px 16px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <div>
                <div style="font-size: 13px; font-weight: 600; color: #0f172a;">{{ $file['name'] ?: 'Company-Profile.pdf' }}</div>
                <div style="font-size: 12px; color: #64748b; margin-top: 4px;">
                    @if (!empty($file['source']))
                        {{ $file['source'] }}
                        ·
                    @endif
                    @if (!empty($file['size_label']))
                        {{ $file['size_label'] }}
                    @elseif (!empty($file['size']))
                        {{ number_format(((int) $file['size']) / 1048576, 1) }} MB
                    @endif
                    @if (!empty($file['updated_at']))
                        · Updated {{ $file['updated_at'] }}
                    @endif
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                @if (!empty($file['url']))
                    <a href="{{ $file['url'] }}" target="_blank" rel="noopener" style="{{ $btnStyle }}">
                        View PDF
                    </a>
                @endif
                @if (!empty($file['is_custom']))
                    <form method="POST" action="{{ route('crm.company-profile.destroy') }}" onsubmit="return confirm('Remove custom PDF and use default brochure?');" style="margin: 0;">
                        @csrf
                        <button type="submit" style="{{ $btnStyle }}">
                            Remove
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @else
        <div style="margin: 18px 0; padding: 14px 16px; border: 1px dashed #cbd5e1; border-radius: 10px; color: #64748b; font-size: 13px;">
            No company profile PDF found for email. Upload one below.
        </div>
    @endif

    <form method="POST" action="{{ route('crm.company-profile.update') }}" enctype="multipart/form-data">
        @csrf
        <label style="display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;">
            {{ !empty($file['exists']) ? 'Replace PDF' : 'Upload PDF' }} <span style="color: #ef4444;">*</span>
        </label>
        <input type="file" name="company_profile" accept="application/pdf,.pdf" required
            style="display: block; width: 100%; max-width: 420px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;">
        <p style="margin: 8px 0 0; font-size: 12px; color: #94a3b8;">PDF only, max {{ $maxMb }}MB.</p>
        <button type="submit"
            style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
            Save company profile PDF
        </button>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var addBtn = document.querySelector('.page-header button[onclick="openAddModal()"]');
        if (addBtn) addBtn.style.display = 'none';
        if (typeof lucide !== 'undefined') lucide.createIcons();

        var input = document.getElementById('companyLogoInput');
        var preview = document.getElementById('companyLogoPreview');
        var nameEl = document.getElementById('companyLogoName');
        var metaEl = document.getElementById('companyLogoMeta');
        if (!input || !preview) return;

        var objectUrl = null;
        input.addEventListener('change', function () {
            var file = input.files && input.files[0] ? input.files[0] : null;
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
            if (!file) {
                var original = preview.getAttribute('data-original-src') || '';
                if (original) {
                    preview.src = original;
                    preview.style.display = '';
                } else {
                    preview.removeAttribute('src');
                    preview.style.display = 'none';
                }
                if (nameEl) nameEl.textContent = nameEl.getAttribute('data-original-name') || 'logo.png';
                if (metaEl) metaEl.textContent = metaEl.getAttribute('data-original-meta') || '';
                return;
            }

            if (!file.type || file.type.indexOf('image/') !== 0) {
                alert('Please choose an image file (PNG, JPG, GIF, or WebP).');
                input.value = '';
                return;
            }

            // Preview the exact selected file (not a cached server URL)
            objectUrl = URL.createObjectURL(file);
            preview.src = objectUrl;
            preview.style.display = '';
            if (nameEl) nameEl.textContent = file.name;
            if (metaEl) {
                var kb = Math.max(1, Math.round(file.size / 1024));
                metaEl.textContent = 'Selected preview · ' + kb + ' KB (not saved yet)';
            }
        });
    });
</script>
