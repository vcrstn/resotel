<?php

namespace App\Http\Resources;

use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MaintenanceRequest
 */
class MaintenanceRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'request_code' => $this->request_code,
            'location_type' => $this->location_type?->value,
            'location_type_label' => $this->location_type?->label(),
            'room_id' => $this->room_id,
            'common_location' => $this->common_location,
            'category' => $this->category?->value,
            'category_label' => $this->category?->label(),
            'description' => $this->description,
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'room_out_of_service' => (bool) $this->room_out_of_service,
            'assigned_staff_id' => $this->assigned_staff_id,
            'assigned_by' => $this->assigned_by,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'reported_by' => $this->reported_by,
            'reported_at' => $this->reported_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->completed_by,
            'resolution_notes' => $this->resolution_notes,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->verified_by,
            'verification_notes' => $this->verification_notes,
            'notes' => $this->notes,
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
            'reported_by_user' => $this->whenLoaded('reportedBy', fn () => $this->reportedBy ? [
                'id' => $this->reportedBy->id,
                'name' => $this->reportedBy->name,
                'email' => $this->reportedBy->email,
            ] : null),
            'assigned_by_user' => $this->whenLoaded('assignedBy', fn () => $this->assignedBy ? [
                'id' => $this->assignedBy->id,
                'name' => $this->assignedBy->name,
                'email' => $this->assignedBy->email,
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
            'housekeeping_tasks' => HousekeepingTaskResource::collection($this->whenLoaded('housekeepingTasks')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
