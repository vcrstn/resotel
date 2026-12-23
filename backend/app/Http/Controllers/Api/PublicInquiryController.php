<?php

namespace App\Http\Controllers\Api;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiries\StorePublicInquiryRequest;
use App\Http\Resources\PublicInquiryResource;
use App\Models\ReservationInquiry;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PublicInquiryController extends Controller
{
    /**
     * Accept and persist a public reservation inquiry without creating a Guest or Reservation record.
     */
    public function store(StorePublicInquiryRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $inquiry = new ReservationInquiry;
        $inquiry->fill([
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'contact_number' => $validated['contact_number'] ?? null,
            'preferred_room_type' => $validated['preferred_room_type'],
            'check_in_date' => $validated['check_in_date'],
            'check_out_date' => $validated['check_out_date'],
            'guests_count' => $validated['guests_count'],
            'guests_label' => $validated['guests_label'] ?? null,
            'special_requests' => $validated['special_requests'] ?? null,
        ]);
        $inquiry->forceFill([
            'reference' => ReservationInquiry::generateUniqueReference(),
            'status' => InquiryStatus::NEW,
            'source' => 'landing_page',
            'ip_address' => $request->ip(),
        ]);
        $inquiry->save();

        return response()->json([
            'message' => 'Your reservation inquiry has been received. Our reservations team will contact you shortly.',
            'data' => new PublicInquiryResource($inquiry),
        ], Response::HTTP_CREATED);
    }
}
