<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SettingService
{
    public const GROUP_HOTEL_PROFILE = 'hotel_profile';

    public const GROUP_GENERAL = 'general';

    public const GROUP_RESERVATION = 'reservation';

    public const GROUP_NOTIFICATIONS = 'notifications';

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
     * Atomically upsert settings for a validated group inside a transaction,
     * setting updated_by and recording an ActivityLog entry.
     *
     * @param  array<string, mixed>  $validated
     * @return array{
     *     data: array<string, mixed>,
     *     meta: array{updated_at: string|null, updated_by: array{id: int, name: string, email: string}|null}
     * }
     */
    public function updateGroup(string $group, array $validated, User $actor): array
    {
        $allowedKeys = array_keys(self::DEFAULTS[$group]);

        DB::transaction(function () use ($group, $validated, $allowedKeys, $actor): void {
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

            if ($anchorSetting !== null) {
                $afterRows = Setting::query()->where('group', $group)->get();
                $after = $this->mergeGroupDefaults($group, $afterRows);

                ActivityLog::query()->create([
                    'subject_type' => Setting::class,
                    'subject_id' => $anchorSetting->id,
                    'event' => 'updated',
                    'description' => "Settings group '{$group}' updated.",
                    'properties' => [
                        'group' => $group,
                        'changed_keys' => $changedKeys,
                        'before' => $before,
                        'after' => $after,
                    ],
                    'causer_id' => $actor->id,
                ]);
            }
        });

        return $this->getGroupSettings($group);
    }

    /**
     * @param  Collection<int, Setting>  $rows
     * @return array<string, mixed>
     */
    private function mergeGroupDefaults(string $group, Collection $rows): array
    {
        $merged = self::DEFAULTS[$group];

        foreach ($rows as $row) {
            if (! array_key_exists($row->key, $merged)) {
                continue;
            }

            $raw = $this->unwrapStoredValue($row->value);
            $merged[$row->key] = $this->castValueForKey($group, $row->key, $raw);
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
