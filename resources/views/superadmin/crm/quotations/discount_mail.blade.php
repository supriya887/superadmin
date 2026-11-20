<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discount approval {{ $quotation->quotation_no }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f6;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
@php
    $logo = asset('home/images/logo_tagline.png');
    $ref = $quotation->quotation_no ?: ('#' . $quotation->id);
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
                        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a;">Discount approval needed</h1>
                        <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#334155;">
                            <strong>{{ $employee->name }}</strong> requested
                            <strong>{{ $percentLabel }}%</strong> discount on quotation
                            <strong>{{ $ref }}</strong>
                            for <strong>{{ $quotation->company_name ?: $quotation->name }}</strong>
                            (employee limit {{ $capLabel }}%).
                            @if (!empty($approverName))
                                <br>Sent to: <strong>{{ $approverName }}</strong>
                            @endif
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:0 28px 24px;">
                        <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fbff;border:1px solid #dbe3ec;border-radius:8px;">
                            <tr>
                                <td style="padding:14px 16px;font-size:14px;color:#334155;">
                                    Quotation: <strong>{{ $ref }}</strong><br>
                                    Requested: <strong>{{ $percentLabel }}%</strong><br>
                                    Limit: <strong>{{ $capLabel }}%</strong>
                                    @if (!empty($remark))
                                        <br>Remark: <strong>{{ $remark }}</strong>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:0 28px 32px;">
                        <a href="{{ $approveUrl }}" style="display:inline-block;margin:0 6px 8px;padding:12px 22px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;font-size:14px;">Approve</a>
                        <a href="{{ $rejectUrl }}" style="display:inline-block;margin:0 6px 8px;padding:12px 22px;background:#dc2626;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;font-size:14px;">Reject</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
