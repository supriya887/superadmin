<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Credit Note Issued</title>
</head>
<body style="font-family: -apple-system, 'Segoe UI', Arial, sans-serif; line-height: 1.6; background-color: #f4f6f8; color: #333; margin: 0; padding: 24px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 32px 28px; box-shadow: 0 6px 24px rgba(15,23,42,.06);">

        <div style="text-align: left; margin-bottom: 8px;">
            <img src="{{ asset('public/home/images/logo_tagline.png') }}" alt="Tizzy Group"
                 style="height: 44px; border-radius: 8px;" />
        </div>

        <div style="background: linear-gradient(135deg, #0b56b6, #1a73e8); color: #fff; border-radius: 12px; padding: 22px 24px; margin: 18px 0 22px 0;">
            <div style="font-size: 13px; letter-spacing: .04em; text-transform: uppercase; opacity: .9;">Credit Note</div>
            <h2 style="margin: 4px 0 0 0; font-size: 22px; font-weight: 600;">Hello, {{ $partnerName }}!</h2>
            <p style="margin: 8px 0 0 0; font-size: 14px; opacity: .95;">
                A credit note has been issued on <strong>Tizzy Group</strong>.
            </p>
        </div>

        <p style="font-size: 14px; color: #334155; margin: 0 0 18px 0;">
            Dear Customer, credit note <strong>{{ $creditNoteNo !== '' ? $creditNoteNo : '—' }}</strong>
            of Rs <strong>{{ $amountFormatted }}</strong> has been issued for order
            <strong>{{ $orderNo !== '' ? $orderNo : '—' }}</strong> on Tizzy Group. Thank you.
        </p>

        <table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse: collapse; margin-bottom: 22px;">
            <tr>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; border-bottom: 0; background: #f9fbfd; width: 40%; font-size: 13px; color: #6b7280;">Credit Note No.</td>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; border-bottom: 0; font-size: 14px; font-weight: 600; color: #0f172a;">{{ $creditNoteNo !== '' ? $creditNoteNo : '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; border-bottom: 0; background: #f9fbfd; font-size: 13px; color: #6b7280;">Order No.</td>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; border-bottom: 0; font-size: 14px; color: #0f172a;">{{ $orderNo !== '' ? $orderNo : '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; {{ $walletCredited ? 'border-bottom: 0;' : '' }} background: #f9fbfd; font-size: 13px; color: #6b7280;">Amount</td>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; {{ $walletCredited ? 'border-bottom: 0;' : '' }} font-size: 14px; font-weight: 600; color: #0b56b6;">&#8377; {{ $amountFormatted }}</td>
            </tr>
            @if($walletCredited)
            <tr>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; background: #f9fbfd; font-size: 13px; color: #6b7280;">Wallet</td>
                <td style="padding: 12px 14px; border: 1px solid #eef1f7; font-size: 14px; font-weight: 600; color: #0f172a;">Credited to your wallet</td>
            </tr>
            @endif
        </table>

        @if($creditNoteLink !== '')
        <p style="margin: 0 0 18px 0;">
            <a href="{{ $creditNoteLink }}" target="_blank" rel="noopener"
               style="display: inline-block; background: #0b56b6; color: #fff; text-decoration: none; padding: 12px 18px; border-radius: 8px; font-size: 14px; font-weight: 600;">
                Download credit note
            </a>
        </p>
        @endif

        <hr style="border: none; border-top: 1px solid #eef1f7; margin: 26px 0 16px 0;">

        <p style="font-size: 12px; color: #94a3b8; margin: 0;">
            This is an automated message from <strong>Tizzy Group</strong> / TIZZY CLOUD COMPUTING PRIVATE LIMITED.
        </p>
        <p style="font-size: 12px; color: #94a3b8; margin: 8px 0 0 0;">
            Regards,<br>
            <strong>Tizzy Group</strong> Team
        </p>
    </div>
</body>
</html>
