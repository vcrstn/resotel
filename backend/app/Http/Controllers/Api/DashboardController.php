<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\PaymentService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    private const TIMEZONE = 'Asia/Manila';

    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'string', Rule::in(['week', 'month', 'year'])],
        ]);

        $period = $validated['period'] ?? 'week';
        $nowManila = CarbonImmutable::now(self::TIMEZONE);

        $roomAvailability = $this->buildRoomAvailability();
        $kpis = $this->buildKpis($nowManila, $roomAvailability);
        $reservationOverview = $this->buildReservationOverview($period, $nowManila);
        $recentReservations = $this->loadRecentReservations();

        return response()->json([
            'kpis' => $kpis,
            'reservation_overview' => $reservationOverview,
            'room_availability' => $roomAvailability,
            'recent_reservations' => $this->formatRecentReservations($recentReservations, $request),
        ]);
    }

    /**
     * @return array{
     *     available: int,
     *     occupied: int,
     *     cleaning: int,
     *     maintenance: int,
     *     inactive: int,
     *     total: int,
     *     operational_total: int,
     *     available_percentage: float
     * }
     */
    private function buildRoomAvailability(): array
    {
        $statusCounts = Room::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $available = (int) ($statusCounts[RoomStatus::AVAILABLE->value] ?? 0);
        $occupied = (int) ($statusCounts[RoomStatus::OCCUPIED->value] ?? 0);
        $cleaning = (int) ($statusCounts[RoomStatus::CLEANING->value] ?? 0);
        $maintenance = (int) ($statusCounts[RoomStatus::MAINTENANCE->value] ?? 0);
        $inactive = (int) ($statusCounts[RoomStatus::INACTIVE->value] ?? 0);

        $operationalTotal = $available + $occupied + $cleaning + $maintenance;
        $total = $operationalTotal + $inactive;
        $availablePercentage = $operationalTotal > 0
            ? round(($available / $operationalTotal) * 100, 1)
            : 0.0;

        return [
            'available' => $available,
            'occupied' => $occupied,
            'cleaning' => $cleaning,
            'maintenance' => $maintenance,
            'inactive' => $inactive,
            'total' => $total,
            'operational_total' => $operationalTotal,
            'available_percentage' => $availablePercentage,
        ];
    }

    /**
     * @param  array{total: int, operational_total: int}  $roomAvailability
     * @return array<string, mixed>
     */
    private function buildKpis(CarbonImmutable $nowManila, array $roomAvailability): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');

        $currentMonthStartManila = $nowManila->startOfMonth();
        $currentMonthEndManila = $nowManila->endOfMonth();
        $previousMonthStartManila = $currentMonthStartManila->subMonthNoOverflow()->startOfMonth();
        $previousMonthEndManila = $previousMonthStartManila->endOfMonth();

        $currStartApp = $currentMonthStartManila->setTimezone($appTimezone);
        $currEndApp = $currentMonthEndManila->setTimezone($appTimezone);
        $prevStartApp = $previousMonthStartManila->setTimezone($appTimezone);
        $prevEndApp = $previousMonthEndManila->setTimezone($appTimezone);

        $totalReservations = (int) Reservation::query()->count();
        $totalGuests = (int) Guest::query()->count();
        $totalRevenueCents = $this->calculateNetRevenueCents();

        // Monthly comparison counts for KPI deltas (null when prior period is 0 / non-positive)
        $currRooms = (int) Room::query()->whereBetween('created_at', [$currStartApp, $currEndApp])->count();
        $prevRooms = (int) Room::query()->whereBetween('created_at', [$prevStartApp, $prevEndApp])->count();

        $currReservations = (int) Reservation::query()
            ->whereDate('check_in_date', '>=', $currentMonthStartManila->toDateString())
            ->whereDate('check_in_date', '<=', $currentMonthEndManila->toDateString())
            ->count();
        $prevReservations = (int) Reservation::query()
            ->whereDate('check_in_date', '>=', $previousMonthStartManila->toDateString())
            ->whereDate('check_in_date', '<=', $previousMonthEndManila->toDateString())
            ->count();

        $currGuests = (int) Guest::query()->whereBetween('created_at', [$currStartApp, $currEndApp])->count();
        $prevGuests = (int) Guest::query()->whereBetween('created_at', [$prevStartApp, $prevEndApp])->count();

        $currRevenueCents = $this->calculateNetRevenueCents($currStartApp, $currEndApp);
        $prevRevenueCents = $this->calculateNetRevenueCents($prevStartApp, $prevEndApp);

        return [
            'total_rooms' => $roomAvailability['total'],
            'operational_rooms' => $roomAvailability['operational_total'],
            'total_reservations' => $totalReservations,
            'total_guests' => $totalGuests,
            'total_revenue' => $this->paymentService->fromCents($totalRevenueCents),
            'deltas' => [
                'rooms' => $this->computeDeltaPercent($currRooms, $prevRooms),
                'reservations' => $this->computeDeltaPercent($currReservations, $prevReservations),
                'guests' => $this->computeDeltaPercent($currGuests, $prevGuests),
                'revenue' => $this->computeDeltaPercent($currRevenueCents, $prevRevenueCents),
            ],
        ];
    }

    /**
     * Authoritative net collected revenue in integer centavos:
     * completed payments minus completed refunds, excluding voided transactions.
     */
    private function calculateNetRevenueCents(
        ?CarbonInterface $paidFromApp = null,
        ?CarbonInterface $paidToApp = null,
    ): int {
        $query = Payment::query()
            ->where('status', PaymentRecordStatus::COMPLETED->value);

        if ($paidFromApp !== null && $paidToApp !== null) {
            $query->whereBetween('paid_at', [$paidFromApp, $paidToApp]);
        }

        $row = $query
            ->toBase()
            ->selectRaw(
                'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_paid, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_refunded',
                [
                    PaymentTransactionType::PAYMENT->value,
                    PaymentTransactionType::REFUND->value,
                ]
            )
            ->first();

        $paidCents = $this->aggregateToCents($row->total_paid ?? null);
        $refundedCents = $this->aggregateToCents($row->total_refunded ?? null);

        return $paidCents - $refundedCents;
    }

    /**
     * Build current-period vs previous-period reservation counts in Asia/Manila.
     *
     * @return array<string, mixed>
     */
    private function buildReservationOverview(string $period, CarbonImmutable $nowManila): array
    {
        if ($period === 'month') {
            $currStart = $nowManila->startOfMonth();
            $currEnd = $nowManila->endOfMonth();
            $prevStart = $currStart->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $prevStart->endOfMonth();

            $labels = ['Wk 1', 'Wk 2', 'Wk 3', 'Wk 4', 'Wk 5'];
            $currentLegend = 'This Month';
            $previousLegend = 'Last Month';
            $bucketResolver = static fn (CarbonImmutable $date): int => min(4, intdiv($date->day - 1, 7));
        } elseif ($period === 'year') {
            $currStart = $nowManila->startOfYear();
            $currEnd = $nowManila->endOfYear();
            $prevStart = $currStart->subYear()->startOfYear();
            $prevEnd = $prevStart->endOfYear();

            $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            $currentLegend = 'This Year';
            $previousLegend = 'Last Year';
            $bucketResolver = static fn (CarbonImmutable $date): int => $date->month - 1;
        } else {
            $currStart = $nowManila->startOfWeek(CarbonInterface::MONDAY);
            $currEnd = $nowManila->endOfWeek(CarbonInterface::SUNDAY);
            $prevStart = $currStart->subWeek();
            $prevEnd = $currEnd->subWeek();

            $labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            $currentLegend = 'This Week';
            $previousLegend = 'Last Week';
            $bucketResolver = static fn (CarbonImmutable $date): int => $date->dayOfWeekIso - 1;
        }

        $currentSeries = $this->countReservationsByBucket($currStart, $currEnd, count($labels), $bucketResolver);
        $previousSeries = $this->countReservationsByBucket($prevStart, $prevEnd, count($labels), $bucketResolver);

        $currentTotal = array_sum($currentSeries);
        $previousTotal = array_sum($previousSeries);

        return [
            'period' => $period,
            'timezone' => self::TIMEZONE,
            'current_legend' => $currentLegend,
            'previous_legend' => $previousLegend,
            'labels' => $labels,
            'current' => $currentSeries,
            'previous' => $previousSeries,
            'current_total' => $currentTotal,
            'previous_total' => $previousTotal,
            'delta_percent' => $this->computeDeltaPercent($currentTotal, $previousTotal),
            'current_range' => [
                'start' => $currStart->toDateString(),
                'end' => $currEnd->toDateString(),
            ],
            'previous_range' => [
                'start' => $prevStart->toDateString(),
                'end' => $prevEnd->toDateString(),
            ],
        ];
    }

    /**
     * @param  callable(CarbonImmutable): int  $bucketResolver
     * @return list<int>
     */
    private function countReservationsByBucket(
        CarbonImmutable $startManila,
        CarbonImmutable $endManila,
        int $bucketCount,
        callable $bucketResolver,
    ): array {
        $counts = array_fill(0, $bucketCount, 0);

        $rows = Reservation::query()
            ->whereDate('check_in_date', '>=', $startManila->toDateString())
            ->whereDate('check_in_date', '<=', $endManila->toDateString())
            ->toBase()
            ->select('check_in_date')
            ->get();

        foreach ($rows as $row) {
            $rawDate = substr((string) $row->check_in_date, 0, 10);
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $rawDate, self::TIMEZONE);
            if (! $parsed) {
                continue;
            }

            $idx = $bucketResolver($parsed);
            if ($idx >= 0 && $idx < $bucketCount) {
                $counts[$idx]++;
            }
        }

        return $counts;
    }

    /**
     * @return Collection<int, Reservation>
     */
    private function loadRecentReservations(): Collection
    {
        return Reservation::query()
            ->with([
                'primaryGuest:id,first_name,middle_name,last_name',
                'reservationRooms.roomType',
                'reservationRooms.room',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();
    }

    /**
     * Serialize recent reservations for dashboard overview using minimal guest identity fields,
     * omitting government ID numbers, residential addresses, and internal guest notes.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function formatRecentReservations(Collection $reservations, Request $request): array
    {
        return $reservations->map(static function (Reservation $reservation) use ($request): array {
            $payload = (new ReservationResource($reservation))->resolve($request);

            $payload['primary_guest'] = $reservation->primaryGuest ? [
                'id' => $reservation->primaryGuest->id,
                'first_name' => $reservation->primaryGuest->first_name,
                'middle_name' => $reservation->primaryGuest->middle_name,
                'last_name' => $reservation->primaryGuest->last_name,
                'full_name' => $reservation->primaryGuest->full_name,
            ] : null;

            unset($payload['guests']);

            return $payload;
        })->values()->all();
    }

    private function computeDeltaPercent(int $current, int $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function aggregateToCents(mixed $value): int
    {
        if ($value === null) {
            return 0;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return 0;
            }
            if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) === 1) {
                return $this->paymentService->toCents($trimmed);
            }
        }

        return $this->paymentService->toCents(number_format((float) $value, 2, '.', ''));
    }
}
