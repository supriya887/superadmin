<?php

namespace App\Http\Controllers\SuperAdmin\Crm\CrmSetting;

use App\Http\Controllers\Controller;
use App\Support\CrmQuotationSettings;
use Illuminate\Http\Request;

/** Default quotation validity + invoice payment due days. */
class QuotationSettingController extends Controller
{
    public function index()
    {
        return view('superadmin.crm.crmsetting.quotation-settings.index', [
            'pageTitle' => 'Quotation & Invoice',
            'quotationSettings' => CrmQuotationSettings::all(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(CrmQuotationSettings::rules(), [], [
            'quotation_validity_days' => 'quotation validity',
            'invoice_payment_due_days' => 'payment due days',
        ]);

        CrmQuotationSettings::save((int) $data['quotation_validity_days'], (int) $data['invoice_payment_due_days']);

        return redirect()
            ->route('crm.quotation-settings.index')
            ->with('success', 'Quotation & invoice settings saved.');
    }
}
