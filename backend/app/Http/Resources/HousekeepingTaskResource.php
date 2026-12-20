<?php

namespace App\Http\Resources;

use App\Models\HousekeepingTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HousekeepingTask
 */
class HousekeepingTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'task_code' => $this->task_code,
            'room_id' => $this->room_id,
            'task_type' => $this->task_type?->value,
            'task_type_label' => $this->task_type?->label(),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'assigned_staff_id' => $this->assigned_staff_id,
            'assigned_by' => $this->assigned_by,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'created_by' => $this->created_by,
            'reservation_room_id' => $this->reservation_room_id,
            'maintenance_request_id' => $this->maintenance_request_id,
            'scheduled_for' => $this->scheduled_for?->toDateString(),
            'notes' => $this->notes,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->completed_by,
            'completion_notes' => $this->completion_notes,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->verified_by,
            'verification_notes' => $this->verification_notes,
            'room' => $this->whenLoaded('room', function () {
                if (! $this->room) {
                    return null;
                }

                $roomData = [
                    'id' => $this->room->id,
                    'room_number' => $this->room->room_number,
                    'floor' => $this->room->floor,
                    'status' => $this->room->status?->value,
                ];

                if ($this->room->relationLoaded('roomType')) {
                    $roomData['room_type'] = $this->room->roomType ? [
                        'id' => $this->room->roomType->id,
                        'name' => $this->room->roomType->name,
                    ] : null;
                }

                return $roomData;
            }),
            'assigned_staff' => $this->whenLoaded('assignedStaff', fn () => $this->assignedStaff ? [
                'id' => $this->assignedStaff->id,
                'employee_number' => $this->assignedStaff->employee_number,
                'full_name' => $this->assignedStaff->full_name,
                'department' => $this->assignedStaff->department?->value,
                'employment_status' => $this->assignedStaff->employment_status?->value,
            ] : null),
            'assigned_by_user' => $this->whenLoaded('assignedBy', fn () => $this->assignedBy ? [
                'id' => $this->assignedBy->id,
                'name' => $this->assignedBy->name,
                'email' => $this->assignedBy->email,
            ] : null),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'email' => $this->createdBy->email,
            ] : null),
            'completed_by_user' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? [
                'id' => $this->completedBy->id,
                'name' => $this->completedBy->name,
                'email' => $this->completedBy->email,
            ] : null),
            'verified_by_user' => $this->whenLoaded('verifiedBy', fn () => $this->verifiedBy ? [
                'id' => $this->verifiedBy->id,
                'name' => $this->verifiedBy->name,
                'email' => $this->verifiedBy->email,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
