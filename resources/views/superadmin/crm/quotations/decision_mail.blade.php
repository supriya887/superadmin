<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $label }} {{ $quotation->quotation_no }} {{ $status }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f6;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
@php
    $logo = asset('home/images/logo_tagline.png');
    $ok = $status === 'approved';
    $who = $byEmail !== '' ? $byEmail : 'the customer';
@endphp
<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f6;padding:28px 12px;">
    <tr>
        <td align="center">
            <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dbe3ec;">
                <tr>
                    <td style="background:#075db5;padding:22px 28px;">
                        <img src="{{ $logo }}" alt="Tizzy Cloud" width="150" style="display:block;border:0;max-width:150px;height:auto;">
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px 28px 8px;">
                        <p style="margin:0 0 6px;font-size:13px;color:#075db5;font-weight:bold;">Tizzy Cloud Computing Private Limited</p>
                        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a;">{{ $label }} {{ $ok ? 'approved' : 'rejected' }}</h1>
                        <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#334155;">
                            {{ $label }} <strong>{{ $quotation->quotation_no ?: ('#' . $quotation->id) }}</strong>
                            for <strong>{{ $quotation->company_name ?: $quotation->name }}</strong>
                            was {{ $status }} by {{ $who }}.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:0 28px 28px;">
                        <table width="100%" cellpadding="0" cellspacing="0" style="background:{{ $ok ? '#f0fdf4' : '#fef2f2' }};border:1px solid {{ $ok ? '#86efac' : '#fca5a5' }};border-radius:8px;">
                            <tr>
                                <td style="padding:16px;text-align:center;color:{{ $ok ? '#15803d' : '#b91c1c' }};font-size:14px;font-weight:bold;">
                                    {{ $ok ? '✓ Approved' : '✕ Rejected' }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
