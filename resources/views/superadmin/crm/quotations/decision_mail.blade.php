@php
    $ok = ($status ?? '') === 'approved';
    $who = trim((string) ($byEmail ?? '')) !== '' ? $byEmail : 'the customer';
    $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
    $company = $quotation->company_name ?: $quotation->name ?: '—';
    $labelText = $label ?? 'Quotation';
    $mailTitle = $labelText . ' ' . $ref . ' ' . ($ok ? 'approved' : 'rejected');
@endphp
@include('superadmin.crm.emails.partials.shell-open', ['mailTitle' => $mailTitle])

<tr>
    <td style="padding:0 24px;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:12px;background:#ffffff;">
            <tr>
                <td style="padding:32px 28px 8px;" align="center">
                    <table cellpadding="0" cellspacing="0" border="0" align="center" role="presentation">
                        <tr>
                            @if($ok)
                                <td align="center" valign="middle" width="70" height="70" style="width:70px;height:70px;border-radius:50%;background:#E8FBF3;border:2px solid #0FA968;font-family:Arial,Helvetica,sans-serif;font-size:36px;line-height:70px;color:#0FA968;font-weight:700;">
                                    &#10003;
                                </td>
                            @else
                                <td align="center" valign="middle" width="70" height="70" style="width:70px;height:70px;border-radius:50%;background:#FEF2F2;border:2px solid #DC2626;font-family:Arial,Helvetica,sans-serif;font-size:36px;line-height:70px;color:#DC2626;font-weight:700;">
                                    &#10005;
                                </td>
                            @endif
                        </tr>
                    </table>
                    <h1 style="margin:18px 0 6px;color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:24px;font-weight:700;line-height:140%;text-align:center;">
                        {{ $labelText }} {{ $ok ? 'Approved' : 'Rejected' }}
                    </h1>
                    <p style="margin:0 0 16px;text-align:center;color:#5B6473;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;line-height:150%;">
                        Update for {{ $ref }}
                    </p>
                    <table align="center" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 20px;">
                        <tr>
                            @if($ok)
                                <td style="background:#E8FBF3;border:1px solid #B9F2D6;border-radius:20px;padding:6px 16px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;font-weight:600;color:#0FA968;">
                                    ● Approved
                                </td>
                            @else
                                <td style="background:#FEF2F2;border:1px solid #FECACA;border-radius:20px;padding:6px 16px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;font-weight:600;color:#DC2626;">
                                    ● Rejected
                                </td>
                            @endif
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td style="padding:0 28px 28px;">
                    <p style="margin:0;color:#4C4C5C;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;line-height:170%;text-align:center;">
                        {{ $labelText }} <strong style="color:#121A26;">{{ $ref }}</strong>
                        for <strong style="color:#121A26;">{{ $company }}</strong>
                        was {{ $ok ? 'approved' : 'rejected' }} by {{ $who }}.
                    </p>
                </td>
            </tr>
        </table>
    </td>
</tr>

<tr>
    <td style="padding:20px 24px 0;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:12px;background:#ffffff;">
            <tr>
                <td style="padding:28px;">
                    <div style="font-family:Inter,Arial,Helvetica,sans-serif;font-size:18px;font-weight:600;color:#121A26;">
                        Details
                    </div>
                    <hr style="border:none;border-top:1px solid #E7E9EB;margin:18px 0;">
                    <table width="100%" cellpadding="8" cellspacing="0" border="0">
                        <tr>
                            <td width="42%" style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Type</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;">{{ $labelText }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Reference</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;">{{ $ref }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Company</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:500;">{{ $company }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Decision by</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:500;">{{ $who }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Status</td>
                            <td align="right" style="font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:{{ $ok ? '#0FA968' : '#DC2626' }};">
                                {{ $ok ? 'Approved' : 'Rejected' }}
                            </td>
                        </tr>
                        @if ($labelText === 'Discount' && !$ok && !empty($quotation->discount_rejection_reason))
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;vertical-align:top;">Rejection reason</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:500;">{{ $quotation->discount_rejection_reason }}</td>
                        </tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </td>
</tr>

@include('superadmin.crm.emails.partials.shell-close')
