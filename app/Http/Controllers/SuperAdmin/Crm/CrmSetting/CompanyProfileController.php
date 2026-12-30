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

    /** Company bank details shown on every invoice. */
    public const BANK_META_FILE = 'crm/company-bank.json';
    public const BANK_DEFAULTS = [
        'bank_name' => 'ICICI BANK',
        'account_no' => '026705002724',
        'branch' => 'Kandivali East',
        'ifsc' => 'ICIC0000267',
    ];

    public function index()
    {
        return view('superadmin.crm.crmsetting.company-profile.index', [
            'pageTitle' => 'Company Profile',
            'attachment' => $this->safeAttachmentPayload(),
            'logo' => static::logoPayload(),
            'maxMb' => (int) ceil(self::MAX_KB / 1024),
            'logoMaxMb' => (int) ceil(self::LOGO_MAX_KB / 1024),
            'bank' => static::bankDetails(),
        ]);
    }

    public function updateBank(Request $request)
    {
        $data = $request->validate(static::bankRules());
        static::saveBankDetails($data);

        return redirect()
            ->route('crm.company-profile.index')
            ->with('success', 'Company bank details saved. They will appear on all invoices.');
    }

    /** Saved bank details, or the defaults when nothing is saved yet. */
    public static function bankDetails(): array
    {
        $saved = [];
        try {
            if (Storage::disk('public')->exists(self::BANK_META_FILE)) {
                $saved = json_decode((string) Storage::disk('public')->get(self::BANK_META_FILE), true) ?: [];
            }
        } catch (\Throwable $e) {
            $saved = [];
        }

        $bank = [];
        foreach (self::BANK_DEFAULTS as $key => $default) {
            $value = trim((string) ($saved[$key] ?? ''));
            $bank[$key] = $value !== '' ? $value : $default;
        }
        $bank['is_custom'] = $saved !== [];
        $bank['updated_at'] = $saved['updated_at'] ?? null;

        return $bank;
    }

    public static function bankRules(): array
    {
        return [
            'bank_name' => 'required|string|max:120',
            'account_no' => 'required|string|max:40',
            'branch' => 'required|string|max:120',
            'ifsc' => ['required', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
        ];
    }

    public static function saveBankDetails(array $data): array
    {
        $bank = [];
        foreach (array_keys(self::BANK_DEFAULTS) as $key) {
            $bank[$key] = trim((string) ($data[$key] ?? ''));
        }
        $bank['ifsc'] = strtoupper($bank['ifsc']);
        $bank['updated_at'] = now()->toDateTimeString();

        Storage::disk('public')->makeDirectory(self::STORAGE_DIR);
        Storage::disk('public')->put(self::BANK_META_FILE, json_encode($bank));

        return static::bankDetails();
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

    /** Absolute path: meta → storage → matching public mirror → default. */
    public static function logoAbsolutePath(): ?string
    {
        foreach (static::logoCandidatePaths() as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Path recorded in company-logo.json (preferred source of truth). */
    public static function logoMetaStoredPath(): ?string
    {
        $metaPath = storage_path('app/public/' . self::LOGO_META_FILE);
        if (!is_file($metaPath)) {
            return null;
        }
        $json = json_decode((string) @file_get_contents($metaPath), true);
        $stored = trim((string) ($json['path'] ?? ''));
        if ($stored === '') {
            return null;
        }
        $abs = storage_path('app/public/' . ltrim($stored, '/'));

        return is_file($abs) ? $abs : null;
    }

    public static function logoCandidatePaths(): array
    {
        $candidates = [];

        // 1) Exact file from meta (avoids picking a stale company-logo.jpg over new .png)
        $metaAbs = static::logoMetaStoredPath();
        if ($metaAbs) {
            $candidates[] = $metaAbs;
            $ext = strtolower(pathinfo($metaAbs, PATHINFO_EXTENSION) ?: '');
            if ($ext !== '') {
                $candidates[] = public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext);
            }
        }

        // 2) Newest storage upload only (by mtime), not arbitrary glob order
        $storageMatches = [];
        foreach (glob(storage_path('app/public/' . self::LOGO_STORAGE_PREFIX . '.*')) ?: [] as $match) {
            if (str_ends_with(strtolower($match), '.json')) {
                continue;
            }
            $storageMatches[$match] = (int) @filemtime($match);
        }
        if ($storageMatches !== []) {
            arsort($storageMatches);
            $newest = array_key_first($storageMatches);
            if ($newest) {
                $candidates[] = $newest;
                $ext = strtolower(pathinfo($newest, PATHINFO_EXTENSION) ?: '');
                if ($ext !== '') {
                    $candidates[] = public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext);
                }
            }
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
        if (!$path || !is_file($path)) {
            return asset(self::DEFAULT_LOGO) . '?v=' . time();
        }

        $real = realpath($path) ?: $path;
        $v = (string) @filemtime($path) . '-' . (string) @filesize($path);

        // Default packaged logo
        $defaultReal = realpath(public_path(self::DEFAULT_LOGO));
        if ($defaultReal && $real === $defaultReal) {
            return asset(self::DEFAULT_LOGO) . '?v=' . $v;
        }

        // Keep a public mirror for emails / offline assets
        static::ensurePublicLogoMirror($path);

        // API / <img> / RN: stream route always returns the current stored bytes
        // (avoids showing a different stale company-logo.jpg while a new .png was saved)
        if (\Illuminate\Support\Facades\Route::has('crm.company-profile.logo.public')) {
            return route('crm.company-profile.logo.public', ['v' => $v]);
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'png');
        $mime = static::logoMimeFromContents($path);
        if ($mime && ($fromMime = static::logoExtFromMime($mime))) {
            $ext = $fromMime;
        }
        $publicFile = public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext);
        if (is_file($publicFile)) {
            return asset('superadmin/crm/' . basename($publicFile)) . '?v=' . $v;
        }

        $storagePrefix = realpath(storage_path('app/public'));
        if ($storagePrefix && str_starts_with($real, $storagePrefix)) {
            $relative = ltrim(str_replace('\\', '/', substr($real, strlen($storagePrefix))), '/');

            return asset('storage/' . $relative) . '?v=' . $v;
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

        $target = storage_path('app/public/' . $storageRel);
        clearstatcache(true, $target);
        // Always rebuild public mirror from THIS upload (drops any stale company-logo.*)
        static::ensurePublicLogoMirror($target);
        if (!is_file(public_path(self::PUBLIC_LOGO_PREFIX . '.' . $ext))) {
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

        $v = is_file($path) ? ((string) @filemtime($path) . '-' . (string) @filesize($path)) : (string) time();

        // Prefer API public URL (ends with .pdf) — /api/crm/company-profile/{v}.pdf
        // Route name is crm.* because api_crm.php is grouped with name('crm.')
        foreach (['crm.api.company-profile.file.public', 'api.company-profile.file.public'] as $apiName) {
            if (\Illuminate\Support\Facades\Route::has($apiName)) {
                return route($apiName, ['v' => $v]);
            }
        }
        // Web public stream — /crm/company-profile/{v}.pdf
        if (\Illuminate\Support\Facades\Route::has('crm.company-profile.file.public')) {
            return route('crm.company-profile.file.public', ['v' => $v]);
        }

        foreach (['crm.api.company-profile.file.public.plain', 'api.company-profile.file.public.plain', 'crm.company-profile.file.public.plain'] as $plainName) {
            if (\Illuminate\Support\Facades\Route::has($plainName)) {
                return route($plainName);
            }
        }
        if (\Illuminate\Support\Facades\Route::has('crm.company-profile.file')) {
            return route('crm.company-profile.file');
        }

        $storage = storage_path('app/public/' . self::STORAGE_FILE);
        if (realpath($path) === realpath($storage)) {
            return asset('storage/' . ltrim(self::STORAGE_FILE, '/')) . '?v=' . $v;
        }

        $publicCustom = public_path(self::PUBLIC_FILE);
        if (realpath($path) === realpath($publicCustom)) {
            return asset(self::PUBLIC_FILE) . '?v=' . $v;
        }

        $publicRoot = realpath(public_path()) ?: public_path();
        $real = realpath($path) ?: $path;
        if (str_starts_with($real, $publicRoot)) {
            $relative = ltrim(str_replace('\\', '/', substr($real, strlen($publicRoot))), '/');

            return asset($relative) . '?v=' . $v;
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

    /** Stream current PDF as application/pdf (public + authenticated View). */
    public function file()
    {
        $path = static::absolutePath();
        if (!$path || !is_file($path)) {
            abort(404, 'Company profile PDF not found.');
        }

        $name = static::downloadName();
        $safeName = str_replace(['"', "\r", "\n"], '', $name);

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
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
