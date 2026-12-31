<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only global Audit Logs endpoint strictly restricted to System Admin.
 * No create, update, or delete endpoints are exposed to preserve audit integrity.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $this->isAuthorizedAdmin($user)) {
            return response()->json([
                'message' => 'Only System Administrators can access global audit logs.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'category' => ['sometimes', 'nullable', 'string', 'in:all,hotel_profile,account,security,operations'],
            'event' => ['sometimes', 'nullable', 'string', 'max:60'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $query = ActivityLog::query()->with('causer:id,name,email,role');

        $category = strtolower(trim((string) ($validated['category'] ?? 'all')));
        if ($category !== '' && $category !== 'all') {
            match ($category) {
                'hotel_profile' => $query->where(static function ($q): void {
                    $q->where('event', 'like', 'hotel_profile.%')
                        ->orWhere('event', 'like', 'hotel_logo.%');
                }),
                'account' => $query->where('event', 'like', 'account.%'),
                'security' => $query->where('event', 'like', 'auth.%'),
                'operations' => $query
                    ->where('event', 'not like', 'hotel_profile.%')
                    ->where('event', 'not like', 'hotel_logo.%')
                    ->where('event', 'not like', 'account.%')
                    ->where('event', 'not like', 'auth.%'),
                default => null,
            };
        }

        if (! empty($validated['event'])) {
            $query->where('event', trim((string) $validated['event']));
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $validated['date_to']);
        }

        if (! empty($validated['search'])) {
            $search = trim((string) $validated['search']);
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'event', $search);
                SqlLike::orWhereContains($q, 'description', $search);
                $q->orWhereHas('causer', static function ($uq) use ($search): void {
                    SqlLike::whereContains($uq, 'name', $search);
                    SqlLike::orWhereContains($uq, 'email', $search);
                });
            });
        }

        $perPage = max(1, min((int) ($validated['per_page'] ?? 15), 50));

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return AuditLogResource::collection($logs);
    }

    public function show(Request $request, ActivityLog $activityLog): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $this->isAuthorizedAdmin($user)) {
            return response()->json([
                'message' => 'Only System Administrators can access global audit logs.',
            ], Response::HTTP_FORBIDDEN);
        }

        $activityLog->load('causer:id,name,email,role');

        return response()->json([
            'data' => new AuditLogResource($activityLog),
        ]);
    }

    private function isAuthorizedAdmin(?User $user): bool
    {
        return $user !== null
            && $user->hasRole(UserRole::ADMIN)
            && $user->hasPermission('activity_logs.view');
    }
}
