<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Throwable;

class AuthAuditLogger
{
    /**
     * Persist an authentication security audit record without ever disrupting auth enforcement
     * and without logging plaintext passwords or authentication tokens.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function record(
        int $subjectId,
        string $event,
        string $description,
        array $properties = [],
        ?int $causerId = null,
        ?Request $request = null,
        ?string $subjectType = null,
    ): void {
        if ($request !== null) {
            $properties = array_merge([
                'ip_address' => $request->ip(),
                'user_agent' => self::truncateUserAgent($request->userAgent()),
            ], $properties);
        }

        try {
            ActivityLog::query()->create([
                'subject_type' => $subjectType ?? User::class,
                'subject_id' => $subjectId,
                'event' => $event,
                'description' => $description,
                'properties' => self::sanitizeProperties($properties),
                'causer_id' => $causerId,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Extract safe, non-content image metadata for audit logs (never file bytes or storage paths).
     *
     * @return array{mime_type: string|null, file_size_bytes: int|null, extension: string|null}
     */
    public static function safeFileMetadata(UploadedFile $file): array
    {
        $mime = null;
        try {
            $detected = $file->getMimeType();
            $mime = is_string($detected) && trim($detected) !== '' ? trim($detected) : null;
        } catch (Throwable) {
            $mime = null;
        }

        $size = null;
        try {
            $rawSize = $file->getSize();
            $size = is_int($rawSize) && $rawSize >= 0 ? $rawSize : null;
        } catch (Throwable) {
            $size = null;
        }

        $ext = strtolower(trim($file->getClientOriginalExtension()));

        return [
            'mime_type' => $mime,
            'file_size_bytes' => $size,
            'extension' => $ext !== '' ? mb_substr($ext, 0, 12) : null,
        ];
    }

    /**
     * Strip obviously sensitive keys recursively so secrets can never be persisted to activity_logs.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public static function sanitizeProperties(array $properties): array
    {
        $sanitized = [];

        foreach ($properties as $key => $value) {
            if (is_string($key) && preg_match('/password|secret|api_?key|plain_?text|session_?id|reset_?token|access_?token|remember_?token|storage_?path|file_?content/i', $key) === 1) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::sanitizeProperties($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    public static function hashIdentifier(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public static function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        $trimmed = trim($userAgent);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }
}
