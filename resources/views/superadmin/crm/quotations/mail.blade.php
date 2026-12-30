@php
    $customerName = trim(($quotation->salutation ? $quotation->salutation . '. ' : '') . ($quotation->name ?: 'Customer'));
    $quoteStatus = strtolower((string) ($quotation->quotation_status ?? ''));
    $invoiceStatus = strtolower((string) ($quotation->invoice_status ?? ''));
    $isApproved = $quoteStatus === 'approved' || ($invoiceStatus === 'approved' && $quoteStatus !== 'shared');
    $isRejected = $quoteStatus === 'rejected';
    $quoteRef = $quotation->quotation_no ?: ('#' . $quotation->id);
    $company = $quotation->company_name ?: $quotation->name ?: 'your company';
    $mailTitle = 'Quotation ' . $quoteRef;
@endphp
@include('superadmin.crm.emails.partials.shell-open', ['mailTitle' => $mailTitle])

<tr>
    <td style="padding:0 24px 24px;">
        <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E7E9EB;border-radius:10px;background:#ffffff;">
            <tr>
                <td style="padding:28px;font-family:Arial,Helvetica,sans-serif;color:#384860;font-size:15px;line-height:1.6;">
                    <p style="margin:0 0 12px;">Hello {{ $customerName }},</p>
                    <p style="margin:0 0 18px;">
                        Please find the quotation PDF for {{ $company }} attached. Kindly review it.
                    </p>

                    @if($isApproved)
                        <p style="margin:0;color:#16834f;font-weight:600;">This quotation has been approved.</p>
                    @elseif($isRejected)
                        <p style="margin:0;color:#b42318;font-weight:600;">This quotation has been rejected.</p>
                    @elseif(empty($approveUrl))
                        <p style="margin:0;color:#64748b;">You are copied on this email for information only. Approval is done by the client.</p>
                    @else
                        <p style="margin:0 0 14px;">You can approve or reject the quotation using the buttons below.</p>
                        <table cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="padding-right:10px;">
                                    <a href="{{ $approveUrl }}" style="display:inline-block;background:#16834f;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:600;">Approve</a>
                                </td>
                                <td>
                                    <a href="{{ $rejectUrl }}" style="display:inline-block;background:#b42318;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:600;">Reject</a>
                                </td>
                            </tr>
                        </table>
                    @endif
                </td>
            </tr>
        </table>
    </td>
</tr>

@include('superadmin.crm.emails.partials.shell-close', ['compactEmail' => true])
