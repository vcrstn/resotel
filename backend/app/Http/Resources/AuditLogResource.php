<?php

namespace App\Http\Resources;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Safe read-only serializer for global audit log entries.
 * Never exposes passwords, tokens, session IDs, API keys, storage paths, or raw file bytes.
 *
 * @mixin ActivityLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * Explicit allowlist of safe metadata keys surfaced in Details responses.
     *
     * @var list<string>
     */
    private const SAFE_METADATA_KEYS = [
        'group',
        'outcome',
        'email_changed',
        'replaced_existing',
        'had_uploaded_file',
        'had_avatar',
        'mime_type',
        'file_size_bytes',
        'extension',
        'device_name',
        'remember_me',
        'revoked_tokens_count',
        'revoked_all_tokens',
        'from_status',
        'to_status',
        'reason',
        'task_code',
        'request_code',
        'room_number',
        'reservation_code',
        'payment_code',
        'method',
        'payment_status',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $props = is_array($this->properties) ? $this->properties : [];
        $event = (string) $this->event;
        $category = self::resolveCategory($event);

        $rawChanged = $props['changed_fields'] ?? $props['changed_keys'] ?? [];
        $changedFields = [];
        if (is_array($rawChanged)) {
            foreach ($rawChanged as $field) {
                if (is_string($field) && $field !== '' && preg_match('/password|token|secret|hash/i', $field) !== 1) {
                    $changedFields[] = $field;
                }
            }
            $changedFields = array_values(array_unique($changedFields));
        }

        $safeMetadata = [];
        foreach (self::SAFE_METADATA_KEYS as $key) {
            if (! array_key_exists($key, $props)) {
                continue;
            }
            $val = $props[$key];
            if (is_scalar($val) || $val === null) {
                $safeMetadata[$key] = $val;
            }
        }

        $subjectBasename = class_basename((string) $this->subject_type);

        return [
            'id' => $this->id,
            'event' => $event,
            'category' => $category,
            'category_label' => self::categoryLabel($category),
            'description' => $this->description,
            'actor' => $this->whenLoaded('causer', fn () => $this->causer ? [
                'id' => $this->causer->id,
                'name' => $this->causer->name,
                'email' => $this->causer->email,
                'role' => $this->causer->role?->value,
            ] : null),
            'subject_type' => $subjectBasename !== '' ? $subjectBasename : 'Record',
            'subject_id' => $this->subject_id,
            'changed_fields' => $changedFields,
            'ip_address' => isset($props['ip_address']) && is_string($props['ip_address']) ? $props['ip_address'] : null,
            'user_agent' => isset($props['user_agent']) && is_string($props['user_agent']) ? $props['user_agent'] : null,
            'metadata' => $safeMetadata,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public static function resolveCategory(string $event): string
    {
        if (str_starts_with($event, 'hotel_profile.') || str_starts_with($event, 'hotel_logo.')) {
            return 'hotel_profile';
        }

        if (str_starts_with($event, 'account.')) {
            return 'account';
        }

        if (str_starts_with($event, 'auth.')) {
            return 'security';
        }

        return 'operations';
    }

    public static function categoryLabel(string $category): string
    {
        return match ($category) {
            'hotel_profile' => 'Hotel Profile',
            'account' => 'My Account',
            'security' => 'Security',
            default => 'Operations',
        };
    }
}
