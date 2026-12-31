<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MediaStorageService
{
    public const CATEGORY_BRANDING = 'branding';

    public const CATEGORY_AVATARS = 'avatars';

    public const MAX_IMAGE_KB = 2048;

    /**
     * Allowed MIME types mapped to canonical safe file extensions.
     *
     * @var array<string, string>
     */
    public const ALLOWED_IMAGE_MIMES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * Canonical extension to MIME map for safe streaming.
     *
     * @var array<string, string>
     */
    private const EXTENSION_TO_MIME = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * Allowed top-level media categories.
     *
     * @var list<string>
     */
    private const ALLOWED_CATEGORIES = [
        self::CATEGORY_BRANDING,
        self::CATEGORY_AVATARS,
    ];

    public function diskName(): string
    {
        $configured = (string) config('filesystems.media_disk', 'public');

        return $configured !== '' ? $configured : 'public';
    }

    /**
     * Validate that an uploaded file is a genuine PNG, JPEG, or WebP image
     * within the 2 MB limit, returning its canonical safe extension.
     */
    public function assertValidImage(UploadedFile $file, string $field = 'file'): string
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $field => ['The uploaded image could not be processed. Please try again.'],
            ]);
        }

        $maxBytes = self::MAX_IMAGE_KB * 1024;
        $size = $file->getSize();
        if ($size === false || $size <= 0 || $size > $maxBytes) {
            throw ValidationException::withMessages([
                $field => ['Image file size must not exceed 2 MB.'],
            ]);
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $field => ['The uploaded image file is unreadable.'],
            ]);
        }

        $detectedMime = $file->getMimeType();
        if (! is_string($detectedMime) || ! array_key_exists($detectedMime, self::ALLOWED_IMAGE_MIMES)) {
            throw ValidationException::withMessages([
                $field => ['Only PNG, JPG, and WebP images are allowed.'],
            ]);
        }

        $imageInfo = @getimagesize($realPath);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                $field => ['The uploaded file is not a valid image.'],
            ]);
        }

        $imageMime = $imageInfo['mime'] ?? null;
        if (! is_string($imageMime) || ! array_key_exists($imageMime, self::ALLOWED_IMAGE_MIMES)) {
            throw ValidationException::withMessages([
                $field => ['Only PNG, JPG, and WebP images are allowed.'],
            ]);
        }

        return self::ALLOWED_IMAGE_MIMES[$imageMime];
    }

    /**
     * Upload a validated image, execute the DB persistence callback inside a
     * transaction, delete the previous stored object ONLY after commit, and
     * delete the newly uploaded file if persistence fails (preventing orphans).
     *
     * @template TResult
     *
     * @param  callable(string): TResult  $persistPath
     * @return array{path: string, result: TResult}
     */
    public function storeAndReplace(
        UploadedFile $file,
        string $category,
        string $prefix,
        ?string $previousPath,
        callable $persistPath,
        string $field = 'file',
    ): array {
        if (! in_array($category, self::ALLOWED_CATEGORIES, true)) {
            throw new \InvalidArgumentException("Unsupported media category: {$category}");
        }

        $extension = $this->assertValidImage($file, $field);
        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'media';
        $filename = sprintf('%s-%s.%s', $safePrefix, Str::uuid()->toString(), $extension);
        $storagePath = "{$category}/{$filename}";

        $disk = Storage::disk($this->diskName());
        $stored = $disk->putFileAs($category, $file, $filename, [
            'visibility' => 'public',
        ]);

        if (! is_string($stored) || $stored === '') {
            throw new \RuntimeException('Failed to store uploaded media file.');
        }

        try {
            $result = DB::transaction(function () use ($persistPath, $storagePath, $previousPath) {
                $callbackResult = $persistPath($storagePath);

                if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $storagePath) {
                    DB::afterCommit(function () use ($previousPath): void {
                        $this->deleteQuietly($previousPath);
                    });
                }

                return $callbackResult;
            });

            return [
                'path' => $storagePath,
                'result' => $result,
            ];
        } catch (Throwable $exception) {
            // Clean up newly uploaded file so failed DB transactions do not leave orphans.
            $this->deleteQuietly($storagePath);

            throw $exception;
        }
    }

    /**
     * Execute the DB clear callback inside a transaction and delete the old
     * stored file ONLY after the database transaction commits.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $clearPath
     * @return TResult
     */
    public function removeAndClear(?string $previousPath, callable $clearPath): mixed
    {
        return DB::transaction(function () use ($previousPath, $clearPath) {
            $result = $clearPath();

            if (is_string($previousPath) && $previousPath !== '') {
                DB::afterCommit(function () use ($previousPath): void {
                    $this->deleteQuietly($previousPath);
                });
            }

            return $result;
        });
    }

    /**
     * Resolve a safe browser-accessible URL for a stored media key without
     * exposing internal server filesystem paths.
     */
    public function publicUrl(?string $storagePath): ?string
    {
        if (! is_string($storagePath)) {
            return null;
        }

        $normalized = ltrim(trim($storagePath), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            return null;
        }

        $diskName = $this->diskName();
        $diskConfig = config("filesystems.disks.{$diskName}", []);

        if (($diskConfig['driver'] ?? null) === 's3' && ! empty($diskConfig['url'])) {
            return Storage::disk($diskName)->url($normalized);
        }

        $segments = explode('/', $normalized);
        if (count($segments) !== 2) {
            return null;
        }

        [$category, $filename] = $segments;
        if (! $this->isValidCategoryAndFilename($category, $filename)) {
            return null;
        }

        return route('api.public.media.show', [
            'category' => $category,
            'filename' => $filename,
        ]);
    }

    /**
     * Safely stream a stored media image to the browser with strict path validation
     * and immutable caching headers.
     */
    public function streamResponse(string $category, string $filename): Response|StreamedResponse
    {
        if (! $this->isValidCategoryAndFilename($category, $filename)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $storagePath = "{$category}/{$filename}";
        $disk = Storage::disk($this->diskName());

        if (! $disk->exists($storagePath)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $contentType = self::EXTENSION_TO_MIME[$extension] ?? 'application/octet-stream';

        $stream = $disk->readStream($storagePath);
        if (! is_resource($stream)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, Response::HTTP_OK, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /**
     * Return a DomPDF-safe base64 data URI for the stored image when the active
     * PHP runtime can decode it reliably (JPEG works natively in DomPDF; PNG/WebP
     * require the GD extension). Returns null when unavailable so PDF generation
     * falls back cleanly without throwing.
     */
    public function readDomPdfDataUri(?string $storagePath): ?string
    {
        if (! is_string($storagePath) || trim($storagePath) === '') {
            return null;
        }

        $normalized = ltrim(trim($storagePath), '/');
        $segments = explode('/', $normalized);
        if (count($segments) !== 2 || ! $this->isValidCategoryAndFilename($segments[0], $segments[1])) {
            return null;
        }

        $extension = strtolower(pathinfo($segments[1], PATHINFO_EXTENSION));
        $mime = self::EXTENSION_TO_MIME[$extension] ?? null;
        if ($mime === null) {
            return null;
        }

        // DomPDF handles JPEG natively without GD; PNG & WebP require GD for decoding.
        if ($mime !== 'image/jpeg' && ! extension_loaded('gd')) {
            return null;
        }

        try {
            $disk = Storage::disk($this->diskName());
            if (! $disk->exists($normalized)) {
                return null;
            }

            $bytes = $disk->get($normalized);
            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            return 'data:'.$mime.';base64,'.base64_encode($bytes);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function deleteQuietly(string $storagePath): void
    {
        try {
            $normalized = ltrim(trim($storagePath), '/');
            if ($normalized === '' || str_contains($normalized, '..')) {
                return;
            }

            $disk = Storage::disk($this->diskName());
            if ($disk->exists($normalized)) {
                $disk->delete($normalized);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function isValidCategoryAndFilename(string $category, string $filename): bool
    {
        if (! in_array($category, self::ALLOWED_CATEGORIES, true)) {
            return false;
        }

        return (bool) preg_match('/^[A-Za-z0-9_-]+\.(png|jpg|webp)$/', $filename);
    }
}
