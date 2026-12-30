<?php

namespace Database\Seeders;

use App\Enums\RoomTypeStatus;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

class RoomTypeSeeder extends Seeder
{
    /**
     * Canonical public room categories featured on the Resotel landing page.
     * Bed types follow the existing options in frontend BED_TYPE_SUGGESTIONS.
     *
     * @return list<array{name: string, description: string, base_price: float, max_occupancy: int, bed_type: string, status: RoomTypeStatus}>
     */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'Deluxe Room',
                'description' => 'Bathed in natural daylight through tall city-view windows, this serene retreat pairs warm walnut paneling and a backlit marble accent wall with an inviting window-side lounge chair.',
                'base_price' => 4800.00,
                'max_occupancy' => 2,
                'bed_type' => '1 King Bed',
                'status' => RoomTypeStatus::ACTIVE,
            ],
            [
                'name' => 'Executive Suite',
                'description' => 'Designed for unhurried stays, the suite flows from a sunlit champagne-toned living lounge and marble coffee table into a tranquil recessed sleeping alcove framed by warm timber and city views.',
                'base_price' => 8200.00,
                'max_occupancy' => 3,
                'bed_type' => '1 King Bed + Sofa Bed',
                'status' => RoomTypeStatus::ACTIVE,
            ],
            [
                'name' => 'Presidential Suite',
                'description' => 'Crowned by a crystal chandelier and panoramic skyline windows, our flagship suite unites an expansive marble-floored lounge, quiet study nook, and serene sleeping quarters in one luminous space.',
                'base_price' => 16500.00,
                'max_occupancy' => 4,
                'bed_type' => '2 King Beds',
                'status' => RoomTypeStatus::ACTIVE,
            ],
        ];
    }

    /**
     * Seed the three public landing-page room types idempotently.
     *
     * Existing records (including inactive, customized, soft-deleted, or UAT room types)
     * are preserved untouched to avoid overwriting administrator changes or violating unique constraints.
     */
    public function run(): void
    {
        foreach (self::definitions() as $definition) {
            $exists = RoomType::withTrashed()
                ->where('name', $definition['name'])
                ->exists();

            if ($exists) {
                continue;
            }

            RoomType::query()->create($definition);
        }
    }
}
