{{-- Shared CRM email shell (Tizzy Group theme) --}}
@php
    $mailTitle = $mailTitle ?? 'Tizzy Group';
    $iconBase = $iconBase ?? 'https://superadmin.tizzygroup.com/superadmin/icons/';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $mailTitle }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f7fb;font-family:Inter,Arial,Helvetica,sans-serif;">
<table width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#f4f7fb">
    <tr>
        <td align="center">
            <table width="600" cellpadding="0" cellspacing="0" border="0" style="background:#F5F8FC;border-collapse:collapse;font-family:Inter,Arial,Helvetica,sans-serif;max-width:600px;width:100%;">
                <tr>
                    <td align="center" style="padding:25px 30px;">
                        @include('emails.partials.logo', [
                            'logoUrl' => \App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController::logoPublicUrl(),
                            'providerAlt' => 'Tizzy Group',
                            'logoWidth' => '200',
                            'logoStyle' => 'display:block; max-width:200px; width:200px; height:auto; border:0;',
                        ])
                    </td>
                </tr>
