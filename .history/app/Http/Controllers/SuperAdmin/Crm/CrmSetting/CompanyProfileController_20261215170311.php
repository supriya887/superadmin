<?php

namespace App\Http\Controllers\SuperAdmin\Crm\CrmSetting;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Company branding: logo (quotations / invoices / emails / CRM header)
 * and profile PDF (quotation / invoice email attachment).
 */
class CompanyProfileController extends Controller
{
    public const STORAGE_DIR = 'crm';
    public const STORAGE_FILE = 'crm/company-profile.pdf';
    public const META_FILE = 'crm/company-profile.json';
    public const PUBLIC_FILE = 'superadmin/crm/company-profile.pdf';
    /** Laravel validation max in KB — allow ~30MB (25MB brochure). */
    public const MAX_KB = 30720;

    public const LOGO_META_FILE = 'crm/company-logo.json';
    public const LOGO_STORAGE_PREFIX = 'crm/company-logo';
    public const PUBLIC_LOGO_PREFIX = 'superadmin/crm/company-logo';
    public const DEFAULT_LOGO = 'superadmin/crm/images/logo.png';
    /** Logo upload max in KB (2MB). */
    public const LOGO_MAX_KB = 2048;

    public function index()
    {
        return view('superadmin.crm.crmsetting.company-profile.index', [
            'pageTitle' => 'Company Profile',
            'attachment' => $this->safeAttachmentPayload(),
            'logo' => static::logoPayload(),
            'maxMb' => (int) ceil(self::MAX_KB / 1024),
            'logoMaxMb' => (int) ceil(self::LOGO_MAX_KB / 1024),
        ]);
    }

    public function updateLogo(Request $request)
    {
        $maxMb = (int) ceil(self::LOGO_MAX_KB / 1024);
        $request->validate([
            'company_logo' => 'required|image|mimes:png,jpg,jpeg,gif,webp|max:' . self::LOGO_MAX_KB,
        ], [
            'company_logo.required' => 'Please choose a logo image.',
            'company_logo.image' => 'Logo must be an image file.',
            'company_logo.mimes' => 'Logo must be PNG, JPG, GIF, or WebP.',
            'company_logo.max' => "Logo must be {$maxMb}MB or less.",
        ]);

        try {
            static::storeUploadedLogo($request->file('company_logo'));
        } catch (\Throwable $e) {
            Log::error('Company logo upload failed', ['error' => $e->getMessage()]);

            return redirect()
                ->route('crm.company-profile.index')
                ->withErrors(['company_logo' => 'Could not save logo: ' . $e->getMessage()]);
        }

        return redirect()
            ->route('crm.company-profile.index')
            ->with('success', 'Company logo updated. It will appear on quotations, invoices, emails, and CRM header.');
    }

    public function destroyLogo()
    {
        static::clearStoredLogo();

        return redirect()
            ->route('crm.company-profile.index')
            ->with('success', 'Custom logo removed. Default logo will be used.');
    }

