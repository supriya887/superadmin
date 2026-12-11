<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class S3TestController extends Controller
{
    /**
     * GET /api/v1/test/s3-check
     * Confirms disk config without uploading.
     */
    public function check(): JsonResponse
    {
        $meta = $this->diskMeta();
        try {
            // AWS S3 ला पिंग करून कनेक्शन तपासणे
            Storage::disk('s3')->files('', false); 
            return response()->json([
                'success' => true,
                'message' => 'S3 connected successfully!',
                'data' => $meta,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'S3 connection failed',
                'error' => $e->getMessage(),
                'data' => $meta,
            ], 500);
        }
    }

    /**
     * POST /api/v1/test/s3-upload
     * form-data: file=<any file>, folder=optional (default tests)
     */
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file'   => 'required|file|max:20480', // 20 MB
            'folder' => 'nullable|string|max:100',
        ]);

        $meta = $this->diskMeta();
        if (($meta['bucket'] ?? '') === '') {
            return response()->json([
                'success' => false,
                'message' => 'AWS_BUCKET is empty in .env',
                'data' => $meta,
            ], 500);
        }

        $file = $request->file('file');
        $folder = trim((string) $request->input('folder', 'tests'), '/');
        if ($folder === '') {
            $folder = 'tests';
        }

        $ext = $file->getClientOriginalExtension() ?: 'bin';
        $path = $folder . '/' . now()->format('Y/m/d') . '/' . Str::uuid() . '.' . $ext;

        try {
            $stored = Storage::disk('s3')->putFileAs(
                dirname($path),
                $file,
                basename($path),
                ['visibility' => 'private']
            );

            if (!$stored) {
                return response()->json([
                    'success' => false,
                    'message' => 'S3 put returned false',
                    'data' => $meta,
                ], 500);
            }

            $exists = Storage::disk('s3')->exists($path);
            $url = $this->makeTemporaryUrl($path, 30);

            return response()->json([
                'success' => true,
                'message' => $exists
                    ? 'File uploaded to S3 and verified.'
                    : 'Upload reported OK but exists() is false.',
                'data' => array_merge($meta, [
                    'path' => $path,
                    'exists' => $exists,
                    'original_name' => $file->getClientOriginalName(),
                    'size' => $file->getSize(),
                    'mime' => $file->getMimeType(),
                    'url' => $url,
                    'show_url' => url('/api/v1/test/s3-show?path=' . urlencode($path)),
                    'view_url' => url('/api/v1/test/s3-view?path=' . urlencode($path)),
                ]),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'S3 upload failed',
                'error' => $e->getMessage(),
                'data' => $meta,
            ], 500);
        }
    }

    /**
     * GET /api/v1/test/s3-show?path=tests/2026/11/26/uuid.jpg
     * Returns metadata + temporary URL for an S3 object.
     */
    public function show(Request $request): JsonResponse
    {
        $request->validate([
            'path' => 'required|string|max:500',
        ]);

        $path = ltrim((string) $request->query('path'), '/');
        $meta = $this->diskMeta();

        try {
            $disk = Storage::disk('s3');
            if (!$disk->exists($path)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File not found on S3',
                    'data' => array_merge($meta, ['path' => $path]),
                ], 404);
            }

            $size = null;
            $lastModified = null;
            $mime = null;
            try {
                $size = $disk->size($path);
            } catch (\Throwable) {
            }
            try {
                $lastModified = $disk->lastModified($path);
            } catch (\Throwable) {
            }
            try {
                $mime = $disk->mimeType($path);
            } catch (\Throwable) {
            }

            $url = $this->makeTemporaryUrl($path, 30);

            return response()->json([
                'success' => true,
                'message' => 'S3 file found',
                'data' => array_merge($meta, [
                    'path' => $path,
                    'exists' => true,
                    'size' => $size,
                    'mime' => $mime,
                    'last_modified' => $lastModified
                        ? date('c', $lastModified)
                        : null,
                    'url' => $url,
                    'view_url' => url('/api/v1/test/s3-view?path=' . urlencode($path)),
                ]),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'S3 show failed',
                'error' => $e->getMessage(),
                'data' => array_merge($meta, ['path' => $path]),
            ], 500);
        }
    }

    /**
     * GET /api/v1/test/s3-view?path=...
     * Streams / displays the file (image/pdf/etc) via temporary signed access.
     */
    public function view(Request $request): StreamedResponse|JsonResponse
    {
        $request->validate([
            'path' => 'required|string|max:500',
        ]);

        $path = ltrim((string) $request->query('path'), '/');

        try {
            $disk = Storage::disk('s3');
            if (!$disk->exists($path)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File not found on S3',
                    'path' => $path,
                ], 404);
            }

            $mime = 'application/octet-stream';
            try {
                $detected = $disk->mimeType($path);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            } catch (\Throwable) {
            }

            $stream = $disk->readStream($path);
            if ($stream === false || $stream === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not open S3 stream',
                    'path' => $path,
                ], 500);
            }

            $filename = basename($path);

            return response()->stream(function () use ($stream) {
                fpassthru($stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }, 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
                'Cache-Control' => 'private, max-age=60',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'S3 view failed',
                'error' => $e->getMessage(),
                'path' => $path,
            ], 500);
        }
    }

    /**
     * GET /api/v1/test/s3-list?prefix=tests
     * Lists recent objects under a prefix.
     */
    public function list(Request $request): JsonResponse
    {
        $prefix = trim((string) $request->query('prefix', 'tests'), '/');
        if ($prefix === '') {
            $prefix = 'tests';
        }
        $prefix .= '/';

        $meta = $this->diskMeta();

        try {
            $disk = Storage::disk('s3');
            $files = $disk->files($prefix);
            // Also include one-level nested folders from dated uploads
            foreach ($disk->directories($prefix) as $dir) {
                $files = array_merge($files, $disk->allFiles($dir));
            }
            $files = array_values(array_unique($files));
            rsort($files);
            $files = array_slice($files, 0, 50);

            $items = [];
            foreach ($files as $path) {
                $size = null;
                try {
                    $size = $disk->size($path);
                } catch (\Throwable) {
                }

                $items[] = [
                    'path' => $path,
                    'size' => $size,
                    'url' => $this->makeTemporaryUrl($path, 15),
                    'show_url' => url('/api/v1/test/s3-show?path=' . urlencode($path)),
                    'view_url' => url('/api/v1/test/s3-view?path=' . urlencode($path)),
                ];
            }

            return response()->json([
                'success' => true,
                'message' => 'S3 list ok',
                'data' => array_merge($meta, [
                    'prefix' => rtrim($prefix, '/'),
                    'count' => count($items),
                    'files' => $items,
                ]),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'S3 list failed',
                'error' => $e->getMessage(),
                'data' => $meta,
            ], 500);
        }
    }

    /**
     * @return array{bucket:string,region:string,key_configured:bool,secret_configured:bool,use_path_style:bool}
     */
    private function diskMeta(): array
    {
        return [
            'bucket' => (string) config('filesystems.disks.s3.bucket'),
            'region' => (string) config('filesystems.disks.s3.region'),
            'key_configured' => (string) config('filesystems.disks.s3.key') !== '',
            'secret_configured' => (string) config('filesystems.disks.s3.secret') !== '',
            'use_path_style' => (bool) config('filesystems.disks.s3.use_path_style_endpoint'),
        ];
    }

    private function makeTemporaryUrl(string $path, int $minutes = 15): ?string
    {
        try {
            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes($minutes));
        } catch (\Throwable) {
            try {
                return Storage::disk('s3')->url($path);
            } catch (\Throwable) {
                return null;
            }
        }
    }
}
