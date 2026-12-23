<?php

namespace App\Http\Controllers\Api;

use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\AssignMaintenanceRequest;
use App\Http\Requests\Maintenance\CancelMaintenanceRequest;
use App\Http\Requests\Maintenance\ReportMaintenanceCompletionRequest;
use App\Http\Requests\Maintenance\StoreMaintenanceRequest;
use App\Http\Requests\Maintenance\UpdateMaintenanceStatusRequest;
use App\Http\Requests\Maintenance\VerifyCloseMaintenanceRequest;
use App\Http\Resources\HousekeepingTaskResource;
use App\Http\Resources\MaintenanceRequestResource;
use App\Models\MaintenanceRequest;
use App\Services\MaintenanceService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceController extends Controller
{
    public function __construct(
        private readonly MaintenanceService $maintenanceService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'priority' => ['sometimes', 'nullable', 'string', 'max:50'],
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'location_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'room_id' => ['sometimes', 'nullable', 'integer'],
            'assigned_staff_id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'room_out_of_service' => ['sometimes', 'nullable', 'string', 'max:20'],
            'reported_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'reported_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = MaintenanceRequest::query()->with([
            'room.roomType',
            'assignedStaff',
            'reportedBy',
            'assignedBy',
            'completedBy',
            'verifiedBy',
        ]);

        if ($request->filled('status')) {
            $query->where('status', strtolower(trim((string) $request->query('status'))));
        }

        if ($request->filled('priority')) {
            $query->where('priority', strtolower(trim((string) $request->query('priority'))));
        }

        if ($request->filled('category')) {
            $query->where('category', strtolower(trim((string) $request->query('category'))));
        }

        if ($request->filled('location_type')) {
            $query->where('location_type', strtolower(trim((string) $request->query('location_type'))));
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

        if ($request->filled('room_out_of_service')) {
            $oos = filter_var($request->query('room_out_of_service'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($oos !== null) {
                $query->where('room_out_of_service', $oos);
            }
        }

        if ($request->filled('reported_from')) {
            $query->whereDate('reported_at', '>=', trim((string) $request->query('reported_from')));
        }

        if ($request->filled('reported_to')) {
            $query->whereDate('reported_at', '<=', trim((string) $request->query('reported_to')));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'request_code', $search);
                SqlLike::orWhereContains($q, 'description', $search);
                SqlLike::orWhereContains($q, 'common_location', $search);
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

        $requests = $query
            ->orderByDesc('reported_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $agg = MaintenanceRequest::query()
            ->toBase()
            ->selectRaw(
                'COUNT(*) as total, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as in_progress_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as awaiting_verification_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as completed_count, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as cancelled_count, '
                .'COALESCE(SUM(CASE WHEN assigned_staff_id IS NULL AND status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as unassigned_open_count, '
                .'COALESCE(SUM(CASE WHEN priority = ? AND status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as urgent_open_count, '
                .'COALESCE(SUM(CASE WHEN room_out_of_service = 1 AND status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as out_of_service_open_count',
                [
                    MaintenanceRequestStatus::PENDING->value,
                    MaintenanceRequestStatus::IN_PROGRESS->value,
                    MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                    MaintenanceRequestStatus::COMPLETED->value,
                    MaintenanceRequestStatus::CANCELLED->value,
                    MaintenanceRequestStatus::PENDING->value,
                    MaintenanceRequestStatus::IN_PROGRESS->value,
                    MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                    MaintenancePriority::URGENT->value,
                    MaintenanceRequestStatus::PENDING->value,
                    MaintenanceRequestStatus::IN_PROGRESS->value,
                    MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                    MaintenanceRequestStatus::PENDING->value,
                    MaintenanceRequestStatus::IN_PROGRESS->value,
                    MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
                ]
            )
            ->first();

        return MaintenanceRequestResource::collection($requests)->additional([
            'summary' => [
                'total' => (int) ($agg->total ?? 0),
                'pending' => (int) ($agg->pending_count ?? 0),
                'in_progress' => (int) ($agg->in_progress_count ?? 0),
                'awaiting_verification' => (int) ($agg->awaiting_verification_count ?? 0),
                'completed' => (int) ($agg->completed_count ?? 0),
                'cancelled' => (int) ($agg->cancelled_count ?? 0),
                'unassigned_open' => (int) ($agg->unassigned_open_count ?? 0),
                'urgent_open' => (int) ($agg->urgent_open_count ?? 0),
                'out_of_service_open' => (int) ($agg->out_of_service_open_count ?? 0),
            ],
        ]);
    }

    public function show(MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $this->loadRelations($maintenanceRequest);

        return response()->json([
            'data' => new MaintenanceRequestResource($maintenanceRequest),
        ]);
    }

    public function store(StoreMaintenanceRequest $request): JsonResponse
    {
        $created = $this->maintenanceService->createRequest(
            data: $request->validated(),
            actor: $request->user(),
        );

        $this->loadRelations($created);

        return response()->json([
            'message' => 'Maintenance request created successfully.',
            'data' => new MaintenanceRequestResource($created),
        ], Response::HTTP_CREATED);
    }

    public function assign(AssignMaintenanceRequest $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $updated = $this->maintenanceService->assignStaff(
            request: $maintenanceRequest,
            staffProfileId: (int) $request->validated()['assigned_staff_id'],
            actor: $request->user(),
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Maintenance staff assigned successfully.',
            'data' => new MaintenanceRequestResource($updated),
        ]);
    }

    public function start(Request $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->maintenanceService->startRequest(
            request: $maintenanceRequest,
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Maintenance work started successfully.',
            'data' => new MaintenanceRequestResource($updated),
        ]);
    }

    public function reportCompletion(
        ReportMaintenanceCompletionRequest $request,
        MaintenanceRequest $maintenanceRequest,
    ): JsonResponse {
        $validated = $request->validated();

        $updated = $this->maintenanceService->reportCompletion(
            request: $maintenanceRequest,
            resolutionNotes: $validated['resolution_notes'],
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
        );

        $this->loadRelations($updated);

        return response()->json([
            'message' => 'Maintenance completion reported and awaiting verification.',
            'data' => new MaintenanceRequestResource($updated),
        ]);
    }

    public function verifyClose(
        VerifyCloseMaintenanceRequest $request,
        MaintenanceRequest $maintenanceRequest,
    ): JsonResponse {
        $result = $this->maintenanceService->verifyAndClose(
            request: $maintenanceRequest,
            data: $request->validated(),
            actor: $request->user(),
        );

        $this->loadRelations($result['maintenance_request']);

        $postRepairTask = $result['post_repair_task'];
        if ($postRepairTask !== null) {
            $postRepairTask->load('room.roomType');
        }

        return response()->json([
            'message' => 'Maintenance request verified and closed successfully.',
            'data' => new MaintenanceRequestResource($result['maintenance_request']),
            'post_repair_task' => $postRepairTask ? new HousekeepingTaskResource($postRepairTask) : null,
        ]);
    }

    public function updateStatus(
        UpdateMaintenanceStatusRequest $request,
        MaintenanceRequest $maintenanceRequest,
    ): JsonResponse {
        $result = $this->maintenanceService->updateStatus(
            request: $maintenanceRequest,
            data: $request->validated(),
            actor: $request->user(),
        );

        $this->loadRelations($result['maintenance_request']);

        $postRepairTask = $result['post_repair_task'];
        if ($postRepairTask !== null) {
            $postRepairTask->load('room.roomType');
        }

        return response()->json([
            'message' => 'Maintenance request status updated successfully.',
            'data' => new MaintenanceRequestResource($result['maintenance_request']),
            'post_repair_task' => $postRepairTask ? new HousekeepingTaskResource($postRepairTask) : null,
        ]);
    }

    public function cancel(CancelMaintenanceRequest $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $result = $this->maintenanceService->cancelRequest(
            request: $maintenanceRequest,
            actor: $request->user(),
            reason: $request->validated()['reason'] ?? null,
        );

        $this->loadRelations($result['maintenance_request']);

        return response()->json([
            'message' => 'Maintenance request cancelled successfully.',
            'data' => new MaintenanceRequestResource($result['maintenance_request']),
        ]);
    }

    private function loadRelations(MaintenanceRequest $maintenanceRequest): void
    {
        $maintenanceRequest->refresh()->load([
            'room.roomType',
            'assignedStaff',
            'reportedBy',
            'assignedBy',
            'completedBy',
            'verifiedBy',
            'housekeepingTasks.room.roomType',
        ]);
    }
}
