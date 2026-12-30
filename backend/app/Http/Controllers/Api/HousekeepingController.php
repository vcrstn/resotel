<?php

namespace App\Http\Controllers\Api;

use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Housekeeping\AssignHousekeepingTaskRequest;
use App\Http\Requests\Housekeeping\CancelHousekeepingTaskRequest;
use App\Http\Requests\Housekeeping\ConfirmRoomReadinessRequest;
use App\Http\Requests\Housekeeping\ReportHousekeepingCompletionRequest;
use App\Http\Requests\Housekeeping\StoreHousekeepingTaskRequest;
use App\Http\Requests\Housekeeping\UpdateHousekeepingStatusRequest;
use App\Http\Resources\HousekeepingTaskResource;
use App\Models\HousekeepingTask;
use App\Services\HousekeepingService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class HousekeepingController extends Controller
{
    public function __construct(
        private readonly HousekeepingService $housekeepingService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'task_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'priority' => ['sometimes', 'nullable', 'string', 'max:50'],
            'room_id' => ['sometimes', 'nullable', 'integer'],
            'assigned_staff_id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'scheduled_for' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = HousekeepingTask::query()->with([
            'room.roomType',
            'assignedStaff',
            'assignedBy',
            'createdBy',
            'completedBy',
            'verifiedBy',
        ]);

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('task_type')) {
            $query->where('task_type', strtolower(trim((string) $request->query('task_type'))));
        }

        if ($request->filled('priority')) {
            $query->where('priority', strtolower(trim((string) $request->query('priority'))));
        }

        if ($request->filled('room_id') && is_numeric($request->query('room_id'))) {
            $query->where('room_id', (int) $request->query('room_id'));
        }

        if ($request->filled('assigned_staff_id')) {
            $val = strtolower(trim((string) $request->query('assigned_staff_id')));
            if ($val === 'unassigned') {
                $query->whereNull('assigned_staff_id');
            } elseif (is_numeric($val)) {
                $query->where('assigned_staff_id', (int) $val);
            }
        }

        if ($request->filled('scheduled_for')) {
            $query->whereDate('scheduled_for', trim((string) $request->query('scheduled_for')));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('scheduled_for', '>=', trim((string) $request->query('date_from')));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('scheduled_for', '<=', trim((string) $request->query('date_to')));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'task_code', $search);
                SqlLike::orWhereContains($q, 'notes', $search);
                $q->orWhereHas('room', static function ($rq) use ($search): void {
                    SqlLike::whereContains($rq, 'room_number', $search);
                })
                    ->orWhereHas('assignedStaff', static function ($sq) use ($search): void {
                        SqlLike::whereContains($sq, 'first_name', $search);
                        SqlLike::orWhereContains($sq, 'last_name', $search);
                        SqlLike::orWhereContains($sq, 'employee_number', $search);
                    });
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $tasks = $query
            ->orderByDesc('scheduled_for')
            ->orderByDesc('id')
            ->paginate($perPage);

        $agg = HousekeepingTask::query()
            ->whereNull('deleted_at')
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as in_progress_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as awaiting_inspection_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as completed_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as cancelled_count, '
                .'COALESCE(SUM(CASE WHEN assigned_staff_id IS NULL AND status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as unassigned_open_count, '
                .'COALESCE(SUM(CASE WHEN priority = ? AND status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as high_priority_open_count',
                [
                    HousekeepingTaskStatus::PENDING->value,
                    HousekeepingTaskStatus::IN_PROGRESS->value,
                    HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                    HousekeepingTaskStatus::COMPLETED->value,
                    HousekeepingTaskStatus::CANCELLED->value,
                    HousekeepingTaskStatus::PENDING->value,
                    HousekeepingTaskStatus::IN_PROGRESS->value,
                    HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                    HousekeepingPriority::HIGH->value,
                    HousekeepingTaskStatus::PENDING->value,
                    HousekeepingTaskStatus::IN_PROGRESS->value,
                    HousekeepingTaskStatus::AWAITING_INSPECTION->value,
                ]
            )
            ->first();

        return HousekeepingTaskResource::collection($tasks)->additional([
            'summary' => [
                'total' => (int) ($agg->total ?? 0),
                'pending' => (int) ($agg->pending_count ?? 0),
                'in_progress' => (int) ($agg->in_progress_count ?? 0),
                'awaiting_inspection' => (int) ($agg->awaiting_inspection_count ?? 0),
                'completed' => (int) ($agg->completed_count ?? 0),
                'cancelled' => (int) ($agg->cancelled_count ?? 0),
                'unassigned_open' => (int) ($agg->unassigned_open_count ?? 0),
                'high_priority_open' => (int) ($agg->high_priority_open_count ?? 0),
            ],
        ]);
    }

    public function show(HousekeepingTask $housekeepingTask): JsonResponse
    {
        $this->loadRelations($housekeepingTask);

        return response()->json([
            'data' => new HousekeepingTaskResource($housekeepingTask),
        ]);
    }

    public function store(StoreHousekeepingTaskRequest $request): JsonResponse
    {
        $task = $this->housekeepingService->createTask(
            data: $request->validated(),
            actor: $request->user(),
        );

        $this->loadRelations($task);

        return response()->json([
            'message' => 'Housekeeping task created successfully.',
            'data' => new HousekeepingTaskResource($task),
        ], Response::HTTP_CREATED);
    }

    public function assign(AssignHousekeepingTaskRequest $request, HousekeepingTask $housekeepingTask): JsonResponse
    {
        $updated = $this->housekeepingService->assignStaff(
            task: $housekeepingTask,
            staffProfileId: (int) $request->validated()['assigned_staff_id'],
            actor: $request->user(),
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Housekeeping staff assigned successfully.',
            'data' => new HousekeepingTaskResource($updated),
        ]);
    }

    public function start(Request $request, HousekeepingTask $housekeepingTask): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->housekeepingService->startTask(
            task: $housekeepingTask,
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Housekeeping task started successfully.',
            'data' => new HousekeepingTaskResource($updated),
        ]);
    }

    public function reportCompletion(
        ReportHousekeepingCompletionRequest $request,
        HousekeepingTask $housekeepingTask,
    ): JsonResponse {
        $updated = $this->housekeepingService->reportCompletion(
            task: $housekeepingTask,
            actor: $request->user(),
            completionNotes: $request->validated()['completion_notes'] ?? null,
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Housekeeping completion reported and awaiting inspection.',
            'data' => new HousekeepingTaskResource($updated),
        ]);
    }

    public function confirmReadiness(
        ConfirmRoomReadinessRequest $request,
        HousekeepingTask $housekeepingTask,
    ): JsonResponse {
        $validated = $request->validated();

        $result = $this->housekeepingService->confirmReadiness(
            task: $housekeepingTask,
            actor: $request->user(),
            verificationNotes: $validated['verification_notes'] ?? null,
            completionNotes: $validated['completion_notes'] ?? null,
        );

        $this->loadRelations($result['task']);

        return response()->json([
            'message' => $result['room_marked_available']
                ? 'Housekeeping task completed and room marked available.'
                : 'Housekeeping task completed; room remains unavailable due to other active constraints.',
            'data' => new HousekeepingTaskResource($result['task']),
            'room_marked_available' => $result['room_marked_available'],
        ]);
    }

    public function updateStatus(
        UpdateHousekeepingStatusRequest $request,
        HousekeepingTask $housekeepingTask,
    ): JsonResponse {
        $result = $this->housekeepingService->updateStatus(
            task: $housekeepingTask,
            data: $request->validated(),
            actor: $request->user(),
        );

        $this->loadRelations($result['task']);

        return response()->json([
            'message' => 'Housekeeping task status updated successfully.',
            'data' => new HousekeepingTaskResource($result['task']),
            'room_marked_available' => $result['room_marked_available'],
        ]);
    }

    public function cancel(CancelHousekeepingTaskRequest $request, HousekeepingTask $housekeepingTask): JsonResponse
    {
        $updated = $this->housekeepingService->cancelTask(
            task: $housekeepingTask,
            actor: $request->user(),
            reason: $request->validated()['reason'],
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Housekeeping task cancelled successfully.',
            'data' => new HousekeepingTaskResource($updated),
        ]);
    }

    public function destroy(Request $request, HousekeepingTask $housekeepingTask): JsonResponse
    {
        $deleted = $this->housekeepingService->deleteTask(
            task: $housekeepingTask,
            actor: $request->user(),
        );

        return response()->json([
            'message' => "Housekeeping task {$deleted->task_code} deleted successfully.",
        ]);
    }

    private function loadRelations(HousekeepingTask $task): void
    {
        $task->refresh()->load([
            'room.roomType',
            'assignedStaff',
            'assignedBy',
            'createdBy',
            'completedBy',
            'verifiedBy',
        ]);
    }
}