    /** Stream current logo (uploaded or default). */
    public function logoFile()
    {
        $path = static::logoAbsolutePath();
        if (!$path || !is_file($path)) {
            abort(404, 'Company logo not found.');
        }

        $mime = static::logoMimeFromContents($path) ?: static::logoMimeFromPath($path);

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Last-Modified' => gmdate('D, d M Y H:i:s', (int) @filemtime($path)) . ' GMT',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /** Absolute path: custom upload first, then default CRM logo. */
    public static function logoAbsolutePath(): ?string
    {
        foreach (static::logoCandidatePaths() as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function logoCandidatePaths(): array
    {
        $candidates = [];

        $metaPath = storage_path('app/public/' . self::LOGO_META_FILE);
        if (is_file($metaPath)) {
            $json = json_decode((string) @file_get_contents($metaPath), true);
            $stored = trim((string) ($json['path'] ?? ''));
            if ($stored !== '') {
                $candidates[] = storage_path('app/public/' . ltrim($stored, '/'));
                $ext = pathinfo($stored, PATHINFO_EXTENSION);
                if ($ext !== '') {
                    $candidates[] = public_path(self::PUBLIC_LOGO_PREFIX . '.' . strtolower($ext));
                }
            }
        }

        foreach (glob(storage_path('app/public/' . self::LOGO_STORAGE_PREFIX . '.*')) ?: [] as $match) {
            if (!str_ends_with(strtolower($match), '.json')) {
                $candidates[] = $match;
            }
        }
        foreach (glob(public_path(self::PUBLIC_LOGO_PREFIX . '.*')) ?: [] as $match) {
            $candidates[] = $match;
        }

        $candidates[] = public_path(self::DEFAULT_LOGO);

        return array_values(array_unique(array_filter($candidates)));
    }

    public static function logoIsCustom(?string $path = null): bool
    {
        $path = $path ?: static::logoAbsolutePath();
        if (!$path) {
            return false;
        }
        $real = realpath($path);
        $default = realpath(public_path(self::DEFAULT_LOGO));

        return $real && $default && $real !== $default;
    }

    /** Public URL for web / email / mobile (cache-busted). Never auth-gated — RN Image can't send Bearer. */
    public static function logoPublicUrl(): string
    {
        $path = static::logoAbsolutePath();
        $v = ($path && is_file($path)) ? (string) @filemtime($path) : (string) time();

        static::ensurePublicLogoMirror($path);

        // 1) Public mirror under /public/superadmin/crm/company-logo.*
        foreach (glob(public_path(self::PUBLIC_LOGO_PREFIX . '.*')) ?: [] as $publicFile) {
            if (is_file($publicFile) && !str_ends_with(strtolower($publicFile), '.json')) {
                $rel = 'superadmin/crm/' . basename($publicFile);

                return asset($rel) . '?v=' . (string) @filemtime($publicFile);
            }
        }

        // 2) storage/app/public via /storage symlink
        if ($path && is_file($path)) {
            $storagePrefix = realpath(storage_path('app/public'));
            $real = realpath($path);
            if ($storagePrefix && $real && str_starts_with($real, $storagePrefix)) {
                $relative = ltrim(str_replace('\\', '/', substr($real, strlen($storagePrefix))), '/');

                return asset('storage/' . $relative) . '?v=' . $v;
            }
            if ($real && str_ends_with(str_replace('\\', '/', $real), self::DEFAULT_LOGO)) {
                return asset(self::DEFAULT_LOGO) . '?v=' . $v;
            }
        }

        // 3) Public stream route (no login) — last resort before default asset
        if (\Illuminate\Support\Facades\Route::has('crm.company-profile.logo.public')) {
            return route('crm.company-profile.logo.public', ['v' => $v]);
        }

        return asset(self::DEFAULT_LOGO) . '?v=' . $v;
    }

    /** Copy storage logo → public/superadmin/crm so <img> / RN can load without auth. */
    public static function ensurePublicLogoMirror(?string $path = null): void
    {
        $path = $path ?: static::logoAbsolutePath();
        if (!$path || !is_file($path) || !static::logoIsCustom($path)) {
            return;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'png');
        $mime = static::logoMimeFromContents($path);
        if ($mime) {
            $fromMime = static::logoExtFromMime($mime);
            if ($fromMime) {
                $ext = $fromMime;
            }
        }

        $publicDir = public_path('superadmin/crm');
        if (!is_dir($publicDir)) {
            @mkdir($publicDir, 0755, true);
        }

        // Drop stale mirrors with other extensions
        foreach (glob(public_path(self::PUBLIC_LOGO_PREFIX . '.*')) ?: [] as $old) {
            $oldExt = strtolower(pathinfo($old, PATHINFO_EXTENSION));
            if ($oldExt !== $ext) {
                @unlink($old);
            }
        }

        $dest = public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext);
        $srcMtime = (int) @filemtime($path);
        $destMtime = is_file($dest) ? (int) @filemtime($dest) : 0;
        if (!is_file($dest) || $destMtime < $srcMtime || (int) @filesize($dest) !== (int) @filesize($path)) {
            @copy($path, $dest);
        }
    }

    /** Data-URI for Dompdf / invoice HTML (no remote fetch). */
    public static function logoDataUri(): string
    {
        $path = static::logoAbsolutePath();
        if (!$path || !is_file($path)) {
            return '';
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            return '';
        }

        return 'data:' . static::logoMimeFromPath($path) . ';base64,' . base64_encode($bytes);
    }

    public static function logoMimeFromPath(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };
    }

    /** Detect real image MIME from file bytes (fixes wrong extension / "unknown img format"). */
    public static function logoMimeFromContents(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $info = @getimagesize($path);
        if (is_array($info) && !empty($info['mime'])) {
            $mime = strtolower((string) $info['mime']);
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                return $mime;
            }
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = strtolower((string) @finfo_file($finfo, $path));
                @finfo_close($finfo);
                if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                    return $mime;
                }
            }
        }

        $bytes = @file_get_contents($path, false, null, 0, 16);
        if (!is_string($bytes) || $bytes === '') {
            return null;
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
            return 'image/gif';
        }
        if (str_starts_with($bytes, 'RIFF') && strlen($bytes) >= 12 && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }

    public static function logoExtFromMime(string $mime): ?string
    {
        return match (strtolower($mime)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            default => null,
        };
    }

    public static function logoPayload(): array
    {
        try {
            $path = static::logoAbsolutePath();
            $meta = [];
            $metaPath = storage_path('app/public/' . self::LOGO_META_FILE);
            if (is_file($metaPath)) {
                $decoded = json_decode((string) @file_get_contents($metaPath), true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $isCustom = static::logoIsCustom($path);
            $size = ($path && is_file($path)) ? @filesize($path) : null;

            return [
                'exists' => (bool) $path,
                'is_custom' => $isCustom,
                'is_default' => $path && !$isCustom,
                'name' => $meta['name'] ?? ($path ? basename($path) : null),
                'url' => static::logoPublicUrl(),
                'size' => $size,
                'updated_at' => $meta['updated_at']
                    ?? (($path && is_file($path)) ? date('Y-m-d H:i:s', @filemtime($path)) : null),
                'source' => $isCustom ? 'Uploaded' : ($path ? 'Default logo' : null),
            ];
        } catch (\Throwable $e) {
            Log::warning('company logo payload failed', ['error' => $e->getMessage()]);

            return [
                'exists' => false,
                'is_custom' => false,
                'is_default' => false,
                'name' => null,
                'url' => asset(self::DEFAULT_LOGO),
                'size' => null,
                'updated_at' => null,
                'source' => null,
            ];
        }
    }

    public static function storeUploadedLogo($file): void
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory(self::STORAGE_DIR);

        $real = $file->getRealPath();
        if (!$real || !is_readable($real)) {
            throw new \RuntimeException('Uploaded logo could not be read.');
        }
        $bytes = file_get_contents($real);
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Uploaded logo is empty or unreadable.');
        }

        // Prefer real file contents over client extension (avoids JPG saved as .png → unknown format)
        $mime = static::logoMimeFromContents($real)
            ?: strtolower((string) ($file->getMimeType() ?: ''));
        $ext = static::logoExtFromMime($mime);
        if ($ext === null) {
            $clientExt = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
            if ($clientExt === 'jpeg') {
                $clientExt = 'jpg';
            }
            if (in_array($clientExt, ['png', 'jpg', 'gif', 'webp'], true)) {
                $ext = $clientExt;
                $mime = static::logoMimeFromPath('x.' . $ext);
            }
        }
        if ($ext === null) {
            throw new \RuntimeException('Unknown image format. Upload PNG, JPG, GIF, or WebP.');
        }

        static::clearStoredLogo();

        $storageRel = self::LOGO_STORAGE_PREFIX . '.' . $ext;
        if (!$disk->put($storageRel, $bytes)) {
            throw new \RuntimeException('Could not write company logo to storage.');
        }

        $disk->put(self::LOGO_META_FILE, json_encode([
            'path' => $storageRel,
            'name' => $file->getClientOriginalName(),
            'updated_at' => date('Y-m-d H:i:s'),
            'size' => strlen($bytes),
            'mime' => $mime ?: static::logoMimeFromPath($storageRel),
        ]));

        $publicDir = public_path('superadmin/crm');
        if (!is_dir($publicDir)) {
            @mkdir($publicDir, 0755, true);
        }
        $target = storage_path('app/public/' . $storageRel);
        clearstatcache(true, $target);
        if (!@copy($target, public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext))) {
            Log::warning('Company logo public mirror copy failed', [
                'from' => $target,
                'to' => public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext),
            ]);
        }
    }

    public static function clearStoredLogo(): void
    {
        $disk = Storage::disk('public');
        foreach (glob(storage_path('app/public/' . self::LOGO_STORAGE_PREFIX . '.*')) ?: [] as $match) {
            @unlink($match);
        }
        if ($disk->exists(self::LOGO_META_FILE)) {
            $disk->delete(self::LOGO_META_FILE);
        }
        foreach (glob(public_path(self::PUBLIC_LOGO_PREFIX . '.*')) ?: [] as $match) {
            @unlink($match);
        }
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
