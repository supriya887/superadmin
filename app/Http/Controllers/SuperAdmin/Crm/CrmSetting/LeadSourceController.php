<?php

namespace App\Http\Controllers\SuperAdmin\Crm\CrmSetting;

use App\Http\Controllers\Controller;
use App\Models\CrmLeadSource;
use App\Models\Lead;
use App\Models\Quotation;
use Illuminate\Http\Request;

class LeadSourceController extends Controller
{
    public function index()
    {
        $sources = CrmLeadSource::orderByDesc('id')->get();
        $leadsCountMap = Lead::query()
            ->whereNotNull('lead_source')
            ->whereRaw("TRIM(lead_source) <> ''")
            ->selectRaw('LOWER(TRIM(lead_source)) as source_key, COUNT(*) as total')
            ->groupBy('source_key')
            ->pluck('total', 'source_key');

        $sources->each(function ($source) use ($leadsCountMap) {
            $source->setAttribute('leads_count', (int) ($leadsCountMap[strtolower(trim($source->name))] ?? 0));
        });

        $totalLeads = (int) Lead::count();
        $topSourceKey = $leadsCountMap->sortDesc()->keys()->first();
        $topSource = $sources->first(
            fn ($source) => strtolower(trim($source->name)) === (string) $topSourceKey
        );
        $topLeadSource = $topSource
            ? $topSource->name
            : ($topSourceKey ? ucwords($topSourceKey) : '—');
        $newLeadsThisMonth = (int) Lead::where('created_at', '>=', now()->startOfMonth())->count();
        $wonLeads = Quotation::query()
            ->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) = 'approved'")
            ->whereRaw("LOWER(TRIM(COALESCE(invoice_status, ''))) = 'approved'")
            ->whereNotNull('lead_id')
            ->distinct()
            ->count('lead_id');
        $conversionRate = $totalLeads > 0
            ? rtrim(rtrim(number_format(($wonLeads / $totalLeads) * 100, 1, '.', ''), '0'), '.') . '%'
            : '0%';

        return view('superadmin.crm.crmsetting.lead-sources.index', [
            'sources' => $sources,
            'leadSources' => $sources,
            'totalSources' => $sources->count(),
            'totalLeads' => $totalLeads,
            'topLeadSource' => $topLeadSource,
            'conversionRate' => $conversionRate,
            'newLeadsThisMonth' => $newLeadsThisMonth,
            'leadsCountMap' => $leadsCountMap,
            'pageTitle' => 'Lead Sources',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'required|image|max:2048',
            'status' => 'required|string|in:active,inactive',
        ], [
            'logo.required' => 'Logo is required.',
            'status.required' => 'Status is required.',
        ]);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('lead-sources', 'public');
        }

        CrmLeadSource::create($data);
        return redirect()->route('crm.lead-sources.index')->with('success', 'Lead Source created successfully');
    }

    public function edit($id)
    {
        $source = CrmLeadSource::findOrFail($id);
        return view('superadmin.crm.crmsetting.lead-sources.edit', compact('source'));
    }

    public function update(Request $request, $id)
    {
        $source = CrmLeadSource::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'nullable|image|max:2048',
            'status' => 'required|string|in:active,inactive',
        ], [
            'status.required' => 'Status is required.',
        ]);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('lead-sources', 'public');
        }

        $source->update($data);
        return redirect()->route('crm.lead-sources.index')->with('success', 'Lead Source updated successfully');
    }

    public function destroy($id)
    {
        $source = CrmLeadSource::findOrFail($id);
        $source->delete();
        return redirect()->route('crm.lead-sources.index')->with('success', 'Lead Source deleted successfully');
    }
}
