<?php

namespace App\Http\Resources;

use App\Enums\InquiryStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationInquiryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $statusEnum = $this->status instanceof InquiryStatus
            ? $this->status
            : InquiryStatus::tryFrom((string) $this->status);

        $nights = ($this->check_in_date && $this->check_out_date)
            ? max(0, (int) $this->check_in_date->diffInDays($this->check_out_date))
            : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'contact_number' => $this->contact_number,
            'preferred_room_type' => $this->preferred_room_type,
            'check_in_date' => $this->check_in_date?->toDateString(),
            'check_out_date' => $this->check_out_date?->toDateString(),
            'nights' => $nights,
            'guests_count' => $this->guests_count,
            'guests_label' => $this->guests_label ?: ($this->guests_count === 1 ? '1 Guest' : "{$this->guests_count} Guests"),
            'special_requests' => $this->special_requests,
            'status' => $statusEnum?->value ?? (string) $this->status,
            'status_label' => $statusEnum?->label() ?? ucfirst((string) $this->status),
            'internal_notes' => $this->internal_notes,
            'handled_by' => $this->handled_by,
            'handled_by_user' => $this->whenLoaded('handledBy', fn () => $this->handledBy ? [
                'id' => $this->handledBy->id,
                'name' => $this->handledBy->name,
            ] : null),
            'handled_at' => $this->handled_at?->toISOString(),
            'source' => $this->source,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
