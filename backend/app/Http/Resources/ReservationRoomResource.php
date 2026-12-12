<?php

namespace App\Http\Resources;

use App\Models\ReservationRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReservationRoom
 */
class ReservationRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservation_id' => $this->reservation_id,
            'room_type_id' => $this->room_type_id,
            'room_id' => $this->room_id,
            'rate_per_night' => round((float) $this->rate_per_night, 2),
            'subtotal' => round((float) $this->subtotal, 2),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'room_type' => $this->whenLoaded('roomType', fn () => $this->roomType ? [
                'id' => $this->roomType->id,
                'name' => $this->roomType->name,
                'base_price' => round((float) $this->roomType->base_price, 2),
                'max_occupancy' => $this->roomType->max_occupancy,
                'bed_type' => $this->roomType->bed_type,
            ] : null),
            'room' => $this->whenLoaded('room', fn () => $this->room ? [
                'id' => $this->room->id,
                'room_number' => $this->room->room_number,
                'floor' => $this->room->floor,
                'status' => $this->room->status?->value,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
