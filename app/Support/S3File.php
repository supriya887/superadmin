<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Thin S3 helper used across uploads / downloads / URLs.
 * Bucket is private — prefer temporaryUrl() for previews.
 */
class S3File
{
    public static function disk()
    {
        return Storage::disk(config('filesystems.cloud', config('filesystems.default', 's3')));
    }

    /**
     * Normalize to a clean S3 object key: order-po/file.pdf
     * Never returns leading slash or empty path segments (order-po//file).
     */
    public static function key(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path)) {
            $parsed = (string) (parse_url($path, PHP_URL_PATH) ?? '');
            $path = $parsed;
            foreach (['/storage/', '/public/storage/'] as $marker) {
                $idx = strpos($path, $marker);
                if ($idx !== false) {
                    $path = substr($path, $idx + strlen($marker));
                    break;
                }
            }
        }

        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $path = trim($path, '/');

        // Drop empty segments again (guards order-po//file.pdf).
        $parts = array_values(array_filter(
            explode('/', $path),
            static fn (string $part): bool => $part !== '' && $part !== '.' && $part !== '..'
        ));

        return implode('/', $parts);
    }

    public static function put(string $path, string $contents, array $options = []): bool
    {
        $key = self::key($path);
        if ($key === '' || $contents === '') {
            return false;
        }

        return (bool) self::disk()->put($key, $contents, $options);
    }

    public static function putFile(string $directory, UploadedFile $file, ?string $filename = null): string
    {
        $directory = self::key($directory);
        $filename = $filename ?: (Str::uuid()->toString() . '.' . ($file->getClientOriginalExtension() ?: 'bin'));
        $filename = ltrim(str_replace('\\', '/', $filename), '/');
        $key = self::key(($directory !== '' ? $directory . '/' : '') . $filename);

        self::disk()->put($key, file_get_contents($file->getRealPath()) ?: '');

        return $key;
    }

    public static function exists(?string $path): bool
    {
        $key = self::key($path);

        return $key !== '' && self::disk()->exists($key);
    }

    public static function delete(?string $path): bool
    {
        $key = self::key($path);
        if ($key === '') {
            return false;
        }

        try {
            return (bool) self::disk()->delete($key);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Public URL for partner/API responses.
     *
     * Partner app (stagingpartner.tizzycloud.com) allowlists only APP_URL hosts.
     * Raw amazonaws.com links fail with: {"error":"Draft PO URL is not allowed"}.
     * Files still live on private S3; /storage/{path} streams them.
     */
    public static function url(?string $path, int $minutes = 120): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $path) && self::isAppStorageUrl($path)) {
            return $path;
        }

        return self::appUrl($path) ?: self::temporaryUrl($path, $minutes);
    }

    /**
     * Build a masked PO object key from any key/URL without corrupting signed query strings.
     * order-po/foo.pdf → order-po/foo-masked.pdf
     */
    public static function maskedPoKey(?string $path): string
    {
        $key = self::key($path);
        if ($key === '') {
            return '';
        }

        if (str_ends_with(strtolower($key), '-masked.pdf')) {
            return $key;
        }

        if (str_ends_with(strtolower($key), '.pdf')) {
            return substr($key, 0, -4) . '-masked.pdf';
        }

        return $key . '-masked.pdf';
    }

    /**
     * Persistable object key only (order-po/foo.pdf) — never a signed URL.
     */
    public static function storageKey(?string $path): string
    {
        return self::key($path);
    }

    /**
     * Stable same-origin proxy URL: {APP_URL}/storage/{key}
     */
    public static function appUrl(?string $path): ?string
    {
        $key = self::key($path);
        if ($key === '') {
            return null;
        }

        return rtrim((string) config('app.url'), '/') . '/storage/' . $key;
    }

    public static function temporaryUrl(?string $path, int $minutes = 120): ?string
    {
        $key = self::key($path);
        if ($key === '') {
            return null;
        }

        // Prefer raw AWS presign with an explicit Key (no Flysystem prefix quirks).
        $presigned = self::presignWithClient($key, $minutes);
        if ($presigned !== null && $presigned !== '') {
            return $presigned;
        }

        try {
            $url = (string) self::disk()->temporaryUrl($key, now()->addMinutes(max(1, $minutes)));
            if (self::signedUrlHasDoubleSlash($url)) {
                // Disk adapter signed a bad path — try raw client once more after re-clean.
                $retry = self::presignWithClient(self::key($key), $minutes);
                if ($retry) {
                    return $retry;
                }
            }

            return $url !== '' ? $url : null;
        } catch (\Throwable) {
            return self::appUrl($key);
        }
    }

    /**
     * Create a presigned GET URL with a guaranteed clean object key.
     */
    private static function presignWithClient(string $key, int $minutes): ?string
    {
        $key = self::key($key);
        if ($key === '') {
            return null;
        }

        try {
            $client = self::s3Client();
            $bucket = (string) config('filesystems.disks.s3.bucket');
            if ($client === null || $bucket === '') {
                return null;
            }

            $command = $client->getCommand('GetObject', [
                'Bucket' => $bucket,
                'Key' => $key,
            ]);

            $request = $client->createPresignedRequest(
                $command,
                now()->addMinutes(max(1, $minutes))
            );

            $url = (string) $request->getUri();
            if ($url === '' || self::signedUrlHasDoubleSlash($url)) {
                return null;
            }

            return $url;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function s3Client(): ?object
    {
        try {
            $disk = self::disk();
            if (method_exists($disk, 'getClient')) {
                $client = $disk->getClient();
                if (is_object($client)) {
                    return $client;
                }
            }

            if (method_exists($disk, 'getAdapter')) {
                $adapter = $disk->getAdapter();
                if (is_object($adapter) && method_exists($adapter, 'getClient')) {
                    $client = $adapter->getClient();
                    if (is_object($client)) {
                        return $client;
                    }
                }
                // Laravel may wrap Flysystem adapter.
                if (is_object($adapter) && method_exists($adapter, 'client')) {
                    $client = $adapter->client();
                    if (is_object($client)) {
                        return $client;
                    }
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private static function signedUrlHasDoubleSlash(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        if (preg_match('#https?://[^/]+//#', $url)) {
            return true;
        }

        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');

        return str_contains($path, '//');
    }

    public static function isS3HostUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return false;
        }

        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === '') {
            return false;
        }

        if (str_contains($host, '.amazonaws.com') || str_contains($host, '.s3.')) {
            return true;
        }

        $configured = strtolower(trim((string) (
            parse_url((string) env('AWS_URL', ''), PHP_URL_HOST)
            ?: env('AWS_BUCKET', '')
        )));

        return $configured !== '' && str_contains($host, $configured);
    }

    public static function isLikelyExpiredSignedUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || !str_contains($url, 'X-Amz-')) {
            return false;
        }

        $query = [];
        parse_str((string) (parse_url($url, PHP_URL_QUERY) ?? ''), $query);
        $date = (string) ($query['X-Amz-Date'] ?? '');
        $expires = (int) ($query['X-Amz-Expires'] ?? 0);
        if ($date === '' || $expires <= 0) {
            return false;
        }

        try {
            $signedAt = \Carbon\Carbon::createFromFormat('Ymd\THis\Z', $date, 'UTC');
            if (!$signedAt) {
                return false;
            }

            return $signedAt->copy()->addSeconds($expires)->isPast();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function isAppStorageUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return false;
        }

        $appHost = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?? ''));
        $urlHost = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');

        if ($appHost === '' || $urlHost === '' || $appHost !== $urlHost) {
            return false;
        }

        return str_contains($path, '/storage/');
    }

    public static function download(?string $path, ?string $name = null)
    {
        $key = self::key($path);
        if ($key === '' || !self::exists($key)) {
            abort(404, 'File not found');
        }

        return self::disk()->download($key, $name ?: basename($key));
    }

    /**
     * Stream or redirect a stored object for /storage/{path} fallback.
     */
    public static function respond(?string $path)
    {
        $key = self::key($path);
        if ($key === '' || !self::exists($key)) {
            abort(404, 'File not found');
        }

        try {
            return self::disk()->response($key);
        } catch (\Throwable) {
            $temp = self::temporaryUrl($key);
            if ($temp) {
                return redirect()->away($temp);
            }
            abort(404, 'File not found');
        }
    }
}
