<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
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
    ): void {
        if ($request !== null) {
            $properties = array_merge([
                'ip_address' => $request->ip(),
                'user_agent' => self::truncateUserAgent($request->userAgent()),
            ], $properties);
        }

        try {
            ActivityLog::query()->create([
                'subject_type' => User::class,
                'subject_id' => $subjectId,
                'event' => $event,
                'description' => $description,
                'properties' => $properties,
                'causer_id' => $causerId,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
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
