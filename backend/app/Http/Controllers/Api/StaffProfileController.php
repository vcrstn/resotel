<?php

namespace App\Http\Controllers\Api;

use App\Enums\EmploymentStatus;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\StaffDepartment;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffProfiles\StoreStaffProfileRequest;
use App\Http\Requests\StaffProfiles\UpdateStaffProfileRequest;
use App\Http\Resources\StaffProfileResource;
use App\Models\ActivityLog;
use App\Models\StaffProfile;
use App\Support\SqlLike;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class StaffProfileController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'department' => ['sometimes', 'nullable', 'string', 'max:50'],
            'employment_status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'has_account' => ['sometimes', 'nullable', 'string', 'max:20'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = StaffProfile::query();
        if ($request->user()?->can('users.view')) {
            $query->with('user');
        }

        if ($request->filled('department')) {
            $query->where('department', strtolower(trim((string) $request->query('department'))));
        }

        if ($request->filled('employment_status')) {
            $query->where('employment_status', strtolower(trim((string) $request->query('employment_status'))));
        }

        if ($request->has('has_account') && $request->query('has_account') !== '') {
            $hasAccount = filter_var($request->query('has_account'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasAccount === true) {
                $query->whereNotNull('user_id');
            } elseif ($hasAccount === false) {
                $query->whereNull('user_id');
            }
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'employee_number', $search);
                SqlLike::orWhereContains($q, 'first_name', $search);
                SqlLike::orWhereContains($q, 'middle_name', $search);
                SqlLike::orWhereContains($q, 'last_name', $search);
                SqlLike::orWhereContains($q, 'position', $search);
                SqlLike::orWhereContains($q, 'contact_number', $search);
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $profiles = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($perPage);

        $statusCounts = StaffProfile::query()
            ->selectRaw('employment_status, COUNT(*) as aggregate')
            ->groupBy('employment_status')
            ->toBase()
            ->pluck('aggregate', 'employment_status');

        $departmentCounts = StaffProfile::query()
            ->selectRaw('department, COUNT(*) as aggregate')
            ->groupBy('department')
            ->toBase()
            ->pluck('aggregate', 'department');

        $activeCount = (int) ($statusCounts[EmploymentStatus::ACTIVE->value] ?? 0);
        $onLeaveCount = (int) ($statusCounts[EmploymentStatus::ON_LEAVE->value] ?? 0);
        $inactiveCount = (int) ($statusCounts[EmploymentStatus::INACTIVE->value] ?? 0);
        $terminatedCount = (int) ($statusCounts[EmploymentStatus::TERMINATED->value] ?? 0);
        $totalCount = $activeCount + $onLeaveCount + $inactiveCount + $terminatedCount;
        $withAccountCount = (int) StaffProfile::query()->whereNotNull('user_id')->count();

        return StaffProfileResource::collection($profiles)->additional([
            'summary' => [
                'total' => $totalCount,
                'active' => $activeCount,
                'on_leave' => $onLeaveCount,
                'inactive' => $inactiveCount,
                'terminated' => $terminatedCount,
                'with_account' => $withAccountCount,
                'without_account' => $totalCount - $withAccountCount,
                'by_department' => [
                    StaffDepartment::ADMINISTRATION->value => (int) ($departmentCounts[StaffDepartment::ADMINISTRATION->value] ?? 0),
                    StaffDepartment::MANAGEMENT->value => (int) ($departmentCounts[StaffDepartment::MANAGEMENT->value] ?? 0),
                    StaffDepartment::FRONT_OFFICE->value => (int) ($departmentCounts[StaffDepartment::FRONT_OFFICE->value] ?? 0),
                    StaffDepartment::HOUSEKEEPING->value => (int) ($departmentCounts[StaffDepartment::HOUSEKEEPING->value] ?? 0),
                    StaffDepartment::MAINTENANCE->value => (int) ($departmentCounts[StaffDepartment::MAINTENANCE->value] ?? 0),
                ],
            ],
        ]);
    }

    public function store(StoreStaffProfileRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $staffProfile = DB::transaction(function () use ($validated, $request): StaffProfile {
            $baseAttributes = [
                ...$validated,
                'employment_status' => $validated['employment_status'] ?? EmploymentStatus::ACTIVE->value,
            ];

            if (! empty($validated['employee_number'])) {
                $profile = StaffProfile::query()->create($baseAttributes);
            } else {
                $profile = $this->createStaffProfileWithUniqueEmployeeNumber($baseAttributes);
            }

            ActivityLog::query()->create([
                'subject_type' => StaffProfile::class,
                'subject_id' => $profile->id,
                'event' => 'created',
                'description' => "Staff profile {$profile->employee_number} ({$profile->full_name}) created.",
                'properties' => [
                    'employee_number' => $profile->employee_number,
                    'department' => $profile->department?->value,
                    'employment_status' => $profile->employment_status?->value,
                    'user_id' => $profile->user_id,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $profile;
        });

        $staffProfile->load('user');

        return response()->json([
            'message' => 'Staff profile created successfully.',
            'data' => new StaffProfileResource($staffProfile),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, StaffProfile $staffProfile): JsonResponse
    {
        if ($request->user()?->can('users.view')) {
            $staffProfile->load('user');
        }

        return response()->json([
            'data' => new StaffProfileResource($staffProfile),
        ]);
    }

    public function update(UpdateStaffProfileRequest $request, StaffProfile $staffProfile): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($staffProfile, $validated, $request): void {
            $before = [
                'department' => $staffProfile->department?->value,
                'employment_status' => $staffProfile->employment_status?->value,
                'user_id' => $staffProfile->user_id,
            ];

            $staffProfile->fill($validated);
            $dirtyKeys = array_keys($staffProfile->getDirty());
            $staffProfile->save();

            if ($dirtyKeys !== []) {
                ActivityLog::query()->create([
                    'subject_type' => StaffProfile::class,
                    'subject_id' => $staffProfile->id,
                    'event' => 'updated',
                    'description' => "Staff profile {$staffProfile->employee_number} ({$staffProfile->full_name}) updated.",
                    'properties' => [
                        'changed_fields' => $dirtyKeys,
                        'before' => $before,
                        'after' => [
                            'department' => $staffProfile->department?->value,
                            'employment_status' => $staffProfile->employment_status?->value,
                            'user_id' => $staffProfile->user_id,
                        ],
                    ],
                    'causer_id' => $request->user()?->id,
                ]);
            }
        });

        $staffProfile->refresh()->load('user');

        return response()->json([
            'message' => 'Staff profile updated successfully.',
            'data' => new StaffProfileResource($staffProfile),
        ]);
    }

    public function destroy(Request $request, StaffProfile $staffProfile): JsonResponse
    {
        $hasOpenHousekeeping = $staffProfile->housekeepingTasks()
            ->whereIn('status', [
                HousekeepingTaskStatus::PENDING->value,
                HousekeepingTaskStatus::IN_PROGRESS->value,
                HousekeepingTaskStatus::AWAITING_INSPECTION->value,
            ])
            ->exists();

        $hasOpenMaintenance = $staffProfile->maintenanceRequests()
            ->whereIn('status', [
                MaintenanceRequestStatus::PENDING->value,
                MaintenanceRequestStatus::IN_PROGRESS->value,
                MaintenanceRequestStatus::AWAITING_VERIFICATION->value,
            ])
            ->exists();

        if ($hasOpenHousekeeping || $hasOpenMaintenance) {
            return response()->json([
                'message' => 'Cannot delete a staff profile with open housekeeping tasks or maintenance requests. Reassign open work first.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($staffProfile, $request): void {
            ActivityLog::query()->create([
                'subject_type' => StaffProfile::class,
                'subject_id' => $staffProfile->id,
                'event' => 'deleted',
                'description' => "Staff profile {$staffProfile->employee_number} ({$staffProfile->full_name}) archived.",
                'properties' => [
                    'employee_number' => $staffProfile->employee_number,
                    'department' => $staffProfile->department?->value,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            $staffProfile->delete();
        });

        return response()->json([
            'message' => 'Staff profile deleted successfully.',
        ]);
    }

    /**
     * Insert a staff profile with bounded savepoint collision retry on unique employee_number.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createStaffProfileWithUniqueEmployeeNumber(array $attributes, int $maxAttempts = 10): StaffProfile
    {
        $minSequence = 0;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $employeeNumber = $this->generateNextEmployeeNumber($minSequence);

            try {
                return DB::transaction(static fn (): StaffProfile => StaffProfile::query()->create([
                    ...$attributes,
                    'employee_number' => $employeeNumber,
                ]));
            } catch (QueryException $exception) {
                if (! $this->isEmployeeNumberUniqueViolation($exception)) {
                    throw $exception;
                }

                if ($attempt === $maxAttempts) {
                    throw new RuntimeException(
                        "Unable to generate a unique employee number after {$maxAttempts} attempts.",
                        0,
                        $exception
                    );
                }

                $attemptedSequence = $this->extractEmployeeNumberSequence($employeeNumber);
                $minSequence = max($minSequence + 1, $attemptedSequence ?? 0);
            }
        }

        throw new RuntimeException('Unable to generate a unique employee number.');
    }

    protected function generateNextEmployeeNumber(int $minSequence = 0): string
    {
        $query = StaffProfile::withTrashed()->where('employee_number', 'like', 'EMP-%');

        if (DB::getDriverName() === 'sqlite') {
            $query->whereRaw('employee_number GLOB ? AND employee_number NOT GLOB ?', [
                'EMP-[0-9]*',
                'EMP-*[^0-9]*',
            ]);
        } else {
            $query->whereRaw('employee_number REGEXP ?', ['^EMP-[0-9]+$']);
        }

        $latestNumber = $query
            ->orderByRaw('LENGTH(employee_number) DESC')
            ->orderByDesc('employee_number')
            ->limit(1)
            ->value('employee_number');

        $max = $minSequence;
        if (is_string($latestNumber)) {
            $sequence = $this->extractEmployeeNumberSequence($latestNumber);
            if ($sequence !== null) {
                $max = max($max, $sequence);
            }
        }

        do {
            $max++;
            $candidate = sprintf('EMP-%04d', $max);
        } while (StaffProfile::withTrashed()->where('employee_number', $candidate)->exists());

        return $candidate;
    }

    private function extractEmployeeNumberSequence(string $number): ?int
    {
        if (preg_match('/^EMP-(\d+)$/', $number, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function isEmployeeNumberUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState !== '23000') {
            return false;
        }

        $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : null;
        $message = strtolower($exception->getMessage());

        if ($driverCode === 1062) {
            return str_contains($message, 'staff_profiles_employee_number_unique')
                || str_contains($message, 'employee_number');
        }

        if ($driverCode === 19) {
            return str_contains($message, 'unique constraint failed')
                && str_contains($message, 'employee_number');
        }

        return false;
    }
}
