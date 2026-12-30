<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\CompanyProfileController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\DesignationController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadBifurcationController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadPriorityController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadSourceController;
use App\Http\Controllers\SuperAdmin\Crm\CrmSetting\LeadStatusController;
use App\Models\CrmDesignation;
use App\Models\CrmLeadBifurcation;
use App\Models\CrmLeadPriority;
use App\Models\CrmLeadSource;
use App\Models\CrmLeadStatus;
use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public function sources()
    {
        $sources = CrmLeadSource::orderByDesc('id')->get();
        $leadCounts = Lead::query()
            ->selectRaw("COALESCE(NULLIF(TRIM(lead_source), ''), 'Unknown') as source_name, COUNT(*) as total")
            ->groupBy('source_name')
            ->pluck('total', 'source_name');

        $items = $sources->map(function ($source) use ($leadCounts) {
            $row = $source->toArray();
            $row['logo_url'] = $source->logo_url;
            $row['leads_count'] = (int) ($leadCounts[$source->name] ?? 0);

            return $row;
        })->values();

        $totalLeads = (int) Lead::count();
        $topSource = $leadCounts->sortDesc()->keys()->first() ?: optional($sources->first())->name ?: '—';
        $monthLeads = (int) Lead::where('created_at', '>=', Carbon::now()->startOfMonth())->count();
        $wonLeads = (int) Quotation::query()
            ->whereRaw("LOWER(TRIM(COALESCE(quotation_status, ''))) = 'approved'")
            ->whereRaw("LOWER(TRIM(COALESCE(invoice_status, ''))) = 'approved'")
            ->whereNotNull('lead_id')
            ->pluck('lead_id')
            ->unique()
            ->count();
        $conversion = $totalLeads > 0
            ? rtrim(rtrim(number_format(($wonLeads / $totalLeads) * 100, 1, '.', ''), '0'), '.') . '%'
            : '0%';

        return response()->json([
            'success' => true,
            'message' => 'Lead sources fetched successfully.',
            'data' => [
                'items' => $items,
                'summary' => [
                    'total_sources' => $items->count(),
                    'total_leads' => $totalLeads,
                    'top_lead_source' => $topSource,
                    'conversion_rate' => $conversion,
                    'new_leads_this_month' => $monthLeads,
                ],
            ],
        ]);
    }

    public function storeSource(Request $request)
    {
        app(LeadSourceController::class)->store($request);

        return $this->saved('Lead source saved.', CrmLeadSource::latest('id')->first(), 201);
    }

    public function updateSource(Request $request, $id)
    {
        app(LeadSourceController::class)->update($request, $id);

        return $this->saved('Lead source updated.', CrmLeadSource::find($id));
    }

    public function deleteSource($id)
    {
        app(LeadSourceController::class)->destroy($id);

        return $this->saved('Lead source deleted.');
    }

    public function statuses()
    {
        return $this->list(
            'Lead statuses fetched successfully.',
            CrmLeadStatus::orderByDesc('id')->get()
        );
    }

    public function storeStatus(Request $request)
    {
        app(LeadStatusController::class)->store($request);

        return $this->saved('Lead status saved.', CrmLeadStatus::latest('id')->first(), 201);
    }

    public function updateStatus(Request $request, $id)
    {
        app(LeadStatusController::class)->update($request, $id);

        return $this->saved('Lead status updated.', CrmLeadStatus::find($id));
    }

    public function deleteStatus($id)
    {
        app(LeadStatusController::class)->destroy($id);

        return $this->saved('Lead status deleted.');
    }

    public function bifurcations()
    {
        return $this->list(
            'Lead bifurcations fetched successfully.',
            CrmLeadBifurcation::orderByDesc('id')->get()
        );
    }

    public function storeBifurcation(Request $request)
    {
        app(LeadBifurcationController::class)->store($request);

        return $this->saved('Lead bifurcation saved.', CrmLeadBifurcation::latest('id')->first(), 201);
    }

    public function updateBifurcation(Request $request, $id)
    {
        app(LeadBifurcationController::class)->update($request, $id);

        return $this->saved('Lead bifurcation updated.', CrmLeadBifurcation::find($id));
    }

    public function deleteBifurcation($id)
    {
        app(LeadBifurcationController::class)->destroy($id);

        return $this->saved('Lead bifurcation deleted.');
    }

    public function priorities()
    {
        return $this->list(
            'Lead priorities fetched successfully.',
            CrmLeadPriority::orderByDesc('id')->get()
        );
    }

    public function storePriority(Request $request)
    {
        app(LeadPriorityController::class)->store($request);

        return $this->saved('Lead priority saved.', CrmLeadPriority::latest('id')->first(), 201);
    }

    public function updatePriority(Request $request, $id)
    {
        app(LeadPriorityController::class)->update($request, $id);

        return $this->saved('Lead priority updated.', CrmLeadPriority::find($id));
    }

    public function deletePriority($id)
    {
        app(LeadPriorityController::class)->destroy($id);

        return $this->saved('Lead priority deleted.');
    }

    public function designations(Request $request)
    {
        $data = app(DesignationController::class)->index($request)->getData();
        $designations = collect($data['designations'] ?? [])
            ->sortByDesc(fn ($row) => (int) (is_array($row) ? ($row['id'] ?? 0) : ($row->id ?? 0)))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Designations fetched successfully.',
            'data' => [
                'designations' => $designations,
                'items' => $designations,
                'summary' => [
                    'total' => $data['totalDesignations'],
                    'employees' => $data['totalEmployees'],
                    'most_common' => $data['mostCommonDesignation'],
                    'management' => $data['managementDesignations'],
                ],
            ],
        ]);
    }

    public function storeDesignation(Request $request)
    {
        app(DesignationController::class)->store($request);

        return $this->saved('Designation saved.', CrmDesignation::latest('id')->first(), 201);
    }

    public function updateDesignation(Request $request, $id)
    {
        app(DesignationController::class)->update($request, $id);

        return $this->saved('Designation updated.', CrmDesignation::find($id));
    }

    public function deleteDesignation($id)
    {
        app(DesignationController::class)->destroy($id);

        return $this->saved('Designation deleted.');
    }

    /** Company branding: logo + profile PDF (file only, no DB). */
    public function companyProfile()
    {
        return response()->json([
            'success' => true,
            'message' => 'Company profile fetched.',
            'data' => $this->companyProfilePayload(),
        ]);
    }

    /** POST /api/crm/settings/company-profile/bank — bank_name, account_no, branch, ifsc. */
    public function updateCompanyBank(Request $request)
    {
        if ($deny = $this->denyUnlessAdmin('Only Admin / Super Admin can change company bank details.')) {
            return $deny;
        }

        $data = $request->validate(CompanyProfileController::bankRules());

        return $this->saved('Company bank details saved.', CompanyProfileController::saveBankDetails($data));
    }

    /** GET /api/crm/settings/quotation — default validity + invoice payment due days. */
    public function quotationSettings()
    {
        return response()->json([
            'success' => true,
            'message' => 'Quotation settings fetched.',
            'data' => Quotation::validitySettings() + ['max_days' => Quotation::MAX_VALIDITY_DAYS],
        ]);
    }

    /** POST /api/crm/settings/quotation — quotation_validity_days, invoice_payment_due_days. */
    public function updateQuotationSettings(Request $request)
    {
        if ($deny = $this->denyUnlessAdmin('Only Admin / Super Admin can change quotation settings.')) {
            return $deny;
        }

        $data = $request->validate(Quotation::validitySettingsRules());
        $saved = Quotation::saveValiditySettings((int) $data['quotation_validity_days'], (int) $data['invoice_payment_due_days']);

        return $this->saved('Quotation settings saved.', $saved + ['max_days' => Quotation::MAX_VALIDITY_DAYS]);
    }

    public function updateCompanyLogo(Request $request)
    {
        if ($deny = $this->denyUnlessAdmin()) {
            return $deny;
        }

        // Only these keys — never fall back to generic "file" (React often sends other files too)
        $file = $request->file('company_logo')
            ?? $request->file('companyLogo')
            ?? $request->file('logo');

        if ($file && !$request->hasFile('company_logo')) {
            $request->files->set('company_logo', $file);
        }

        if (!$request->hasFile('company_logo')) {
            return response()->json([
                'success' => false,
                'message' => 'Please send image as multipart/form-data with field name company_logo (or logo / companyLogo).',
                'errors' => [
                    'company_logo' => ['Use form-data key: company_logo'],
                ],
                'request' => [
                    'method' => 'POST',
                    'url' => url('/api/crm/settings/company-profile/logo'),
                    'content_type' => 'multipart/form-data',
                    'fields' => [
                        ['key' => 'company_logo', 'type' => 'file', 'required' => true, 'aliases' => ['logo', 'companyLogo']],
                    ],
                ],
            ], 422);
        }

        $maxKb = CompanyProfileController::LOGO_MAX_KB;
        $request->validate([
            'company_logo' => 'required|image|mimes:png,jpg,jpeg,gif,webp|max:' . $maxKb,
        ], [
            'company_logo.required' => 'Please choose a logo image. Use form-data key: company_logo',
            'company_logo.image' => 'Logo must be an image file.',
            'company_logo.mimes' => 'Logo must be PNG, JPG, GIF, or WebP.',
            'company_logo.max' => 'Logo must be ' . (int) ceil($maxKb / 1024) . 'MB or less.',
        ]);

        $upload = $request->file('company_logo');
        $originalName = $upload->getClientOriginalName();

        try {
            CompanyProfileController::storeUploadedLogo($upload);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not save logo: ' . $e->getMessage(),
            ], 500);
        }

        clearstatcache();
        $payload = $this->companyProfilePayload();
        // Echo original filename so client can confirm the same file was saved
        if (isset($payload['logo']) && is_array($payload['logo'])) {
            $payload['logo']['uploaded_name'] = $originalName;
            $payload['logo']['name'] = $originalName;
        }

        return response()->json([
            'success' => true,
            'message' => 'Company logo updated.',
            'data' => $payload,
        ]);
    }

    public function deleteCompanyLogo()
    {
        if ($deny = $this->denyUnlessAdmin()) {
            return $deny;
        }

        CompanyProfileController::clearStoredLogo();

        return response()->json([
            'success' => true,
            'message' => 'Company logo removed. Default logo will be used.',
            'data' => $this->companyProfilePayload(),
        ]);
    }

    public function updateCompanyProfile(Request $request)
    {
        if ($deny = $this->denyUnlessAdmin()) {
            return $deny;
        }

        // Accept common field names from React / Postman / mobile
        $file = $request->file('company_profile')
            ?? $request->file('file')
            ?? $request->file('pdf')
            ?? $request->file('attachment')
            ?? $request->file('document')
            ?? $request->file('company_profile_pdf');

        if ($file && !$request->hasFile('company_profile')) {
            $request->files->set('company_profile', $file);
        }

        if (!$request->hasFile('company_profile')) {
            $contentLength = (int) $request->server('CONTENT_LENGTH', 0);
            $postMax = $this->phpSizeToBytes((string) ini_get('post_max_size'));
            if ($contentLength > 0 && $postMax > 0 && $contentLength > $postMax) {
                return response()->json([
                    'success' => false,
                    'message' => 'File too large for server (post_max_size / upload limit). Use a smaller PDF or increase server limits to 35M.',
                    'errors' => [
                        'company_profile' => ['File too large for server upload limit.'],
                    ],
                ], 413);
            }

            return response()->json([
                'success' => false,
                'message' => 'Please send PDF as multipart/form-data with field name company_profile (or file).',
                'errors' => [
                    'company_profile' => ['Please choose a PDF file. Use form-data key: company_profile'],
                ],
            ], 422);
        }

        $maxKb = CompanyProfileController::MAX_KB;
        $request->validate([
            'company_profile' => 'required|file|mimes:pdf|max:' . $maxKb,
        ], [
            'company_profile.required' => 'Please choose a PDF file. Use form-data key: company_profile',
            'company_profile.mimes' => 'Company profile must be a PDF.',
            'company_profile.max' => 'Company profile must be ' . (int) ceil($maxKb / 1024) . 'MB or less.',
        ]);

        $file = $request->file('company_profile');
        try {
            CompanyProfileController::storeUploadedPdf($file, $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not save PDF: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Company profile PDF updated.',
            'data' => $this->companyProfilePayload(),
        ]);
    }

    protected function phpSizeToBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $num = (float) $value;
        return (int) match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $num,
        };
    }

    public function deleteCompanyProfile()
    {
        if ($deny = $this->denyUnlessAdmin()) {
            return $deny;
        }

        $disk = Storage::disk('public');
        foreach ([CompanyProfileController::STORAGE_FILE, CompanyProfileController::META_FILE] as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
        $publicFile = public_path(CompanyProfileController::PUBLIC_FILE);
        if (is_file($publicFile)) {
            @unlink($publicFile);
        }

        return response()->json([
            'success' => true,
            'message' => 'Company profile PDF removed.',
            'data' => $this->companyProfilePayload(),
        ]);
    }

    /** Shared company profile payload + multipart request keys. */
    protected function companyProfilePayload(): array
    {
        $logo = CompanyProfileController::logoPayload();
        $pdfExists = (bool) CompanyProfileController::absolutePath();
        $pdfName = CompanyProfileController::downloadName();
        $pdfUrl = CompanyProfileController::publicUrl();
        $logoMaxMb = (int) ceil(CompanyProfileController::LOGO_MAX_KB / 1024);
        $pdfMaxMb = (int) ceil(CompanyProfileController::MAX_KB / 1024);

        return [
            'bank' => CompanyProfileController::bankDetails(),
            'logo' => [
                'exists' => (bool) ($logo['exists'] ?? false),
                'is_custom' => (bool) ($logo['is_custom'] ?? false),
                'name' => $logo['name'] ?? null,
                'url' => $logo['url'] ?? null,
                'updated_at' => $logo['updated_at'] ?? null,
                'source' => $logo['source'] ?? null,
            ],
            'pdf' => [
                'exists' => $pdfExists,
                'name' => $pdfName,
                'url' => $pdfUrl,
                'download_name' => $pdfName,
                'extension' => 'pdf',
                'mime' => 'application/pdf',
                // Public application/pdf stream (no CRM login) — URL ends with .pdf
                'public_url' => $pdfUrl,
            ],
            // Back-compat (PDF fields at root)
            'exists' => $pdfExists,
            'name' => $pdfName,
            'url' => $pdfUrl,
            'download_name' => $pdfName,
            'extension' => 'pdf',
            'mime' => 'application/pdf',
            'request' => [
                'content_type' => 'multipart/form-data',
                'logo' => [
                    'method' => 'POST',
                    'url' => url('/api/crm/settings/company-profile/logo'),
                    'fields' => [
                        [
                            'key' => 'company_logo',
                            'type' => 'file',
                            'required' => true,
                            'aliases' => ['logo', 'file', 'image'],
                            'mimes' => ['png', 'jpg', 'jpeg', 'gif', 'webp'],
                            'max_mb' => $logoMaxMb,
                        ],
                    ],
                ],
                'pdf' => [
                    'method' => 'POST',
                    'url' => url('/api/crm/settings/company-profile'),
                    'fields' => [
                        [
                            'key' => 'company_profile',
                            'type' => 'file',
                            'required' => true,
                            'aliases' => ['file', 'pdf', 'attachment', 'document', 'company_profile_pdf'],
                            'mimes' => ['pdf'],
                            'max_mb' => $pdfMaxMb,
                        ],
                    ],
                ],
                'delete_logo' => [
                    'method' => 'POST',
                    'url' => url('/api/crm/settings/company-profile/logo/delete'),
                    'fields' => [],
                ],
                'delete_pdf' => [
                    'method' => 'POST',
                    'url' => url('/api/crm/settings/company-profile/delete'),
                    'fields' => [],
                ],
            ],
        ];
    }

    protected function denyUnlessAdmin(string $message = 'Only Admin / Super Admin can edit the company profile attachment.')
    {
        $user = auth('crm')->user() ?: auth()->user();
        if (!$user instanceof CrmUser) {
            // Sanctum token user may still be CrmUser via auth('sanctum')
            $user = auth('sanctum')->user();
        }
        if ($user instanceof CrmUser) {
            $role = strtolower(trim((string) ($user->role ?? '')));
            if (!in_array($role, ['admin', 'super_admin', 'superadmin'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 403);
            }
        }

        return null;
    }

    protected function list(string $message, $items)
    {
        $rows = collect($items)
            ->sortByDesc(fn ($row) => (int) (is_array($row) ? ($row['id'] ?? 0) : ($row->id ?? 0)))
            ->values();

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'items' => $rows,
            ],
        ]);
    }

    protected function saved(string $message, $item = null, int $status = 200)
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $item ? ['item' => $item] : null,
        ], $status);
    }
}
