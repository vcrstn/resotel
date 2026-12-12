<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_code' => $this->payment_code,
            'reservation_id' => $this->reservation_id,
            'guest_id' => $this->guest_id,
            'transaction_type' => $this->transaction_type?->value,
            'transaction_type_label' => $this->transaction_type?->label(),
            'method' => $this->method?->value,
            'method_label' => $this->method?->label(),
            'amount' => round((float) $this->amount, 2),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reference_number' => $this->reference_number,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'notes' => $this->notes,
            'received_by' => $this->received_by,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->voided_by,
            'void_reason' => $this->void_reason,
            'reservation' => $this->whenLoaded('reservation', fn () => $this->reservation ? [
                'id' => $this->reservation->id,
                'reservation_code' => $this->reservation->reservation_code,
                'status' => $this->reservation->status?->value,
                'payment_status' => $this->reservation->payment_status?->value,
                'total_amount' => round((float) $this->reservation->total_amount, 2),
            ] : null),
            'guest' => $this->whenLoaded('guest', fn () => $this->guest ? [
                'id' => $this->guest->id,
                'full_name' => $this->guest->full_name,
                'email' => $this->guest->email,
                'phone' => $this->guest->phone,
            ] : null),
            'received_by_user' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy ? [
                'id' => $this->receivedBy->id,
                'name' => $this->receivedBy->name,
                'email' => $this->receivedBy->email,
            ] : null),
            'voided_by_user' => $this->whenLoaded('voidedBy', fn () => $this->voidedBy ? [
                'id' => $this->voidedBy->id,
                'name' => $this->voidedBy->name,
                'email' => $this->voidedBy->email,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
