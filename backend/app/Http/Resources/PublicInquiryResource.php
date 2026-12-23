<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicInquiryResource extends JsonResource
{
    /**
     * Public-safe inquiry confirmation payload.
     * Deliberately excludes internal IDs, staff notes, handler metadata, and IP addresses.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'contact_number' => $this->contact_number,
            'preferred_room_type' => $this->preferred_room_type,
            'check_in_date' => $this->check_in_date?->toDateString(),
            'check_out_date' => $this->check_out_date?->toDateString(),
            'guests_count' => $this->guests_count,
            'guests_label' => $this->guests_label,
            'status' => $this->status?->value ?? (string) $this->status,
            'submitted_at' => $this->created_at?->toISOString(),
        ];
    }
}
