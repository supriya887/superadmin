@php
    $company = trim((string) ($lead->company_name ?? ''));
    $salutation = trim((string) ($lead->salutation ?? ''));
    $contactName = trim((string) ($lead->name ?? ''));
    if ($contactName !== '' && $salutation !== '') {
        $contactFull = rtrim($salutation, '.') . '. ' . $contactName;
    } elseif ($contactName !== '') {
        $contactFull = $contactName;
    } elseif ($company !== '') {
        $contactFull = $company;
    } else {
        $contactFull = 'Customer';
    }

    $email = trim((string) ($lead->email ?? ''));
    $mobileCode = trim((string) ($lead->mobile_code ?? ''));
    $mobile = trim((string) ($lead->mobile ?? ''));
    $mobileFull = trim(($mobileCode !== '' ? $mobileCode . ' ' : '') . $mobile);
    $designation = trim((string) ($lead->designation ?? ''));
    $assigned = trim((string) ($lead->assigned_to ?? ''));
    $status = trim((string) ($lead->lead_status ?? ''));
    $agenda = trim((string) ($note ?? ($lead->follow_up_note ?? '')));
    $organiserName = trim((string) ($hostName ?? ''));
    $organiserEmail = trim((string) ($hostEmail ?? ''));

    $when = null;
    $whenDay = null;
    if (!empty($lead->follow_up_date)) {
        $dt = \Carbon\Carbon::parse($lead->follow_up_date)->timezone(config('app.timezone'));
        $when = $dt->format('d M Y, g:i A');
        $whenDay = $dt->format('l');
    }

    $hasCompany = $company !== '';
    $hasWhen = $when !== null && $when !== '';
    $hasWhenDay = $whenDay !== null && $whenDay !== '';
    $hasAgenda = $agenda !== '';
    $hasDesignation = $designation !== '';
    $hasEmail = $email !== '';
    $hasMobile = $mobileFull !== '';
    $hasStatus = $status !== '';
    $hasAssigned = $assigned !== '';
    $hasOrganiser = $organiserName !== '' || $organiserEmail !== '';
    $mailTitle = 'Meeting Invitation - ' . ($hasCompany ? $company : $contactFull);
@endphp
@include('superadmin.crm.emails.partials.shell-open', ['mailTitle' => $mailTitle])

