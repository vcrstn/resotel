<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\StoreGuestRequest;
use App\Http\Requests\Guests\UpdateGuestRequest;
use App\Http\Resources\GuestResource;
use App\Models\ActivityLog;
use App\Models\Guest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class GuestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Guest::query()->withCount('primaryReservations');

        if ($request->filled('nationality')) {
            $query->where('nationality', trim((string) $request->query('nationality')));
        }

        if ($request->has('has_email') && $request->query('has_email') !== '') {
            $hasEmail = filter_var($request->query('has_email'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasEmail === true) {
                $query->whereNotNull('email');
            } elseif ($hasEmail === false) {
                $query->whereNull('email');
            }
        }

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->query('search')).'%';
            $query->where(static function ($q) use ($search): void {
                $q->where('first_name', 'like', $search)
                    ->orWhere('middle_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('id_number', 'like', $search);
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $guests = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($perPage);

        return GuestResource::collection($guests);
    }

    public function store(StoreGuestRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $guest = DB::transaction(function () use ($validated, $request): Guest {
            $created = Guest::query()->create([
                ...$validated,
                'created_by' => $request->user()?->id,
            ]);

            ActivityLog::query()->create([
                'subject_type' => Guest::class,
                'subject_id' => $created->id,
                'event' => 'created',
                'description' => "Guest '{$created->full_name}' registered.",
                'properties' => [
                    'email' => $created->email,
                    'phone' => $created->phone,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return $created;
        });

        $guest->loadCount('primaryReservations');

        return response()->json([
            'message' => 'Guest created successfully.',
            'data' => new GuestResource($guest),
        ], Response::HTTP_CREATED);
    }

    public function show(Guest $guest): JsonResponse
    {
        $guest->loadCount('primaryReservations');

        return response()->json([
            'data' => new GuestResource($guest),
        ]);
    }

    public function update(UpdateGuestRequest $request, Guest $guest): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($guest, $validated, $request): void {
            $before = [
                'first_name' => $guest->first_name,
                'last_name' => $guest->last_name,
                'email' => $guest->email,
                'phone' => $guest->phone,
            ];

            $guest->fill($validated);
            $dirtyKeys = array_keys($guest->getDirty());
            $guest->save();

            if ($dirtyKeys !== []) {
                ActivityLog::query()->create([
                    'subject_type' => Guest::class,
                    'subject_id' => $guest->id,
                    'event' => 'updated',
                    'description' => "Guest '{$guest->full_name}' updated.",
                    'properties' => [
                        'changed_fields' => $dirtyKeys,
                        'before' => $before,
                        'after' => [
                            'first_name' => $guest->first_name,
                            'last_name' => $guest->last_name,
                            'email' => $guest->email,
                            'phone' => $guest->phone,
                        ],
                    ],
                    'causer_id' => $request->user()?->id,
                ]);
            }
        });

        $guest->refresh()->loadCount('primaryReservations');

        return response()->json([
            'message' => 'Guest updated successfully.',
            'data' => new GuestResource($guest),
        ]);
    }

    public function destroy(Request $request, Guest $guest): JsonResponse
    {
        $hasReservations = $guest->primaryReservations()->exists()
            || $guest->reservations()->exists();

        if ($hasReservations) {
            return response()->json([
                'message' => 'Cannot delete a guest who is linked to existing reservations.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($guest->payments()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a guest who has existing payment records.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($guest, $request): void {
            ActivityLog::query()->create([
                'subject_type' => Guest::class,
                'subject_id' => $guest->id,
                'event' => 'deleted',
                'description' => "Guest '{$guest->full_name}' archived.",
                'properties' => [
                    'email' => $guest->email,
                    'phone' => $guest->phone,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            $guest->delete();
        });

        return response()->json([
            'message' => 'Guest deleted successfully.',
        ]);
    }
}
