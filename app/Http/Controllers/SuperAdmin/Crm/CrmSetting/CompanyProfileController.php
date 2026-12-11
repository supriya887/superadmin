<?php

namespace App\Http\Controllers\SuperAdmin\Crm\CrmSetting;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Company profile PDF for quotation / invoice email attachment.
 * Shows the PDF currently used in mail (uploaded or default brochure) so it can be replaced.
 */
class CompanyProfileController extends Controller
{
    public const STORAGE_DIR = 'crm';
    public const STORAGE_FILE = 'crm/company-profile.pdf';
    public const META_FILE = 'crm/company-profile.json';
    public const PUBLIC_FILE = 'superadmin/crm/company-profile.pdf';
    /** Laravel validation max in KB — allow ~30MB (25MB brochure). */
    public const MAX_KB = 30720;

    public function index()
    {
        return view('superadmin.crm.crmsetting.company-profile.index', [
            'pageTitle' => 'Company Profile PDF',
            'attachment' => $this->safeAttachmentPayload(),
            'maxMb' => (int) ceil(self::MAX_KB / 1024),
        ]);
    }

    public function update(Request $request)
    {
        $maxMb = (int) ceil(self::MAX_KB / 1024);
        $request->validate([
            'company_profile' => 'required|file|mimes:pdf|max:' . self::MAX_KB,
        ], [
            'company_profile.required' => 'Please choose a PDF file.',
            'company_profile.mimes' => 'Company profile must be a PDF.',
            'company_profile.max' => "Company profile must be {$maxMb}MB or less.",
        ]);

        $file = $request->file('company_profile');
        $originalName = $file->getClientOriginalName();
        $uploadedBytes = (int) $file->getSize();

        try {
            static::storeUploadedPdf($file, $originalName);

            $saved = storage_path('app/public/' . self::STORAGE_FILE);
            clearstatcache(true, $saved);
            if (!is_file($saved) || (int) filesize($saved) < 1) {
                throw new \RuntimeException('Saved PDF is missing. Check disk permissions.');
            }
            if ($uploadedBytes > 0 && (int) filesize($saved) !== $uploadedBytes) {
                throw new \RuntimeException('Saved PDF size does not match upload (' . filesize($saved) . ' vs ' . $uploadedBytes . ').');
            }
        } catch (\Throwable $e) {
            Log::error('Company profile PDF upload failed', ['error' => $e->getMessage()]);

            return redirect()
                ->route('crm.company-profile.index')
                ->withErrors(['company_profile' => 'Could not save PDF: ' . $e->getMessage()]);
        }

        return redirect()
            ->route('crm.company-profile.index')
            ->with('success', 'Company profile PDF updated. It will be attached on quotation emails.');
    }

