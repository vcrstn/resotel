<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservation_code' => $this->reservation_code,
            'primary_guest_id' => $this->primary_guest_id,
            'check_in_date' => $this->check_in_date?->toDateString(),
            'check_out_date' => $this->check_out_date?->toDateString(),
            'nights' => $this->nights,
            'guests_count' => $this->guests_count,
            'rooms_count' => $this->whenLoaded('reservationRooms', fn () => $this->reservationRooms->count()),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->label(),
            'preferred_payment_method' => $this->preferred_payment_method?->value,
            'preferred_payment_method_label' => $this->preferred_payment_method?->label(),
            'total_amount' => round((float) $this->total_amount, 2),
            'net_paid' => $this->when(
                array_key_exists('net_paid', $this->resource->getAttributes()),
                fn () => round((float) $this->resource->getAttribute('net_paid'), 2)
            ),
            'outstanding_balance' => $this->when(
                array_key_exists('outstanding_balance', $this->resource->getAttributes()),
                fn () => round((float) $this->resource->getAttribute('outstanding_balance'), 2)
            ),
            'special_requests' => $this->special_requests,
            'created_by' => $this->created_by,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->cancelled_by,
            'cancellation_reason' => $this->cancellation_reason,
            'primary_guest' => $this->whenLoaded('primaryGuest', fn () => $this->primaryGuest ? new GuestResource($this->primaryGuest) : null),
            'guests' => GuestResource::collection($this->whenLoaded('guests')),
            'reservation_rooms' => ReservationRoomResource::collection($this->whenLoaded('reservationRooms')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
