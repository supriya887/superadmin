@php
    $file = $attachment ?? ['exists' => false];
@endphp

<div class="common-table-card" style="padding: 22px 24px; border-radius: 12px; background: #fff; border: 1px solid #edf2f7;">
    <p style="margin: 0 0 8px; font-size: 13px; color: #64748b; line-height: 1.5;">
        Update the <strong>Company Profile PDF</strong> that is attached on quotation / invoice emails.
        This only replaces the PDF file — it does not change other CRM settings.
    </p>

    @if (!empty($file['exists']))
        <div style="margin: 18px 0; padding: 14px 16px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <div>
                <div style="font-size: 13px; font-weight: 600; color: #0f172a;">{{ $file['name'] ?: 'Company-Profile.pdf' }}</div>
                <div style="font-size: 12px; color: #64748b; margin-top: 4px;">
                    @if (!empty($file['size']))
                        {{ number_format(((int) $file['size']) / 1024, 1) }} KB
                    @endif
                    @if (!empty($file['updated_at']))
                        · Updated {{ $file['updated_at'] }}
                    @endif
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                @php
                    $btnStyle = 'display: inline-flex; align-items: center; justify-content: center; padding: 8px 14px; border-radius: 6px; border: none; background: #e2e8f0; color: #0f172a; font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2;';
                @endphp
                @if (!empty($file['url']))
                    <a href="{{ $file['url'] }}" target="_blank" rel="noopener" style="{{ $btnStyle }}">
                        View PDF
                    </a>
                @endif
                <form method="POST" action="{{ route('crm.company-profile.destroy') }}" onsubmit="return confirm('Remove company profile attachment?');" style="margin: 0;">
                    @csrf
                    <button type="submit" style="{{ $btnStyle }}">
                        Remove
                    </button>
                </form>
            </div>
        </div>
    @else
        <div style="margin: 18px 0; padding: 14px 16px; border: 1px dashed #cbd5e1; border-radius: 10px; color: #64748b; font-size: 13px;">
            No company profile uploaded yet. The default brochure file will be used if present.
        </div>
    @endif

    <form method="POST" action="{{ route('crm.company-profile.update') }}" enctype="multipart/form-data" style="margin-top: 8px;">
        @csrf
        <label style="display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px;">
            {{ !empty($file['exists']) ? 'Replace PDF' : 'Upload PDF' }} <span style="color: #ef4444;">*</span>
        </label>
        <input type="file" name="company_profile" accept="application/pdf,.pdf" required
            style="display: block; width: 100%; max-width: 420px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 13px;">
        <p style="margin: 8px 0 0; font-size: 12px; color: #94a3b8;">PDF only, max 10MB.</p>

        <button type="submit"
            style="margin-top: 18px; background: #0056b3; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
            Save company profile
        </button>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var addBtn = document.querySelector('.page-header button[onclick="openAddModal()"]');
        if (addBtn) addBtn.style.display = 'none';
    });
</script>