<tr>
    <td style="padding:0 24px 8px;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:12px;background:#ffffff;">
            <tr>
                <td style="padding:28px 28px 8px;" align="center">
                    <table cellpadding="0" cellspacing="0" border="0" align="center" role="presentation">
                        <tr>
                            <td align="center" valign="middle" width="64" height="64" style="width:64px;height:64px;border-radius:50%;background:#EDF5FF;border:2px solid #0355ac;font-family:Arial,Helvetica,sans-serif;font-size:22px;line-height:64px;color:#0355ac;font-weight:700;">
                                M
                            </td>
                        </tr>
                    </table>
                    <h1 style="margin:16px 0 6px;color:#121A26;font-family:Inter,Arial,Helvetica,sans-serif;font-size:24px;font-weight:700;line-height:140%;text-align:center;">
                        Meeting Invitation
                    </h1>
                    <p style="margin:0 0 8px;text-align:center;color:#5B6473;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;line-height:150%;">
                        Hello <strong style="color:#121A26;">{{ $contactFull }}</strong>,
                    </p>
                    <p style="margin:0 0 18px;text-align:center;color:#5B6473;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;line-height:150%;">
                        You are invited to a meeting
                        @if ($hasCompany)
                            for <strong style="color:#121A26;">{{ $company }}</strong>
                        @endif
                        . Please find the full details below.
                    </p>
                </td>
            </tr>

            <tr>
                <td style="padding:0 28px 20px;">
                    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E2E8F0;border-radius:10px;background:#F8FAFC;border-collapse:separate;">
                        <tr>
                            <td colspan="2" style="padding:14px 18px 8px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#64748B;">
                                Meeting details
                            </td>
                        </tr>
                        @if ($hasWhen)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Date &amp; time</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;font-weight:600;">
                                    {{ $when }}
                                    @if ($hasWhenDay)
                                        <span style="font-weight:500;color:#64748B;">({{ $whenDay }})</span>
                                    @endif
                                </td>
                            </tr>
                        @endif
                        <tr>
                            <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Meeting link</td>
                            <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#0355ac;word-break:break-all;">
                                <a href="{{ $meetingLink }}" style="color:#0355ac;text-decoration:none;font-weight:600;">{{ $meetingLink }}</a>
                            </td>
                        </tr>
                        @if ($hasAgenda)
                            <tr>
                                <td style="padding:8px 18px 14px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Agenda / note</td>
                                <td style="padding:8px 18px 14px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;line-height:160%;">{{ $agenda }}</td>
                            </tr>
                        @else
                            <tr>
                                <td colspan="2" style="padding-bottom:8px;"></td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>

            <tr>
                <td style="padding:0 28px 20px;">
                    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E2E8F0;border-radius:10px;background:#FFFFFF;border-collapse:separate;">
                        <tr>
                            <td colspan="2" style="padding:14px 18px 8px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#64748B;">
                                Contact details
                            </td>
                        </tr>
                        <tr>
                            <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Contact name</td>
                            <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;font-weight:600;">{{ $contactFull }}</td>
                        </tr>
                        @if ($hasCompany)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Company</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">{{ $company }}</td>
                            </tr>
                        @endif
                        @if ($hasDesignation)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Designation</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">{{ $designation }}</td>
                            </tr>
                        @endif
                        @if ($hasEmail)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Email</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">
                                    <a href="mailto:{{ $email }}" style="color:#0355ac;text-decoration:none;">{{ $email }}</a>
                                </td>
                            </tr>
                        @endif
                        @if ($hasMobile)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Mobile</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">{{ $mobileFull }}</td>
                            </tr>
                        @endif
                        @if ($hasStatus)
                            <tr>
                                <td style="padding:8px 18px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Lead status</td>
                                <td style="padding:8px 18px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">{{ $status }}</td>
                            </tr>
                        @endif
                        @if ($hasAssigned)
                            <tr>
                                <td style="padding:8px 18px 14px;width:140px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#64748B;vertical-align:top;">Assigned to</td>
                                <td style="padding:8px 18px 14px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:14px;color:#0F172A;">{{ $assigned }}</td>
                            </tr>
                        @else
                            <tr>
                                <td colspan="2" style="padding-bottom:8px;"></td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>

            @if ($hasOrganiser)
                <tr>
                    <td style="padding:0 28px 8px;">
                        <p style="margin:0;text-align:center;color:#64748B;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;line-height:160%;">
                            Organised by
                            <strong style="color:#0F172A;">{{ $organiserName !== '' ? $organiserName : 'CRM Team' }}</strong>
                            @if ($organiserEmail !== '')
                                · <a href="mailto:{{ $organiserEmail }}" style="color:#0355ac;text-decoration:none;">{{ $organiserEmail }}</a>
                            @endif
                        </p>
                    </td>
                </tr>
            @endif

            <tr>
                <td style="padding:12px 28px 28px;" align="center">
                    <table align="center" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td align="center" bgcolor="#0355ac" style="border-radius:8px;">
                                <a href="{{ $meetingLink }}" target="_blank" rel="noopener"
                                    style="display:inline-block;padding:14px 32px;font-family:Inter,Arial,Helvetica,sans-serif;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;">
                                    Join Meeting
                                </a>
                            </td>
                        </tr>
                    </table>
                    <p style="margin:14px 0 0;color:#94A3B8;font-family:Inter,Arial,Helvetica,sans-serif;font-size:12px;line-height:150%;">
                        If the button does not work, copy and paste this link into your browser:<br>
                        <a href="{{ $meetingLink }}" style="color:#0355ac;text-decoration:none;word-break:break-all;">{{ $meetingLink }}</a>
                    </p>
                </td>
            </tr>
        </table>
    </td>
</tr>

@include('superadmin.crm.emails.partials.shell-close')
