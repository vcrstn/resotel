<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $avatarUrl = app(MediaStorageService::class)->publicUrl($this->avatar_path);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'contact_number' => $this->contact_number,
            'avatar_url' => $avatarUrl,
            'has_avatar' => $avatarUrl !== null,
            'role' => $this->role?->value,
            'role_label' => $this->role?->label(),
            'is_active' => $this->isActive(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'permissions' => $this->permissionNames(),
        ];
    }
}
