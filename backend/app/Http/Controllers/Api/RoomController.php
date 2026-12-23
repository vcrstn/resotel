<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\StoreRoomRequest;
use App\Http\Requests\Rooms\UpdateRoomRequest;
use App\Http\Requests\Rooms\UpdateRoomStatusRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\RoomStatusLogResource;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Services\RoomStatusService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RoomController extends Controller
{
    public function __construct(
        private readonly RoomStatusService $roomStatusService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'room_type_id' => ['sometimes', 'nullable', 'integer'],
            'floor' => ['sometimes', 'nullable', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = Room::query()->with('roomType');

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('room_type_id') && is_numeric($request->query('room_type_id'))) {
            $query->where('room_type_id', (int) $request->query('room_type_id'));
        }

        if ($request->filled('floor') && is_numeric($request->query('floor'))) {
            $query->where('floor', (int) $request->query('floor'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'room_number', $search);
                SqlLike::orWhereContains($q, 'description', $search);
                $q->orWhereHas('roomType', static function ($rtQuery) use ($search): void {
                    SqlLike::whereContains($rtQuery, 'name', $search);
                });
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $rooms = $query
            ->orderBy('floor')
            ->orderBy('room_number')
            ->paginate($perPage);

        $statusCounts = Room::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $availableCount = (int) ($statusCounts[RoomStatus::AVAILABLE->value] ?? 0);
        $occupiedCount = (int) ($statusCounts[RoomStatus::OCCUPIED->value] ?? 0);
        $cleaningCount = (int) ($statusCounts[RoomStatus::CLEANING->value] ?? 0);
        $maintenanceCount = (int) ($statusCounts[RoomStatus::MAINTENANCE->value] ?? 0);
        $inactiveCount = (int) ($statusCounts[RoomStatus::INACTIVE->value] ?? 0);

        return RoomResource::collection($rooms)->additional([
            'summary' => [
                'total' => $availableCount + $occupiedCount + $cleaningCount + $maintenanceCount + $inactiveCount,
                'available' => $availableCount,
                'occupied' => $occupiedCount,
                'cleaning' => $cleaningCount,
                'maintenance' => $maintenanceCount,
                'inactive' => $inactiveCount,
            ],
        ]);
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $room = DB::transaction(function () use ($validated, $request): Room {
            $initialStatus = RoomStatus::from($validated['status'] ?? RoomStatus::AVAILABLE->value);

            $created = Room::query()->create([
                'room_type_id' => $validated['room_type_id'],
                'room_number' => $validated['room_number'],
                'floor' => $validated['floor'],
                'status' => $initialStatus,
                'description' => $validated['description'] ?? null,
            ]);

            RoomStatusLog::query()->create([
                'room_id' => $created->id,
                'from_status' => null,
                'to_status' => $initialStatus,
                'reason' => 'Room created',
                'changed_by' => $request->user()?->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Room::class,
                'subject_id' => $created->id,
                'event' => 'created',
                'description' => "Room {$created->room_number} created.",
                'properties' => [
                    'room_number' => $created->room_number,
                    'room_type_id' => $created->room_type_id,
                    'floor' => $created->floor,
                    'status' => $created->status?->value,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $created;
        });

        $room->load('roomType');

        return response()->json([
            'message' => 'Room created successfully.',
            'data' => new RoomResource($room),
        ], Response::HTTP_CREATED);
    }

    public function show(Room $room): JsonResponse
    {
        $room->load([
            'roomType',
            'statusLogs' => static function ($query): void {
                $query->with('changedBy')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(10);
            },
        ]);

        return response()->json([
            'data' => new RoomResource($room),
        ]);
    }

    public function update(UpdateRoomRequest $request, Room $room): JsonResponse
    {
        $validated = $request->validated();

        $requestedStatus = array_key_exists('status', $validated)
            ? RoomStatus::from($validated['status'])
            : null;
        $statusReason = $validated['status_reason'] ?? null;

        unset($validated['status'], $validated['status_reason']);

        DB::transaction(function () use ($room, $validated, $requestedStatus, $statusReason, $request): void {
            if ($validated !== []) {
                $before = [
                    'room_type_id' => $room->room_type_id,
                    'room_number' => $room->room_number,
                    'floor' => $room->floor,
                    'description' => $room->description,
                ];

                $room->fill($validated);
                $dirtyKeys = array_keys($room->getDirty());
                $room->save();

                if ($dirtyKeys !== []) {
                    ActivityLog::query()->create([
                        'subject_type' => Room::class,
                        'subject_id' => $room->id,
                        'event' => 'updated',
                        'description' => "Room {$room->room_number} details updated.",
                        'properties' => [
                            'changed_fields' => $dirtyKeys,
                            'before' => $before,
                            'after' => [
                                'room_type_id' => $room->room_type_id,
                                'room_number' => $room->room_number,
                                'floor' => $room->floor,
                                'description' => $room->description,
                            ],
                        ],
                        'causer_id' => $request->user()?->id,
                    ]);
                }
            }

            if ($requestedStatus !== null && $requestedStatus !== $room->status) {
                $this->roomStatusService->transitionManually(
                    room: $room,
                    targetStatus: $requestedStatus,
                    actor: $request->user(),
                    reason: $statusReason,
                );
            }
        });

        $room->refresh()->load('roomType');

        return response()->json([
            'message' => 'Room updated successfully.',
            'data' => new RoomResource($room),
        ]);
    }

    public function updateStatus(UpdateRoomStatusRequest $request, Room $room): JsonResponse
    {
        $validated = $request->validated();

        $statusLog = $this->roomStatusService->transitionManually(
            room: $room,
            targetStatus: RoomStatus::from($validated['status']),
            actor: $request->user(),
            reason: $validated['reason'] ?? null,
        );

        $room->refresh()->load('roomType');
        $statusLog->load('changedBy');

        return response()->json([
            'message' => 'Room status updated successfully.',
            'data' => new RoomResource($room),
            'status_log' => new RoomStatusLogResource($statusLog),
        ]);
    }

    public function statusLogs(Request $request, Room $room): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $logs = $room->statusLogs()
            ->with('changedBy')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return RoomStatusLogResource::collection($logs);
    }

    public function destroy(Request $request, Room $room): JsonResponse
    {
        if ($room->status === RoomStatus::OCCUPIED || $this->roomStatusService->hasActiveReservation($room)) {
            return response()->json([
                'message' => 'Cannot delete a room that is occupied or referenced by an active reservation.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($this->roomStatusService->hasOpenHousekeepingTask($room)) {
            return response()->json([
                'message' => 'Cannot delete a room with open housekeeping tasks. Complete or cancel open tasks first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($this->roomStatusService->hasAnyOpenMaintenance($room)) {
            return response()->json([
                'message' => 'Cannot delete a room with open maintenance requests. Close or cancel open requests first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($room, $request): void {
            ActivityLog::query()->create([
                'subject_type' => Room::class,
                'subject_id' => $room->id,
                'event' => 'deleted',
                'description' => "Room {$room->room_number} archived.",
                'properties' => [
                    'room_number' => $room->room_number,
                    'room_type_id' => $room->room_type_id,
                    'status' => $room->status?->value,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            $room->delete();
        });

        return response()->json([
            'message' => 'Room deleted successfully.',
        ]);
    }
}