    public function destroy()
    {
        // Only remove custom upload — default brochure stays for email
        foreach ([
            storage_path('app/public/' . self::STORAGE_FILE),
            storage_path('app/public/' . self::META_FILE),
            public_path(self::PUBLIC_FILE),
        ] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        return redirect()
            ->route('crm.company-profile.index')
            ->with('success', 'Custom company profile PDF removed. Default brochure will be used in emails.');
    }

    /**
     * Path used for email attach: custom upload first, then default brochure candidates.
     */
    public static function absolutePath(): ?string
    {
        foreach (static::candidatePaths() as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function publicUrl(): ?string
    {
        $path = static::absolutePath();
        if (!$path) {
            return null;
        }

        // Always stream via Laravel so View shows the latest upload (avoids browser/CDN cache of static /storage URL).
        if (\Illuminate\Support\Facades\Route::has('crm.company-profile.file')) {
            $v = is_file($path) ? (string) @filemtime($path) : (string) time();

            return route('crm.company-profile.file', ['v' => $v]);
        }

        $storage = storage_path('app/public/' . self::STORAGE_FILE);
        if (realpath($path) === realpath($storage)) {
            return asset('storage/' . ltrim(self::STORAGE_FILE, '/')) . '?v=' . @filemtime($path);
        }

        $publicCustom = public_path(self::PUBLIC_FILE);
        if (realpath($path) === realpath($publicCustom)) {
            return asset(self::PUBLIC_FILE) . '?v=' . @filemtime($path);
        }

        $publicRoot = realpath(public_path()) ?: public_path();
        $real = realpath($path) ?: $path;
        if (str_starts_with($real, $publicRoot)) {
            $relative = ltrim(str_replace('\\', '/', substr($real, strlen($publicRoot))), '/');

            return asset($relative) . '?v=' . @filemtime($path);
        }

        return null;
    }

    public static function downloadName(): string
    {
        $metaPath = storage_path('app/public/' . self::META_FILE);
        if (is_file($metaPath)) {
            $json = json_decode((string) @file_get_contents($metaPath), true);
            $name = trim((string) ($json['name'] ?? ''));
            if ($name !== '') {
                return str_ends_with(strtolower($name), '.pdf') ? $name : ($name . '.pdf');
            }
        }

        $path = static::absolutePath();

        return $path ? basename($path) : 'Company-Profile.pdf';
    }

    /** Same candidate order as quotation email attachment. */
    public static function candidatePaths(): array
    {
        $candidates = [
            storage_path('app/public/' . self::STORAGE_FILE),
            public_path(self::PUBLIC_FILE),
            public_path('superadmin/crm/TIZZY-GROUP-Brochure.pdf'),
            base_path('TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
            public_path('superadmin/crm/TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
            public_path('TIZZY GROUP_A4 Brochure_CC_Fn.pdf'),
        ];

        foreach (glob(base_path('*Brochure*.pdf')) ?: [] as $match) {
            $candidates[] = $match;
        }
        foreach (glob(public_path('superadmin/crm/*Brochure*.pdf')) ?: [] as $match) {
            $candidates[] = $match;
        }
        foreach (glob(public_path('superadmin/crm/*brochure*.pdf')) ?: [] as $match) {
            $candidates[] = $match;
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    public static function isCustomUpload(?string $path = null): bool
    {
        $path = $path ?: static::absolutePath();
        if (!$path) {
            return false;
        }
        $custom = [
            realpath(storage_path('app/public/' . self::STORAGE_FILE)),
            realpath(public_path(self::PUBLIC_FILE)),
        ];
        $real = realpath($path);

        return $real && in_array($real, array_filter($custom), true);
    }

    /** Stream current PDF (for View when file is outside public/). */
    public function file()
    {
        $path = static::absolutePath();
        if (!$path || !is_file($path)) {
            abort(404, 'Company profile PDF not found.');
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . static::downloadName() . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Last-Modified' => gmdate('D, d M Y H:i:s', (int) @filemtime($path)) . ' GMT',
        ]);
    }

    /**
     * Overwrite storage + public mirror so email attach and View both get the new PDF.
     */
    public static function storeUploadedPdf($file, string $originalName): void
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory(self::STORAGE_DIR);

        foreach ([
            storage_path('app/public/' . self::STORAGE_FILE),
            public_path(self::PUBLIC_FILE),
        ] as $old) {
            if (is_file($old)) {
                @unlink($old);
            }
        }
        if ($disk->exists(self::STORAGE_FILE)) {
            $disk->delete(self::STORAGE_FILE);
        }

        $real = $file->getRealPath();
        if (!$real || !is_readable($real)) {
            throw new \RuntimeException('Uploaded PDF could not be read.');
        }

        // Binary rewrite (more reliable than move() when replacing same name)
        $bytes = file_get_contents($real);
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Uploaded PDF is empty or unreadable.');
        }
        if (!$disk->put(self::STORAGE_FILE, $bytes)) {
            throw new \RuntimeException('Could not write company-profile.pdf to storage.');
        }

        $disk->put(self::META_FILE, json_encode([
            'path' => self::STORAGE_FILE,
            'name' => $originalName,
            'updated_at' => date('Y-m-d H:i:s'),
            'size' => strlen($bytes),
        ]));

        $publicDir = public_path('superadmin/crm');
        if (!is_dir($publicDir)) {
            @mkdir($publicDir, 0755, true);
        }
        $target = storage_path('app/public/' . self::STORAGE_FILE);
        clearstatcache(true, $target);
        if (!@copy($target, public_path(self::PUBLIC_FILE))) {
            Log::warning('Company profile public mirror copy failed', [
                'from' => $target,
                'to' => public_path(self::PUBLIC_FILE),
            ]);
        }
    }

    protected function safeAttachmentPayload(): array
    {
        try {
            $path = static::absolutePath();
            $meta = [];
            $metaPath = storage_path('app/public/' . self::META_FILE);
            if (is_file($metaPath)) {
                $decoded = json_decode((string) @file_get_contents($metaPath), true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $isCustom = static::isCustomUpload($path);
            $size = ($path && is_file($path)) ? @filesize($path) : null;

            return [
                'exists' => (bool) $path,
                'is_custom' => $isCustom,
                'is_default' => $path && !$isCustom,
                'name' => $meta['name'] ?? ($path ? basename($path) : null),
                'url' => static::publicUrl() ?: (static::absolutePath() && \Illuminate\Support\Facades\Route::has('crm.company-profile.file')
                    ? route('crm.company-profile.file')
                    : null),
                'size' => $size,
                'size_label' => $size ? $this->formatBytes((int) $size) : null,
                'updated_at' => $meta['updated_at']
                    ?? (($path && is_file($path)) ? date('Y-m-d H:i:s', @filemtime($path)) : null),
                'source' => $isCustom ? 'Uploaded' : ($path ? 'Default brochure (used in email)' : null),
            ];
        } catch (\Throwable $e) {
            Log::warning('company profile payload failed', ['error' => $e->getMessage()]);

            return [
                'exists' => false,
                'is_custom' => false,
                'is_default' => false,
                'name' => null,
                'url' => null,
                'size' => null,
                'size_label' => null,
                'updated_at' => null,
                'source' => null,
            ];
        }
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        return round($bytes / 1024, 1) . ' KB';
    }
}
