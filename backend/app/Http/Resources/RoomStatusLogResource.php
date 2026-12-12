<?php

namespace App\Http\Resources;

use App\Models\RoomStatusLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoomStatusLog
 */
class RoomStatusLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->room_id,
            'from_status' => $this->from_status?->value,
            'from_status_label' => $this->from_status?->label(),
            'to_status' => $this->to_status?->value,
            'to_status_label' => $this->to_status?->label(),
            'reason' => $this->reason,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'changed_by' => $this->changed_by,
            'changed_by_user' => $this->whenLoaded('changedBy', fn () => $this->changedBy ? [
                'id' => $this->changedBy->id,
                'name' => $this->changedBy->name,
                'email' => $this->changedBy->email,
                'role' => $this->changedBy->role?->value,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
