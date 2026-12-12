<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 */
class RoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_type_id' => $this->room_type_id,
            'room_number' => $this->room_number,
            'floor' => $this->floor,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'description' => $this->description,
            'room_type' => $this->whenLoaded('roomType', fn () => $this->roomType ? [
                'id' => $this->roomType->id,
                'name' => $this->roomType->name,
                'base_price' => round((float) $this->roomType->base_price, 2),
                'max_occupancy' => $this->roomType->max_occupancy,
                'bed_type' => $this->roomType->bed_type,
                'status' => $this->roomType->status?->value,
                'status_label' => $this->roomType->status?->label(),
            ] : null),
            'status_logs' => RoomStatusLogResource::collection($this->whenLoaded('statusLogs')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
