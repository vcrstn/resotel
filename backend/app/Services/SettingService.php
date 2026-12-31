<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuthAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SettingService
{
    public const GROUP_HOTEL_PROFILE = 'hotel_profile';

    public const GROUP_GENERAL = 'general';

    public const GROUP_RESERVATION = 'reservation';

    public const GROUP_NOTIFICATIONS = 'notifications';

    private const KEY_LOGO_PATH = 'logo_path';

    /**
     * @var list<string>
     */
    public const GROUPS = [
        self::GROUP_HOTEL_PROFILE,
        self::GROUP_GENERAL,
        self::GROUP_RESERVATION,
        self::GROUP_NOTIFICATIONS,
    ];

    /**
     * Canonical defaults returned even when the settings table has no rows.
     *
     * @var array<string, array<string, mixed>>
     */
    public const DEFAULTS = [
        self::GROUP_HOTEL_PROFILE => [
            'hotel_name' => 'Resotel',
            'logo_url' => null,
            'address' => 'Makati Avenue, Makati City, Metro Manila',
            'contact_number' => '+63 2 8888 4500',
            'email' => 'frontdesk@resotel.hotel',
            'website' => 'https://resotel.hotel',
        ],
        self::GROUP_GENERAL => [
            'currency' => 'PHP',
            'date_format' => 'MMM D, YYYY',
            'timezone' => 'Asia/Manila',
            'language' => 'English',
        ],
        self::GROUP_RESERVATION => [
            'default_check_in_time' => '14:00',
            'default_check_out_time' => '12:00',
            'default_status' => 'confirmed',
            'default_payment_method' => 'card',
        ],
        self::GROUP_NOTIFICATIONS => [
            'new_reservations' => true,
            'reservation_updates' => true,
            'payment_notifications' => true,
            'check_in_notifications' => true,
            'check_out_notifications' => true,
            'housekeeping_updates' => true,
            'maintenance_requests' => true,
        ],
    ];

    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public static function isSupportedGroup(string $group): bool
    {
        return in_array($group, self::GROUPS, true);
    }

    /**
     * Return all supported settings groups merged with canonical defaults,
     * along with latest per-group updated_at and updated_by metadata.
     *
     * @return array{
     *     data: array<string, array<string, mixed>>,
     *     meta: array<string, array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}>
     * }
     */
    public function getAllSettings(): array
    {
        $rows = Setting::query()
            ->with('updatedBy:id,name,email')
            ->whereIn('group', self::GROUPS)
            ->get()
            ->groupBy('group');

        $data = [];
        $meta = [];

        foreach (self::GROUPS as $group) {
            /** @var Collection<int, Setting> $groupRows */
            $groupRows = $rows->get($group, collect());
            $data[$group] = $this->mergeGroupDefaults($group, $groupRows);
            $meta[$group] = $this->extractGroupMeta($groupRows);
        }

        return [
            'data' => $data,
            'meta' => $meta,
        ];
    }

    /**
     * Return a single settings group merged with canonical defaults and metadata.
     *
     * @return array{
     *     data: array<string, mixed>,
     *     meta: array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     * }
     */
    public function getGroupSettings(string $group): array
    {
        $groupRows = Setting::query()
            ->with('updatedBy:id,name,email')
            ->where('group', $group)
            ->get();

        return [
            'data' => $this->mergeGroupDefaults($group, $groupRows),
            'meta' => $this->extractGroupMeta($groupRows),
        ];
    }

    /**
     * Return safe public branding information (hotel name and resolved logo URL)
     * without exposing private hotel profile or admin audit details.
     *
     * @return array{hotel_name: string, logo_url: string|null, has_custom_logo: bool, updated_at: string|null}
     */
    public function getPublicBranding(): array
    {
        $profile = $this->getGroupSettings(self::GROUP_HOTEL_PROFILE);
        $data = $profile['data'];

        return [
            'hotel_name' => (string) ($data['hotel_name'] ?? 'Resotel'),
            'logo_url' => $data['logo_url'] ?? null,
            'has_custom_logo' => (bool) ($data['has_custom_logo'] ?? false),
            'updated_at' => $profile['meta']['updated_at'] ?? null,
        ];
    }

    /**
     * Return the stored media disk path for the active uploaded hotel logo (if any).
     */
    public function getHotelLogoPath(): ?string
    {
        $row = Setting::query()
            ->where('group', self::GROUP_HOTEL_PROFILE)
            ->where('key', self::KEY_LOGO_PATH)
            ->first();

        if (! $row) {
            return null;
        }

        $value = $this->unwrapStoredValue($row->value);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Atomically upsert settings for a validated group inside a transaction,
     * setting updated_by and recording an ActivityLog entry.
     *
     * @param  array<string, mixed>  $validated
     * @return array{
     *     data: array<string, mixed>,
     *     meta: array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     * }
     */
    public function updateGroup(string $group, array $validated, User $actor, ?Request $request = null): array
    {
        $allowedKeys = array_keys(self::DEFAULTS[$group]);
        $auditMeta = null;

        DB::transaction(function () use ($group, $validated, $allowedKeys, $actor, &$auditMeta): void {
            $existingRows = Setting::query()
                ->where('group', $group)
                ->lockForUpdate()
                ->get();

            $before = $this->mergeGroupDefaults($group, $existingRows);
            $changedKeys = [];
            $anchorSetting = null;

            foreach ($allowedKeys as $key) {
                if (! array_key_exists($key, $validated)) {
                    continue;
                }

                $newValue = $this->castValueForKey($group, $key, $validated[$key]);
                $oldValue = $before[$key] ?? null;

                $setting = Setting::query()->updateOrCreate(
                    [
                        'group' => $group,
                        'key' => $key,
                    ],
                    [
                        'value' => ['value' => $newValue],
                        'updated_by' => $actor->id,
                    ]
                );

                $anchorSetting ??= $setting;

                if ($oldValue !== $newValue) {
                    $changedKeys[] = $key;
                }
            }

            if ($anchorSetting !== null && $changedKeys !== []) {
                $auditMeta = [
                    'subject_id' => $anchorSetting->id,
                    'changed_keys' => $changedKeys,
                    'before' => $before,
                    'after' => $this->mergeGroupDefaults($group, Setting::query()->where('group', $group)->get()),
                ];
            }
        });

        // Record audit log outside the DB transaction via AuthAuditLogger so non-essential
        // logging failures never roll back a successful settings/profile update.
        if ($auditMeta !== null) {
            $isHotelProfile = $group === self::GROUP_HOTEL_PROFILE;
            AuthAuditLogger::record(
                subjectId: $auditMeta['subject_id'],
                event: $isHotelProfile ? 'hotel_profile.updated' : 'updated',
                description: $isHotelProfile
                    ? 'Hotel profile details updated.'
                    : "Settings group '{$group}' updated.",
                properties: $isHotelProfile
                    ? [
                        'group' => $group,
                        'changed_fields' => $auditMeta['changed_keys'],
                    ]
                    : [
                        'group' => $group,
                        'changed_keys' => $auditMeta['changed_keys'],
                        'before' => $auditMeta['before'],
                        'after' => $auditMeta['after'],
                    ],
                causerId: $actor->id,
                request: $request,
                subjectType: Setting::class,
            );
        }

        return $this->getGroupSettings($group);
    }

    /**
     * Upload or replace the active hotel logo on persistent media storage,
     * storing only the relative storage key in settings and removing any
     * superseded logo safely after commit.
     *
     * @return array{
     *     data: array<string, mixed>,
     *     meta: array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     * }
     */
    public function updateHotelLogo(UploadedFile $file, User $actor, ?Request $request = null): array
    {
        $previousPath = $this->getHotelLogoPath();
        $fileMetadata = AuthAuditLogger::safeFileMetadata($file);
        $logoSettingId = null;

        $this->mediaStorage->storeAndReplace(
            file: $file,
            category: MediaStorageService::CATEGORY_BRANDING,
            prefix: 'hotel-logo',
            previousPath: $previousPath,
            persistPath: function (string $storagePath) use ($actor, &$logoSettingId): void {
                $logoPathSetting = Setting::query()->updateOrCreate(
                    [
                        'group' => self::GROUP_HOTEL_PROFILE,
                        'key' => self::KEY_LOGO_PATH,
                    ],
                    [
                        'value' => ['value' => $storagePath],
                        'updated_by' => $actor->id,
                    ]
                );

                // Clear any legacy external logo_url so the uploaded asset is the single source of truth.
                Setting::query()->updateOrCreate(
                    [
                        'group' => self::GROUP_HOTEL_PROFILE,
                        'key' => 'logo_url',
                    ],
                    [
                        'value' => ['value' => null],
                        'updated_by' => $actor->id,
                    ]
                );

                $logoSettingId = $logoPathSetting->id;
            },
            field: 'logo',
        );

        if ($logoSettingId !== null) {
            $replaced = $previousPath !== null;
            AuthAuditLogger::record(
                subjectId: $logoSettingId,
                event: $replaced ? 'hotel_logo.replaced' : 'hotel_logo.uploaded',
                description: $replaced
                    ? 'Hotel branding logo replaced.'
                    : 'Hotel branding logo uploaded.',
                properties: array_merge([
                    'group' => self::GROUP_HOTEL_PROFILE,
                    'replaced_existing' => $replaced,
                ], $fileMetadata),
                causerId: $actor->id,
                request: $request,
                subjectType: Setting::class,
            );
        }

        return $this->getGroupSettings(self::GROUP_HOTEL_PROFILE);
    }

    /**
     * Remove any custom hotel logo (both uploaded storage file and legacy URL),
     * restoring the default Resotel crest cleanly.
     *
     * @return array{
     *     data: array<string, mixed>,
     *     meta: array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     * }
     */
    public function removeHotelLogo(User $actor, ?Request $request = null): array
    {
        $previousPath = $this->getHotelLogoPath();
        $logoSettingId = null;

        $this->mediaStorage->removeAndClear($previousPath, function () use ($actor, &$logoSettingId): void {
            $logoPathSetting = Setting::query()->updateOrCreate(
                [
                    'group' => self::GROUP_HOTEL_PROFILE,
                    'key' => self::KEY_LOGO_PATH,
                ],
                [
                    'value' => ['value' => null],
                    'updated_by' => $actor->id,
                ]
            );

            Setting::query()->updateOrCreate(
                [
                    'group' => self::GROUP_HOTEL_PROFILE,
                    'key' => 'logo_url',
                ],
                [
                    'value' => ['value' => null],
                    'updated_by' => $actor->id,
                ]
            );

            $logoSettingId = $logoPathSetting->id;
        });

        if ($logoSettingId !== null) {
            AuthAuditLogger::record(
                subjectId: $logoSettingId,
                event: 'hotel_logo.removed',
                description: 'Hotel branding logo removed; default Resotel branding restored.',
                properties: [
                    'group' => self::GROUP_HOTEL_PROFILE,
                    'had_uploaded_file' => $previousPath !== null,
                ],
                causerId: $actor->id,
                request: $request,
                subjectType: Setting::class,
            );
        }

        return $this->getGroupSettings(self::GROUP_HOTEL_PROFILE);
    }

    /**
     * @param  Collection<int, Setting>  $rows
     * @return array<string, mixed>
     */
    private function mergeGroupDefaults(string $group, Collection $rows): array
    {
        $merged = self::DEFAULTS[$group];
        $logoPath = null;

        foreach ($rows as $row) {
            if ($group === self::GROUP_HOTEL_PROFILE && $row->key === self::KEY_LOGO_PATH) {
                $rawPath = $this->unwrapStoredValue($row->value);
                $logoPath = is_string($rawPath) && trim($rawPath) !== '' ? trim($rawPath) : null;

                continue;
            }

            if (! array_key_exists($row->key, $merged)) {
                continue;
            }

            $raw = $this->unwrapStoredValue($row->value);
            $merged[$row->key] = $this->castValueForKey($group, $row->key, $raw);
        }

        if ($group === self::GROUP_HOTEL_PROFILE) {
            if ($logoPath !== null) {
                $resolvedUrl = $this->mediaStorage->publicUrl($logoPath);
                $merged['logo_url'] = $resolvedUrl;
                $merged['has_custom_logo'] = $resolvedUrl !== null;
            } else {
                $merged['has_custom_logo'] = is_string($merged['logo_url']) && trim($merged['logo_url']) !== '';
            }
        }

        return $merged;
    }

    /**
     * @param  Collection<int, Setting>  $rows
     * @return array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     */
    private function extractGroupMeta(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [
                'updated_at' => null,
                'updated_by' => null,
            ];
        }

        /** @var Setting|null $latest */
        $latest = $rows
            ->sortByDesc(static fn (Setting $setting): string => sprintf(
                '%s-%010d',
                $setting->updated_at?->format('Y-m-d H:i:s.u') ?? '',
                $setting->id
            ))
            ->first();

        if (! $latest) {
            return [
                'updated_at' => null,
                'updated_by' => null,
            ];
        }

        return [
            'updated_at' => $latest->updated_at?->toIso8601String(),
            'updated_by' => $latest->updatedBy ? [
                'id' => $latest->updatedBy->id,
                'name' => $latest->updatedBy->name,
                'email' => $latest->updatedBy->email,
            ] : null,
        ];
    }

    private function unwrapStoredValue(mixed $stored): mixed
    {
        if (is_array($stored) && array_key_exists('value', $stored) && count($stored) === 1) {
            return $stored['value'];
        }

        return $stored;
    }

    private function castValueForKey(string $group, string $key, mixed $value): mixed
    {
        if ($group === self::GROUP_NOTIFICATIONS) {
            return (bool) $value;
        }

        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        return $value;
    }
}
