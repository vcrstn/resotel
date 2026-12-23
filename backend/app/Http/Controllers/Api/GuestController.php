<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\StoreGuestRequest;
use App\Http\Requests\Guests\UpdateGuestRequest;
use App\Http\Resources\GuestResource;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class GuestController extends Controller
{
    private const TIMEZONE = 'Asia/Manila';

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nationality' => ['sometimes', 'nullable', 'string', 'max:100'],
            'has_email' => ['sometimes', 'nullable', 'string', 'max:20'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $nowManila = CarbonImmutable::now(self::TIMEZONE);
        $appTimezone = (string) config('app.timezone', 'UTC');
        $monthStart = $nowManila->startOfMonth()->setTimezone($appTimezone);
        $monthEnd = $nowManila->endOfMonth()->setTimezone($appTimezone);

        $query = $this->withStayIndicators(
            Guest::query()
                ->select('guests.*')
                ->withCount('primaryReservations')
        );

        if ($request->filled('category')) {
            $category = strtolower(trim((string) $request->query('category')));
            match ($category) {
                'staying' => $this->applyStayingCategory($query),
                'returning' => $this->applyReturningCategory($query),
                'new' => $this->applyNewThisMonthCategory($query, $monthStart, $monthEnd),
                default => null,
            };
        }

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
            $search = trim((string) $request->query('search'));
            $query->where(static function ($q) use ($search): void {
                SqlLike::whereContains($q, 'first_name', $search);
                SqlLike::orWhereContains($q, 'middle_name', $search);
                SqlLike::orWhereContains($q, 'last_name', $search);
                SqlLike::orWhereContains($q, 'email', $search);
                SqlLike::orWhereContains($q, 'phone', $search);
                SqlLike::orWhereContains($q, 'id_number', $search);
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $guests = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($perPage);

        $totalCount = (int) Guest::query()->count();
        $withEmailCount = (int) Guest::query()->whereNotNull('email')->count();

        $stayingQuery = Guest::query();
        $this->applyStayingCategory($stayingQuery);
        $currentlyStayingCount = (int) $stayingQuery->count();

        $returningQuery = Guest::query();
        $this->applyReturningCategory($returningQuery);
        $returningCount = (int) $returningQuery->count();

        $newQuery = Guest::query();
        $this->applyNewThisMonthCategory($newQuery, $monthStart, $monthEnd);
        $newThisMonthCount = (int) $newQuery->count();

        return GuestResource::collection($guests)->additional([
            'summary' => [
                'total' => $totalCount,
                'new_this_month' => $newThisMonthCount,
                'currently_staying' => $currentlyStayingCount,
                'returning' => $returningCount,
                'with_email' => $withEmailCount,
                'without_email' => $totalCount - $withEmailCount,
            ],
        ]);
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
        $detailedGuest = $this->withStayIndicators(
            Guest::query()
                ->select('guests.*')
                ->withCount('primaryReservations')
                ->whereKey($guest->id)
        )->firstOrFail();

        return response()->json([
            'data' => new GuestResource($detailedGuest),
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
        $errorMessage = DB::transaction(function () use ($guest, $request): ?string {
            /** @var Guest|null $lockedGuest */
            $lockedGuest = Guest::query()
                ->whereKey($guest->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedGuest) {
                return null;
            }

            $hasReservations = $lockedGuest->primaryReservations()->exists()
                || $lockedGuest->reservations()->exists();

            if ($hasReservations) {
                return 'Cannot delete a guest who is linked to existing reservations.';
            }

            if ($lockedGuest->payments()->exists()) {
                return 'Cannot delete a guest who has existing payment records.';
            }

            ActivityLog::query()->create([
                'subject_type' => Guest::class,
                'subject_id' => $lockedGuest->id,
                'event' => 'deleted',
                'description' => "Guest '{$lockedGuest->full_name}' archived.",
                'properties' => [
                    'email' => $lockedGuest->email,
                    'phone' => $lockedGuest->phone,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            $lockedGuest->delete();

            return null;
        });

        if ($errorMessage !== null) {
            return response()->json([
                'message' => $errorMessage,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'message' => 'Guest deleted successfully.',
        ]);
    }

    /**
     * Attach correlated subqueries for `is_currently_staying` and `last_stay_date`
     * to avoid N+1 queries on Guest index and show responses.
     *
     * @param  Builder<Guest>  $query
     * @return Builder<Guest>
     */
    private function withStayIndicators(Builder $query): Builder
    {
        return $query
            ->selectSub(
                Reservation::query()
                    ->selectRaw('1')
                    ->where('reservations.status', ReservationStatus::CHECKED_IN->value)
                    ->where(static function (Builder $rq): void {
                        $rq->whereColumn('reservations.primary_guest_id', 'guests.id')
                            ->orWhereExists(static function ($sub): void {
                                $sub->selectRaw('1')
                                    ->from('reservation_guests')
                                    ->whereColumn('reservation_guests.reservation_id', 'reservations.id')
                                    ->whereColumn('reservation_guests.guest_id', 'guests.id');
                            });
                    })
                    ->limit(1),
                'is_currently_staying'
            )
            ->selectSub(
                Reservation::query()
                    ->select('reservations.check_in_date')
                    ->where('reservations.status', ReservationStatus::CHECKED_OUT->value)
                    ->where(static function (Builder $rq): void {
                        $rq->whereColumn('reservations.primary_guest_id', 'guests.id')
                            ->orWhereExists(static function ($sub): void {
                                $sub->selectRaw('1')
                                    ->from('reservation_guests')
                                    ->whereColumn('reservation_guests.reservation_id', 'reservations.id')
                                    ->whereColumn('reservation_guests.guest_id', 'guests.id');
                            });
                    })
                    ->orderByDesc('reservations.check_out_date')
                    ->orderByDesc('reservations.check_in_date')
                    ->limit(1),
                'last_stay_date'
            );
    }

    /**
     * Currently Staying: guest has at least one associated reservation with status = checked_in.
     *
     * @param  Builder<Guest>  $query
     */
    private function applyStayingCategory(Builder $query): void
    {
        $query->whereExists(static function ($sub): void {
            $sub->selectRaw('1')
                ->from('reservations')
                ->where('reservations.status', ReservationStatus::CHECKED_IN->value)
                ->where(static function ($rq): void {
                    $rq->whereColumn('reservations.primary_guest_id', 'guests.id')
                        ->orWhereExists(static function ($pivot): void {
                            $pivot->selectRaw('1')
                                ->from('reservation_guests')
                                ->whereColumn('reservation_guests.reservation_id', 'reservations.id')
                                ->whereColumn('reservation_guests.guest_id', 'guests.id');
                        });
                });
        });
    }

    /**
     * Returning Guests: guest has more than 1 non-cancelled associated reservation.
     *
     * @param  Builder<Guest>  $query
     */
    private function applyReturningCategory(Builder $query): void
    {
        $query->whereRaw(
            '(SELECT COUNT(*) FROM reservations WHERE reservations.status != ? AND (reservations.primary_guest_id = guests.id OR EXISTS (SELECT 1 FROM reservation_guests WHERE reservation_guests.reservation_id = reservations.id AND reservation_guests.guest_id = guests.id))) > 1',
            [ReservationStatus::CANCELLED->value]
        );
    }

    /**
     * New This Month: guest profile created within the current Asia/Manila calendar month.
     *
     * @param  Builder<Guest>  $query
     */
    private function applyNewThisMonthCategory(
        Builder $query,
        CarbonInterface $monthStart,
        CarbonInterface $monthEnd,
    ): void {
        $query->whereBetween('guests.created_at', [$monthStart, $monthEnd]);
    }
}
