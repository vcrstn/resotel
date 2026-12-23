<?php

namespace App\Http\Resources;

use App\Models\Guest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Guest
 */
class GuestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewSensitiveGuestDetails = $request->user()?->can('guests.view') ?? false;

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->when($canViewSensitiveGuestDetails, $this->address),
            'id_type' => $this->when($canViewSensitiveGuestDetails, $this->id_type),
            'id_number' => $this->when($canViewSensitiveGuestDetails, $this->id_number),
            'nationality' => $this->nationality,
            'notes' => $this->when($canViewSensitiveGuestDetails, $this->notes),
            'created_by' => $this->created_by,
            'primary_reservations_count' => $this->whenCounted('primaryReservations'),
            'is_currently_staying' => $this->when(
                array_key_exists('is_currently_staying', $this->resource->getAttributes()),
                fn (): bool => (bool) $this->resource->getAttribute('is_currently_staying')
            ),
            'last_stay_date' => $this->when(
                array_key_exists('last_stay_date', $this->resource->getAttributes()),
                function (): ?string {
                    $raw = $this->resource->getAttribute('last_stay_date');
                    if ($raw === null || $raw === '') {
                        return null;
                    }

                    return substr((string) $raw, 0, 10);
                }
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
