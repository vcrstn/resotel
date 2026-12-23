<?php

namespace App\Http\Resources;

use App\Models\StaffProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffProfile
 */
class StaffProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewUsers = $request->user()?->can('users.view') ?? false;
        $canManageStaff = $request->user()?->can('staff_profiles.manage') ?? false;

        return [
            'id' => $this->id,
            'user_id' => $this->when($canViewUsers || $canManageStaff, $this->user_id),
            'employee_number' => $this->employee_number,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'department' => $this->department?->value,
            'department_label' => $this->department?->label(),
            'position' => $this->position,
            'contact_number' => $this->contact_number,
            'employment_status' => $this->employment_status?->value,
            'employment_status_label' => $this->employment_status?->label(),
            'hire_date' => $this->when($canManageStaff, $this->hire_date?->toDateString()),
            'notes' => $this->when($canManageStaff, $this->notes),
            'has_user_account' => $this->user_id !== null,
            'user' => $this->when($canViewUsers && $this->relationLoaded('user'), fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'role' => $this->user->role?->value,
                'role_label' => $this->user->role?->label(),
                'is_active' => $this->user->isActive(),
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
