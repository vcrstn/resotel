<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationRoomStatus;
use App\Enums\RoomTypeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomTypes\StoreRoomTypeRequest;
use App\Http\Requests\RoomTypes\UpdateRoomTypeRequest;
use App\Http\Resources\RoomTypeResource;
use App\Models\ActivityLog;
use App\Models\RoomType;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RoomTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'min_occupancy' => ['sometimes', 'nullable', 'integer'],
            'max_price' => ['sometimes', 'nullable', 'numeric'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = RoomType::query()->withCount('rooms');

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('min_occupancy') && is_numeric($request->query('min_occupancy'))) {
            $query->where('max_occupancy', '>=', (int) $request->query('min_occupancy'));
        }

        if ($request->filled('max_price') && is_numeric($request->query('max_price'))) {
            $query->where('base_price', '<=', (float) $request->query('max_price'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'name', $search);
                SqlLike::orWhereContains($q, 'bed_type', $search);
                SqlLike::orWhereContains($q, 'description', $search);
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $roomTypes = $query
            ->orderBy('name')
            ->paginate($perPage);

        $statusCounts = RoomType::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $activeCount = (int) ($statusCounts[RoomTypeStatus::ACTIVE->value] ?? 0);
        $inactiveCount = (int) ($statusCounts[RoomTypeStatus::INACTIVE->value] ?? 0);

        return RoomTypeResource::collection($roomTypes)->additional([
            'summary' => [
                'total' => $activeCount + $inactiveCount,
                'active' => $activeCount,
                'inactive' => $inactiveCount,
            ],
        ]);
    }

    public function store(StoreRoomTypeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $roomType = DB::transaction(function () use ($validated, $request): RoomType {
            $created = RoomType::query()->create([
                ...$validated,
                'status' => $validated['status'] ?? RoomTypeStatus::ACTIVE->value,
            ]);

            ActivityLog::query()->create([
                'subject_type' => RoomType::class,
                'subject_id' => $created->id,
                'event' => 'created',
                'description' => "Room type '{$created->name}' created.",
                'properties' => [
                    'name' => $created->name,
                    'base_price' => (string) $created->base_price,
                    'max_occupancy' => $created->max_occupancy,
                    'status' => $created->status?->value,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $created;
        });

        $roomType->loadCount('rooms');

        return response()->json([
            'message' => 'Room type created successfully.',
            'data' => new RoomTypeResource($roomType),
        ], Response::HTTP_CREATED);
    }

    public function show(RoomType $roomType): JsonResponse
    {
        $roomType->loadCount('rooms');

        return response()->json([
            'data' => new RoomTypeResource($roomType),
        ]);
    }

    public function update(UpdateRoomTypeRequest $request, RoomType $roomType): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($roomType, $validated, $request): void {
            $before = [
                'name' => $roomType->name,
                'base_price' => (string) $roomType->base_price,
                'max_occupancy' => $roomType->max_occupancy,
                'status' => $roomType->status?->value,
            ];

            $roomType->fill($validated);
            $dirtyKeys = array_keys($roomType->getDirty());
            $roomType->save();

            if ($dirtyKeys !== []) {
                ActivityLog::query()->create([
                    'subject_type' => RoomType::class,
                    'subject_id' => $roomType->id,
                    'event' => 'updated',
                    'description' => "Room type '{$roomType->name}' updated.",
                    'properties' => [
                        'changed_fields' => $dirtyKeys,
                        'before' => $before,
                        'after' => [
                            'name' => $roomType->name,
                            'base_price' => (string) $roomType->base_price,
                            'max_occupancy' => $roomType->max_occupancy,
                            'status' => $roomType->status?->value,
                        ],
                    ],
                    'causer_id' => $request->user()?->id,
                ]);
            }
        });

        $roomType->refresh()->loadCount('rooms');

        return response()->json([
            'message' => 'Room type updated successfully.',
            'data' => new RoomTypeResource($roomType),
        ]);
    }

    public function destroy(Request $request, RoomType $roomType): JsonResponse
    {
        if ($roomType->rooms()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a room type that still has physical rooms assigned. Deactivate it instead.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $hasActiveBookings = $roomType->reservationRooms()
            ->whereIn('status', [
                ReservationRoomStatus::RESERVED->value,
                ReservationRoomStatus::CHECKED_IN->value,
            ])
            ->exists();

        if ($hasActiveBookings) {
            return response()->json([
                'message' => 'Cannot delete a room type with active reservations. Deactivate it instead.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($roomType, $request): void {
            ActivityLog::query()->create([
                'subject_type' => RoomType::class,
                'subject_id' => $roomType->id,
                'event' => 'deleted',
                'description' => "Room type '{$roomType->name}' archived.",
                'properties' => [
                    'name' => $roomType->name,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            $roomType->delete();
        });

        return response()->json([
            'message' => 'Room type deleted successfully.',
        ]);
    }
}
