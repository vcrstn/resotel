<?php

namespace App\Http\Controllers\Api;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiries\UpdateInquiryRequest;
use App\Http\Resources\ReservationInquiryResource;
use App\Models\ActivityLog;
use App\Models\ReservationInquiry;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class InquiryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = ReservationInquiry::query()->with('handledBy:id,name');

        if ($request->filled('status')) {
            $status = strtolower(trim((string) $request->query('status')));
            if (in_array($status, InquiryStatus::values(), true)) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'reference', $search);
                SqlLike::orWhereContains($q, 'full_name', $search);
                SqlLike::orWhereContains($q, 'email', $search);
                SqlLike::orWhereContains($q, 'contact_number', $search);
                SqlLike::orWhereContains($q, 'preferred_room_type', $search);
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $inquiries = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $statusCounts = ReservationInquiry::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];
        $total = 0;
        foreach (InquiryStatus::values() as $statusValue) {
            $count = (int) ($statusCounts[$statusValue] ?? 0);
            $counts[$statusValue] = $count;
            $total += $count;
        }

        return ReservationInquiryResource::collection($inquiries)->additional([
            'summary' => [
                'total' => $total,
                ...$counts,
            ],
        ]);
    }

    public function show(ReservationInquiry $inquiry): JsonResponse
    {
        $inquiry->load('handledBy:id,name');

        return response()->json([
            'data' => new ReservationInquiryResource($inquiry),
        ]);
    }

    public function update(UpdateInquiryRequest $request, ReservationInquiry $inquiry): JsonResponse
    {
        $validated = $request->validated();

        $updatedInquiry = DB::transaction(function () use ($inquiry, $validated, $request): ReservationInquiry {
            /** @var ReservationInquiry $lockedInquiry */
            $lockedInquiry = ReservationInquiry::query()
                ->whereKey($inquiry->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = [
                'status' => $lockedInquiry->status?->value ?? (string) $lockedInquiry->status,
                'internal_notes' => $lockedInquiry->internal_notes,
            ];

            if (array_key_exists('status', $validated)) {
                $lockedInquiry->status = InquiryStatus::from($validated['status']);
            }

            if (array_key_exists('internal_notes', $validated)) {
                $lockedInquiry->internal_notes = $validated['internal_notes'];
            }

            $dirtyKeys = array_keys($lockedInquiry->getDirty());

            if ($dirtyKeys !== []) {
                $lockedInquiry->handled_by = $request->user()?->id;
                $lockedInquiry->handled_at = now();
                $lockedInquiry->save();

                ActivityLog::query()->create([
                    'subject_type' => ReservationInquiry::class,
                    'subject_id' => $lockedInquiry->id,
                    'event' => 'updated',
                    'description' => "Reservation inquiry '{$lockedInquiry->reference}' updated.",
                    'properties' => [
                        'changed_fields' => $dirtyKeys,
                        'before' => $before,
                        'after' => [
                            'status' => $lockedInquiry->status?->value ?? (string) $lockedInquiry->status,
                            'internal_notes' => $lockedInquiry->internal_notes,
                        ],
                    ],
                    'causer_id' => $request->user()?->id,
                ]);
            }

            return $lockedInquiry;
        });

        $updatedInquiry->load('handledBy:id,name');

        return response()->json([
            'message' => 'Inquiry updated successfully.',
            'data' => new ReservationInquiryResource($updatedInquiry),
        ]);
    }
}
