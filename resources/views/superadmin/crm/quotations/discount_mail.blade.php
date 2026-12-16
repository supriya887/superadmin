@php
    $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
    $company = $quotation->company_name ?: $quotation->name ?: '—';
    $requester = $employee->name ?? 'An employee';
    $mailTitle = 'Discount approval ' . $ref;
@endphp
@include('superadmin.crm.emails.partials.shell-open', ['mailTitle' => $mailTitle])

<tr>
    <td style="padding:0 24px;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:12px;background:#ffffff;">
            <tr>
                <td style="padding:32px 28px 8px;" align="center">
                    <table cellpadding="0" cellspacing="0" border="0" align="center" role="presentation">
                        <tr>
                            <td align="center" valign="middle" width="64" height="64" style="width:64px;height:64px;border-radius:50%;background:#FFF7ED;border:2px solid #F59E0B;font-family:Arial,Helvetica,sans-serif;font-size:28px;line-height:64px;color:#F59E0B;font-weight:700;">
                                %
                            </td>
                        </tr>
                    </table>
                    <h1 style="margin:18px 0 6px;color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:24px;font-weight:700;line-height:140%;text-align:center;">
                        Discount Approval Needed
                    </h1>
                    <p style="margin:0 0 16px;text-align:center;color:#5B6473;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;line-height:150%;">
                        Action required on quotation {{ $ref }}
                    </p>
                    <table align="center" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 20px;">
                        <tr>
                            <td style="background:#FFF7ED;border:1px solid #FDE68A;border-radius:20px;padding:6px 16px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;font-weight:600;color:#D97706;">
                                ● Pending approval
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td style="padding:0 28px 28px;">
                    <p style="margin:0;color:#4C4C5C;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;line-height:170%;">
                        <strong style="color:#121A26;">{{ $requester }}</strong> requested
                        <strong style="color:#121A26;">{{ $percentLabel }}%</strong> discount on quotation
                        <strong style="color:#121A26;">{{ $ref }}</strong>
                        for <strong style="color:#121A26;">{{ $company }}</strong>
                        (employee limit {{ $capLabel }}%).
                        @if (!empty($approverName))
                            <br><span style="color:#5B6473;">Sent to: <strong style="color:#121A26;">{{ $approverName }}</strong></span>
                        @endif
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
                        Request Summary
                    </div>
                    <hr style="border:none;border-top:1px solid #E7E9EB;margin:18px 0;">
                    <table width="100%" cellpadding="8" cellspacing="0" border="0">
                        <tr>
                            <td width="42%" style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Quotation</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;">{{ $ref }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Company</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;">{{ $company }}</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Requested discount</td>
                            <td align="right" style="color:#D97706;font-family:Inter,Arial,Helvetica,sans-serif;font-size:16px;font-weight:700;">{{ $percentLabel }}%</td>
                        </tr>
                        <tr>
                            <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;">Employee limit</td>
                            <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:500;">{{ $capLabel }}%</td>
                        </tr>
                        @if (!empty($remark))
                            <tr>
                                <td style="color:#384860;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;vertical-align:top;">Remark</td>
                                <td align="right" style="color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:500;">{{ $remark }}</td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </td>
</tr>

<tr>
    <td style="padding:20px 24px 0;" align="center">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:12px;background:#ffffff;">
            <tr>
                <td style="padding:28px;" align="center">
                    <p style="margin:0 0 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#5B6473;line-height:160%;">
                        Please approve or reject this discount request.
                    </p>
                    <table cellpadding="0" cellspacing="0" border="0" align="center">
                        <tr>
                            <td style="padding:0 6px 8px;">
                                <a href="{{ $approveUrl }}" style="display:inline-block;background:#0FA968;color:#ffffff;text-decoration:none;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;padding:14px 28px;border-radius:8px;">
                                    Approve
                                </a>
                            </td>
                            <td style="padding:0 6px 8px;">
                                <a href="{{ $rejectUrl }}" style="display:inline-block;background:#DC2626;color:#ffffff;text-decoration:none;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;padding:14px 28px;border-radius:8px;">
                                    Reject
                                </a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </td>
</tr>

@include('superadmin.crm.emails.partials.shell-close')
