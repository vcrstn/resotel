<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\GuestResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReservationResource;
use App\Http\Resources\RoomResource;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\PaymentService;
use App\Services\SettingService;
use App\Support\SqlLike;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class ReportController extends Controller
{
    private const TIMEZONE = 'Asia/Manila';

    private const MAX_EXPORT_DAYS = 366;

    private const MAX_EXPORT_ROWS = 2000;

    /**
     * @var list<string>
     */
    public const CATEGORIES = [
        'reservations',
        'revenue',
        'occupancy',
        'guests',
    ];

    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly SettingService $settingService,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function reservations(Request $request): AnonymousResourceCollection
    {
        $period = $this->resolvePeriod($request, false);
        $perPage = $this->resolvePerPage($request);
        $search = $this->resolveSearch($request);

        $analytics = $this->computeReservationsAnalytics($period, $search);

        $paginator = $this->buildReservationsQuery($period, $search)
            ->with([
                'primaryGuest',
                'guests',
                'reservationRooms.roomType',
                'reservationRooms.room',
            ])
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return ReservationResource::collection($paginator)->additional([
            'meta_period' => $period['meta'],
            'summary' => $analytics['summary'],
            'series' => $analytics['series'],
            'breakdown' => $analytics['breakdown'],
        ]);
    }

    public function revenue(Request $request): AnonymousResourceCollection
    {
        $period = $this->resolvePeriod($request, false);
        $perPage = $this->resolvePerPage($request);
        $search = $this->resolveSearch($request);

        $analytics = $this->computeRevenueAnalytics($period, $search);

        $paginator = $this->buildRevenuePaymentsQuery($period, $search)
            ->with(['reservation', 'guest', 'receivedBy', 'voidedBy'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return PaymentResource::collection($paginator)->additional([
            'meta_period' => $period['meta'],
            'summary' => $analytics['summary'],
            'series' => $analytics['series'],
            'breakdown' => $analytics['breakdown'],
        ]);
    }

    public function occupancy(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request, false);
        $perPage = $this->resolvePerPage($request);
        $search = $this->resolveSearch($request);

        $analytics = $this->computeOccupancyAnalytics($period);

        $paginator = $this->buildOccupancyRoomsQuery($search)
            ->with('roomType')
            ->orderBy('floor')
            ->orderBy('room_number')
            ->paginate($perPage);

        $enrichedRows = $this->serializeOccupancyRooms($paginator->getCollection(), $request);

        return response()->json([
            'meta_period' => $period['meta'],
            'summary' => $analytics['summary'],
            'series' => $analytics['series'],
            'breakdown' => $analytics['breakdown'],
            'data' => $enrichedRows,
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function guests(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request, false);
        $perPage = $this->resolvePerPage($request);
        $search = $this->resolveSearch($request);

        $analytics = $this->computeGuestsAnalytics($period, $search);

        $paginator = $this->buildGuestsQuery($period, $search, true)
            ->orderBy('guests.last_name')
            ->orderBy('guests.first_name')
            ->paginate($perPage);

        $serializedRows = $this->serializeGuestsRows($paginator->getCollection(), $period, $request);

        return response()->json([
            'meta_period' => $period['meta'],
            'summary' => $analytics['summary'],
            'series' => $analytics['series'],
            'breakdown' => $analytics['breakdown'],
            'data' => $serializedRows,
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function export(Request $request, string $category): JsonResponse|HttpResponse|SymfonyResponse
    {
        $normalizedCategory = strtolower(trim($category));

        $rawFormat = $request->query('format');
        $normalizedFormat = is_string($rawFormat) && trim($rawFormat) !== ''
            ? strtolower(trim($rawFormat))
            : 'json';

        $validator = validator(
            [
                'category' => $normalizedCategory,
                'format' => $normalizedFormat,
            ],
            [
                'category' => ['required', 'string', Rule::in(self::CATEGORIES)],
                'format' => ['required', 'string', Rule::in(['json', 'pdf'])],
            ],
            [
                'category.in' => 'Unsupported report category. Allowed categories are: reservations, revenue, occupancy, guests.',
                'format.in' => 'Unsupported export format. Allowed formats are: json, pdf.',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $period = $this->resolvePeriod($request, true);
        $search = $this->resolveSearch($request);

        if ($normalizedCategory === 'reservations') {
            $analytics = $this->computeReservationsAnalytics($period, $search);
            $query = $this->buildReservationsQuery($period, $search);
            $totalMatching = (clone $query)->count();
            $rows = $query
                ->with(['primaryGuest', 'guests', 'reservationRooms.roomType', 'reservationRooms.room'])
                ->orderByDesc('check_in_date')
                ->orderByDesc('id')
                ->limit(self::MAX_EXPORT_ROWS)
                ->get();
            $data = ReservationResource::collection($rows)->resolve($request);
        } elseif ($normalizedCategory === 'revenue') {
            $analytics = $this->computeRevenueAnalytics($period, $search);
            $query = $this->buildRevenuePaymentsQuery($period, $search);
            $totalMatching = (clone $query)->count();
            $rows = $query
                ->with(['reservation', 'guest', 'receivedBy', 'voidedBy'])
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit(self::MAX_EXPORT_ROWS)
                ->get();
            $data = PaymentResource::collection($rows)->resolve($request);
        } elseif ($normalizedCategory === 'occupancy') {
            $analytics = $this->computeOccupancyAnalytics($period);
            $query = $this->buildOccupancyRoomsQuery($search);
            $totalMatching = (clone $query)->count();
            $rows = $query
                ->with('roomType')
                ->orderBy('floor')
                ->orderBy('room_number')
                ->limit(self::MAX_EXPORT_ROWS)
                ->get();
            $data = $this->serializeOccupancyRooms($rows, $request);
        } else {
            $analytics = $this->computeGuestsAnalytics($period, $search);
            $query = $this->buildGuestsQuery($period, $search, true);
            $totalMatching = $this->buildGuestsQuery($period, $search, false)->count();
            $rows = $query
                ->orderBy('guests.last_name')
                ->orderBy('guests.first_name')
                ->limit(self::MAX_EXPORT_ROWS)
                ->get();
            $data = $this->serializeGuestsRows($rows, $period, $request);
        }

        $exportedCount = count($data);
        $exportMeta = [
            'total_matching' => (int) $totalMatching,
            'exported_count' => $exportedCount,
            'truncated' => $totalMatching > $exportedCount,
            'max_rows' => self::MAX_EXPORT_ROWS,
        ];

        if ($request->user()) {
            try {
                ActivityLog::query()->create([
                    'subject_type' => User::class,
                    'subject_id' => $request->user()->id,
                    'event' => 'report.exported',
                    'description' => "Report '{$normalizedCategory}' exported as ".strtoupper($normalizedFormat)." ({$exportedCount} row(s)).",
                    'properties' => [
                        'category' => $normalizedCategory,
                        'format' => $normalizedFormat,
                        'date_from' => $period['date_from'],
                        'date_to' => $period['date_to'],
                        'total_matching' => (int) $totalMatching,
                        'exported_count' => $exportedCount,
                        'truncated' => $totalMatching > $exportedCount,
                        'has_search_filter' => $search !== null,
                        'ip_address' => $request->ip(),
                    ],
                    'causer_id' => $request->user()->id,
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($normalizedFormat === 'pdf') {
            // Normalize nested JsonResource / AnonymousResourceCollection instances into plain arrays
            // matching exact JSON API output before mapping rows for Blade PDF rendering.
            $normalizedData = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true);

            return $this->buildPdfExportResponse(
                category: $normalizedCategory,
                period: $period,
                summary: $analytics['summary'],
                data: is_array($normalizedData) ? $normalizedData : [],
                exportMeta: $exportMeta,
                search: $search,
            );
        }

        return response()->json([
            'category' => $normalizedCategory,
            'meta_period' => $period['meta'],
            'summary' => $analytics['summary'],
            'series' => $analytics['series'],
            'breakdown' => $analytics['breakdown'],
            'export_meta' => $exportMeta,
            'data' => $data,
        ]);
    }

    /**
     * Render a valid, multi-page, Resotel-branded PDF file for the given report dataset.
     * Uses pure HTML/CSS tables with DejaVu Sans (supports ₱ Philippine Peso glyph cleanly)
     * and disables remote asset fetching for security.
     *
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $data
     * @param  array{total_matching: int, exported_count: int, truncated: bool, max_rows: int}  $exportMeta
     */
    private function buildPdfExportResponse(
        string $category,
        array $period,
        array $summary,
        array $data,
        array $exportMeta,
        ?string $search,
    ): HttpResponse {
        $categoryLabels = [
            'reservations' => 'Reservations',
            'revenue' => 'Revenue',
            'occupancy' => 'Occupancy',
            'guests' => 'Guests',
        ];
        $categoryLabel = $categoryLabels[$category] ?? ucfirst($category);
        $title = "{$categoryLabel} Report";

        $branding = $this->settingService->getPublicBranding();
        $hotelName = trim((string) ($branding['hotel_name'] ?? 'Resotel')) ?: 'Resotel';
        $hotelLogoDataUri = $this->mediaStorage->readDomPdfDataUri(
            $this->settingService->getHotelLogoPath()
        );

        $pdf = Pdf::loadView('reports.pdf', [
            'title' => $title,
            'hotelName' => $hotelName,
            'hotelLogoDataUri' => $hotelLogoDataUri,
            'categoryLabel' => $categoryLabel,
            'periodLabel' => $this->formatPdfDate($period['date_from']).' – '.$this->formatPdfDate($period['date_to']),
            'generatedAt' => CarbonImmutable::now(self::TIMEZONE)->format('M j, Y g:i A'),
            'search' => $search,
            'summaryCards' => $this->buildPdfSummaryCards($category, $summary),
            'columns' => $this->buildPdfColumns($category),
            'rows' => $this->mapPdfRows($category, $data),
            'exportMeta' => $exportMeta,
            'exportedCount' => $exportMeta['exported_count'],
        ])->setOptions([
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'defaultFont' => 'DejaVu Sans',
        ])->setPaper(
            'a4',
            in_array($category, ['reservations', 'revenue'], true) ? 'landscape' : 'portrait'
        );

        $safeFrom = preg_replace('/[^a-z0-9_-]/i', '', (string) $period['date_from']) ?: 'start';
        $safeTo = preg_replace('/[^a-z0-9_-]/i', '', (string) $period['date_to']) ?: 'end';
        $filename = "resotel-{$category}-report-{$safeFrom}-to-{$safeTo}.pdf";

        return response($pdf->output(), SymfonyResponse::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Report-Truncated' => $exportMeta['truncated'] ? 'true' : 'false',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<array{title: string, value: string}>
     */
    private function buildPdfSummaryCards(string $category, array $summary): array
    {
        if ($category === 'revenue') {
            return [
                ['title' => 'Total Billed', 'value' => $this->formatPdfCurrency($summary['total_billed'] ?? 0)],
                ['title' => 'Total Collected', 'value' => $this->formatPdfCurrency($summary['total_collected'] ?? 0)],
                ['title' => 'Total Refunded', 'value' => $this->formatPdfCurrency($summary['total_refunded'] ?? 0)],
                ['title' => 'Net Collected', 'value' => $this->formatPdfCurrency($summary['net_collected'] ?? 0)],
                ['title' => 'Outstanding', 'value' => $this->formatPdfCurrency($summary['outstanding_balance'] ?? 0)],
            ];
        }

        if ($category === 'occupancy') {
            return [
                ['title' => 'Occupancy Rate', 'value' => round((float) ($summary['occupancy_rate'] ?? 0)).'%'],
                ['title' => 'Operational', 'value' => (string) ($summary['operational_total'] ?? 0)],
                ['title' => 'Occupied', 'value' => (string) ($summary['occupied'] ?? 0)],
                ['title' => 'Available', 'value' => (string) ($summary['available'] ?? 0)],
                ['title' => 'Cleaning', 'value' => (string) ($summary['cleaning'] ?? 0)],
                ['title' => 'Maintenance', 'value' => (string) ($summary['maintenance'] ?? 0)],
            ];
        }

        if ($category === 'guests') {
            return [
                ['title' => 'Total Guests', 'value' => (string) ($summary['total_guests'] ?? 0)],
                ['title' => 'New Guests', 'value' => (string) ($summary['new_guests'] ?? 0)],
                ['title' => 'Returning Guests', 'value' => (string) ($summary['returning_guests'] ?? 0)],
            ];
        }

        return [
            ['title' => 'Total', 'value' => (string) ($summary['total'] ?? 0)],
            ['title' => 'Confirmed', 'value' => (string) ($summary['confirmed'] ?? 0)],
            ['title' => 'Checked In', 'value' => (string) ($summary['checked_in'] ?? 0)],
            ['title' => 'Checked Out', 'value' => (string) ($summary['checked_out'] ?? 0)],
            ['title' => 'Pending', 'value' => (string) ($summary['pending'] ?? 0)],
            ['title' => 'Cancelled', 'value' => (string) ($summary['cancelled'] ?? 0)],
        ];
    }

    /**
     * @return list<array{key: string, label: string, width: string, align?: string}>
     */
    private function buildPdfColumns(string $category): array
    {
        if ($category === 'revenue') {
            return [
                ['key' => 'payment_code', 'label' => 'Payment Code', 'width' => '13%'],
                ['key' => 'reservation_code', 'label' => 'Reservation', 'width' => '13%'],
                ['key' => 'guest_name', 'label' => 'Guest Name', 'width' => '18%'],
                ['key' => 'transaction_type', 'label' => 'Type', 'width' => '9%'],
                ['key' => 'amount', 'label' => 'Amount', 'width' => '13%', 'align' => 'right'],
                ['key' => 'method', 'label' => 'Method', 'width' => '11%'],
                ['key' => 'status', 'label' => 'Status', 'width' => '11%'],
                ['key' => 'paid_at', 'label' => 'Payment Date', 'width' => '12%'],
            ];
        }

        if ($category === 'occupancy') {
            return [
                ['key' => 'room_number', 'label' => 'Room Number', 'width' => '18%'],
                ['key' => 'room_type', 'label' => 'Room Type', 'width' => '26%'],
                ['key' => 'status', 'label' => 'Room Status', 'width' => '18%'],
                ['key' => 'current_reservation', 'label' => 'Current Reservation', 'width' => '38%'],
            ];
        }

        if ($category === 'guests') {
            return [
                ['key' => 'full_name', 'label' => 'Guest Name', 'width' => '24%'],
                ['key' => 'contact', 'label' => 'Contact Information', 'width' => '36%'],
                ['key' => 'total_reservations', 'label' => 'Reservations', 'width' => '12%', 'align' => 'right'],
                ['key' => 'last_stay_date', 'label' => 'Last Stay', 'width' => '14%'],
                ['key' => 'classification', 'label' => 'Classification', 'width' => '14%'],
            ];
        }

        return [
            ['key' => 'reservation_code', 'label' => 'Reservation Code', 'width' => '16%'],
            ['key' => 'guest_name', 'label' => 'Guest Name', 'width' => '24%'],
            ['key' => 'room_type', 'label' => 'Room Type', 'width' => '22%'],
            ['key' => 'check_in_date', 'label' => 'Check-in Date', 'width' => '13%'],
            ['key' => 'check_out_date', 'label' => 'Check-out Date', 'width' => '13%'],
            ['key' => 'status', 'label' => 'Status', 'width' => '12%'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function mapPdfRows(string $category, array $rows): array
    {
        if ($category === 'revenue') {
            return array_map(function (array $row): array {
                $isRefund = ($row['transaction_type'] ?? '') === PaymentTransactionType::REFUND->value;
                $formattedAmount = $this->formatPdfCurrency($row['amount'] ?? 0);

                return [
                    'payment_code' => (string) ($row['payment_code'] ?? '—'),
                    'reservation_code' => (string) ($row['reservation']['reservation_code'] ?? '—'),
                    'guest_name' => (string) ($row['guest']['full_name'] ?? '—'),
                    'transaction_type' => (string) ($row['transaction_type_label'] ?? $row['transaction_type'] ?? '—'),
                    'amount' => $isRefund ? "-{$formattedAmount}" : $formattedAmount,
                    'method' => (string) ($row['method_label'] ?? $row['method'] ?? '—'),
                    'status' => (string) ($row['status_label'] ?? $row['status'] ?? '—'),
                    'paid_at' => $this->formatPdfDate($row['paid_at'] ?? null),
                    '_is_refund' => $isRefund,
                ];
            }, $rows);
        }

        if ($category === 'occupancy') {
            return array_map(static function (array $row): array {
                $currentRes = $row['current_reservation'] ?? null;
                $resLabel = '—';
                if (is_array($currentRes) && ! empty($currentRes['reservation_code'])) {
                    $guestSuffix = ! empty($currentRes['guest_name']) ? " ({$currentRes['guest_name']})" : '';
                    $resLabel = $currentRes['reservation_code'].$guestSuffix;
                }

                return [
                    'room_number' => 'Room '.($row['room_number'] ?? '—'),
                    'room_type' => (string) ($row['room_type']['name'] ?? '—'),
                    'status' => (string) ($row['status_label'] ?? $row['status'] ?? '—'),
                    'current_reservation' => $resLabel,
                ];
            }, $rows);
        }

        if ($category === 'guests') {
            return array_map(function (array $row): array {
                $contact = implode(' • ', array_filter([
                    $row['email'] ?? null,
                    $row['phone'] ?? null,
                ]));

                return [
                    'full_name' => (string) ($row['full_name'] ?? '—'),
                    'contact' => $contact !== '' ? $contact : '—',
                    'total_reservations' => (string) ($row['total_reservations'] ?? $row['primary_reservations_count'] ?? 0),
                    'last_stay_date' => $this->formatPdfDate($row['last_stay_date'] ?? null),
                    'classification' => (string) ($row['classification_label'] ?? $row['classification'] ?? 'Regular'),
                ];
            }, $rows);
        }

        return array_map(function (array $row): array {
            $lines = array_values(array_filter(
                is_array($row['reservation_rooms'] ?? null) ? $row['reservation_rooms'] : [],
                static fn (mixed $rr): bool => is_array($rr) && ($rr['status'] ?? '') !== ReservationRoomStatus::CANCELLED->value
            ));

            $roomTypeSummary = '—';
            if ($lines !== []) {
                $names = array_values(array_unique(array_filter(array_map(
                    static fn (array $line): ?string => $line['room_type']['name'] ?? null,
                    $lines
                ))));

                if ($names === []) {
                    $roomTypeSummary = count($lines).' '.(count($lines) === 1 ? 'Room' : 'Rooms');
                } elseif (count($names) === 1) {
                    $roomTypeSummary = count($lines) > 1 ? "{$names[0]} ×".count($lines) : $names[0];
                } else {
                    $roomTypeSummary = $names[0].' +'.(count($names) - 1);
                }
            }

            return [
                'reservation_code' => (string) ($row['reservation_code'] ?? '—'),
                'guest_name' => (string) ($row['primary_guest']['full_name'] ?? (isset($row['primary_guest_id']) ? "Guest #{$row['primary_guest_id']}" : '—')),
                'room_type' => $roomTypeSummary,
                'check_in_date' => $this->formatPdfDate($row['check_in_date'] ?? null),
                'check_out_date' => $this->formatPdfDate($row['check_out_date'] ?? null),
                'status' => (string) ($row['status_label'] ?? $row['status'] ?? '—'),
            ];
        }, $rows);
    }

    private function formatPdfCurrency(mixed $value): string
    {
        $numeric = is_numeric($value) ? (float) $value : 0.0;

        return '₱'.number_format($numeric, 2);
    }

    private function formatPdfDate(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '—';
        }

        try {
            $trimmed = trim($value);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
                return CarbonImmutable::createFromFormat('Y-m-d', $trimmed, self::TIMEZONE)->format('M j, Y');
            }

            return CarbonImmutable::parse($trimmed)
                ->setTimezone(self::TIMEZONE)
                ->format('M j, Y');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    /**
     * Validate and resolve report period boundaries in Asia/Manila.
     *
     * @return array{
     *     start_manila: CarbonImmutable,
     *     end_manila: CarbonImmutable,
     *     start_app: CarbonImmutable,
     *     end_app: CarbonImmutable,
     *     date_from: string,
     *     date_to: string,
     *     days: int,
     *     buckets: list<array{label: string, start_date: string, end_date: string}>,
     *     meta: array{date_from: string, date_to: string, timezone: string, days: int}
     * }
     */
    private function resolvePeriod(Request $request, bool $isExport): array
    {
        $validated = $request->validate([
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $todayManila = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $defaultStart = $todayManila->subDays(29);

        $dateFromStr = $validated['date_from'] ?? $defaultStart->toDateString();
        $dateToStr = $validated['date_to'] ?? $todayManila->toDateString();

        $startManila = CarbonImmutable::createFromFormat('Y-m-d', $dateFromStr, self::TIMEZONE)->startOfDay();
        $endManila = CarbonImmutable::createFromFormat('Y-m-d', $dateToStr, self::TIMEZONE)->endOfDay();

        if ($startManila->greaterThan($endManila)) {
            throw ValidationException::withMessages([
                'date_to' => ['The date_to field must be a date after or equal to date_from.'],
            ]);
        }

        $days = (int) $startManila->diffInDays($endManila->startOfDay()) + 1;

        if ($isExport && $days > self::MAX_EXPORT_DAYS) {
            throw ValidationException::withMessages([
                'date_to' => ['Export date range cannot exceed '.self::MAX_EXPORT_DAYS.' days.'],
            ]);
        }

        if (! $isExport && $days > 731) {
            throw ValidationException::withMessages([
                'date_to' => ['Report date range cannot exceed 731 days.'],
            ]);
        }

        $appTimezone = (string) config('app.timezone', 'UTC');

        return [
            'start_manila' => $startManila,
            'end_manila' => $endManila,
            'start_app' => $startManila->setTimezone($appTimezone),
            'end_app' => $endManila->setTimezone($appTimezone),
            'date_from' => $dateFromStr,
            'date_to' => $dateToStr,
            'days' => $days,
            'buckets' => $this->buildTimeBuckets($startManila, $endManila->startOfDay(), $days),
            'meta' => [
                'date_from' => $dateFromStr,
                'date_to' => $dateToStr,
                'timezone' => self::TIMEZONE,
                'days' => $days,
            ],
        ];
    }

    private function resolvePerPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }

    private function resolveSearch(Request $request): ?string
    {
        $raw = $request->query('search');
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Build consistent Asia/Manila time buckets across all 4 reports.
     *
     * @return list<array{label: string, start_date: string, end_date: string}>
     */
    private function buildTimeBuckets(CarbonImmutable $startDay, CarbonImmutable $endDay, int $totalDays): array
    {
        $buckets = [];

        if ($totalDays > 90) {
            $spansYears = $startDay->year !== $endDay->year;
            $cursor = $startDay->startOfMonth();
            while ($cursor->lessThanOrEqualTo($endDay)) {
                $mStart = $cursor->startOfMonth();
                $mEnd = $cursor->endOfMonth()->startOfDay();
                $bStart = $mStart->lessThan($startDay) ? $startDay : $mStart;
                $bEnd = $mEnd->greaterThan($endDay) ? $endDay : $mEnd;
                $buckets[] = [
                    'label' => $spansYears ? $cursor->format('M Y') : $cursor->format('M'),
                    'start_date' => $bStart->toDateString(),
                    'end_date' => $bEnd->toDateString(),
                ];
                $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
            }

            return $buckets;
        }

        if ($totalDays <= 8) {
            for ($i = 0; $i < $totalDays; $i++) {
                $day = $startDay->addDays($i);
                $iso = $day->toDateString();
                $buckets[] = [
                    'label' => $day->format('M j'),
                    'start_date' => $iso,
                    'end_date' => $iso,
                ];
            }

            return $buckets;
        }

        $bucketCount = 6;
        $chunkSize = (int) ceil($totalDays / $bucketCount);
        $offset = 0;
        while ($offset < $totalDays) {
            $bStart = $startDay->addDays($offset);
            $bEnd = $startDay->addDays(min($totalDays - 1, $offset + $chunkSize - 1));
            $buckets[] = [
                'label' => $bStart->format('M j'),
                'start_date' => $bStart->toDateString(),
                'end_date' => $bEnd->toDateString(),
            ];
            $offset += $chunkSize;
        }

        return $buckets;
    }

    // -------------------------------------------------------------------------
    // 1. Reservations Report
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $period
     * @return Builder<Reservation>
     */
    private function buildReservationsQuery(array $period, ?string $search): Builder
    {
        $query = Reservation::query()
            ->whereDate('check_in_date', '>=', $period['date_from'])
            ->whereDate('check_in_date', '<=', $period['date_to']);

        if ($search !== null) {
            $query->where(static function (Builder $q) use ($search): void {
                SqlLike::whereContains($q, 'reservation_code', $search);
                $q->orWhereHas('primaryGuest', static function (Builder $gq) use ($search): void {
                    SqlLike::whereContains($gq, 'first_name', $search);
                    SqlLike::orWhereContains($gq, 'last_name', $search);
                    SqlLike::orWhereContains($gq, 'email', $search);
                    SqlLike::orWhereContains($gq, 'phone', $search);
                })
                    ->orWhereHas('reservationRooms.roomType', static function (Builder $rtq) use ($search): void {
                        SqlLike::whereContains($rtq, 'name', $search);
                    });
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{summary: array<string, int>, series: list<array<string, mixed>>, breakdown: list<array<string, mixed>>}
     */
    private function computeReservationsAnalytics(array $period, ?string $search): array
    {
        $rows = $this->buildReservationsQuery($period, $search)
            ->toBase()
            ->select(['status', 'check_in_date'])
            ->get();

        $counts = [
            ReservationStatus::PENDING->value => 0,
            ReservationStatus::CONFIRMED->value => 0,
            ReservationStatus::CHECKED_IN->value => 0,
            ReservationStatus::CHECKED_OUT->value => 0,
            ReservationStatus::CANCELLED->value => 0,
            ReservationStatus::NO_SHOW->value => 0,
        ];

        $buckets = $period['buckets'];
        $bucketValues = array_fill(0, count($buckets), 0);

        foreach ($rows as $row) {
            $status = (string) $row->status;
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }

            $checkInIso = substr((string) $row->check_in_date, 0, 10);
            foreach ($buckets as $idx => $bucket) {
                if ($checkInIso >= $bucket['start_date'] && $checkInIso <= $bucket['end_date']) {
                    $bucketValues[$idx]++;
                    break;
                }
            }
        }

        $total = $rows->count();

        $series = [];
        foreach ($buckets as $idx => $bucket) {
            $series[] = [
                'label' => $bucket['label'],
                'start_date' => $bucket['start_date'],
                'end_date' => $bucket['end_date'],
                'value' => $bucketValues[$idx],
            ];
        }

        $breakdown = [
            ['key' => ReservationStatus::CONFIRMED->value, 'label' => ReservationStatus::CONFIRMED->label(), 'count' => $counts[ReservationStatus::CONFIRMED->value]],
            ['key' => ReservationStatus::CHECKED_IN->value, 'label' => ReservationStatus::CHECKED_IN->label(), 'count' => $counts[ReservationStatus::CHECKED_IN->value]],
            ['key' => ReservationStatus::CHECKED_OUT->value, 'label' => ReservationStatus::CHECKED_OUT->label(), 'count' => $counts[ReservationStatus::CHECKED_OUT->value]],
            ['key' => ReservationStatus::PENDING->value, 'label' => ReservationStatus::PENDING->label(), 'count' => $counts[ReservationStatus::PENDING->value]],
            ['key' => ReservationStatus::CANCELLED->value, 'label' => ReservationStatus::CANCELLED->label(), 'count' => $counts[ReservationStatus::CANCELLED->value]],
            ['key' => ReservationStatus::NO_SHOW->value, 'label' => ReservationStatus::NO_SHOW->label(), 'count' => $counts[ReservationStatus::NO_SHOW->value]],
        ];

        return [
            'summary' => [
                'total' => $total,
                'confirmed' => $counts[ReservationStatus::CONFIRMED->value],
                'checked_in' => $counts[ReservationStatus::CHECKED_IN->value],
                'checked_out' => $counts[ReservationStatus::CHECKED_OUT->value],
                'pending' => $counts[ReservationStatus::PENDING->value],
                'cancelled' => $counts[ReservationStatus::CANCELLED->value],
                'no_show' => $counts[ReservationStatus::NO_SHOW->value],
            ],
            'series' => $series,
            'breakdown' => $breakdown,
        ];
    }

    // -------------------------------------------------------------------------
    // 2. Revenue Report
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $period
     * @return Builder<Payment>
     */
    private function buildRevenuePaymentsQuery(array $period, ?string $search): Builder
    {
        $query = Payment::query()
            ->whereBetween('paid_at', [$period['start_app'], $period['end_app']]);

        if ($search !== null) {
            $query->where(static function (Builder $q) use ($search): void {
                SqlLike::whereContains($q, 'payment_code', $search);
                SqlLike::orWhereContains($q, 'reference_number', $search);
                $q->orWhereHas('reservation', static function (Builder $rq) use ($search): void {
                    SqlLike::whereContains($rq, 'reservation_code', $search);
                })
                    ->orWhereHas('guest', static function (Builder $gq) use ($search): void {
                        SqlLike::whereContains($gq, 'first_name', $search);
                        SqlLike::orWhereContains($gq, 'last_name', $search);
                    });
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{summary: array<string, mixed>, series: list<array<string, mixed>>, breakdown: list<array<string, mixed>>}
     */
    private function computeRevenueAnalytics(array $period, ?string $search): array
    {
        $paymentRows = $this->buildRevenuePaymentsQuery($period, $search)
            ->toBase()
            ->select(['reservation_id', 'status', 'transaction_type', 'method', 'amount', 'paid_at'])
            ->get();

        $totalCollectedCents = 0;
        $totalRefundedCents = 0;

        $methodCents = [
            PaymentMethod::CASH->value => 0,
            PaymentMethod::CARD->value => 0,
            PaymentMethod::ONLINE->value => 0,
        ];
        $methodCounts = [
            PaymentMethod::CASH->value => 0,
            PaymentMethod::CARD->value => 0,
            PaymentMethod::ONLINE->value => 0,
        ];

        $buckets = $period['buckets'];
        $bucketCents = array_fill(0, count($buckets), 0);

        foreach ($paymentRows as $row) {
            if ((string) $row->status !== PaymentRecordStatus::COMPLETED->value) {
                continue;
            }

            $amountCents = $this->paymentService->toCents((string) $row->amount);
            $type = (string) $row->transaction_type;
            $method = (string) $row->method;

            if ($type === PaymentTransactionType::PAYMENT->value) {
                $signedCents = $amountCents;
                $totalCollectedCents += $amountCents;
            } elseif ($type === PaymentTransactionType::REFUND->value) {
                $signedCents = -$amountCents;
                $totalRefundedCents += $amountCents;
            } else {
                continue;
            }

            if (array_key_exists($method, $methodCents)) {
                $methodCents[$method] += $signedCents;
                $methodCounts[$method]++;
            }

            if ($row->paid_at !== null) {
                $paidDateManila = CarbonImmutable::parse((string) $row->paid_at, (string) config('app.timezone', 'UTC'))
                    ->setTimezone(self::TIMEZONE)
                    ->toDateString();

                foreach ($buckets as $idx => $bucket) {
                    if ($paidDateManila >= $bucket['start_date'] && $paidDateManila <= $bucket['end_date']) {
                        $bucketCents[$idx] += $signedCents;
                        break;
                    }
                }
            }
        }

        $netCollectedCents = $totalCollectedCents - $totalRefundedCents;

        // Authoritative billed & outstanding totals:
        // - Unfiltered: non-cancelled reservations with check_in_date in period.
        // - Filtered by search: distinct non-cancelled reservations linked to the filtered payments.
        $matchedReservationIds = null;
        if ($search !== null) {
            $matchedReservationIds = $paymentRows
                ->pluck('reservation_id')
                ->filter(static fn (mixed $id): bool => $id !== null)
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        [$totalBilledCents, $outstandingBalanceCents] = $this->computePeriodReservationFinancials(
            $period,
            $matchedReservationIds
        );

        $series = [];
        foreach ($buckets as $idx => $bucket) {
            $series[] = [
                'label' => $bucket['label'],
                'start_date' => $bucket['start_date'],
                'end_date' => $bucket['end_date'],
                'value' => $this->paymentService->fromCents($bucketCents[$idx]),
            ];
        }

        $breakdown = [
            [
                'key' => PaymentMethod::CARD->value,
                'label' => PaymentMethod::CARD->label(),
                'amount' => $this->paymentService->fromCents($methodCents[PaymentMethod::CARD->value]),
                'count' => $methodCounts[PaymentMethod::CARD->value],
            ],
            [
                'key' => PaymentMethod::CASH->value,
                'label' => PaymentMethod::CASH->label(),
                'amount' => $this->paymentService->fromCents($methodCents[PaymentMethod::CASH->value]),
                'count' => $methodCounts[PaymentMethod::CASH->value],
            ],
            [
                'key' => PaymentMethod::ONLINE->value,
                'label' => PaymentMethod::ONLINE->label(),
                'amount' => $this->paymentService->fromCents($methodCents[PaymentMethod::ONLINE->value]),
                'count' => $methodCounts[PaymentMethod::ONLINE->value],
            ],
        ];

        return [
            'summary' => [
                'total_billed' => $this->paymentService->fromCents($totalBilledCents),
                'total_collected' => $this->paymentService->fromCents($totalCollectedCents),
                'total_refunded' => $this->paymentService->fromCents($totalRefundedCents),
                'net_collected' => $this->paymentService->fromCents($netCollectedCents),
                'outstanding_balance' => $this->paymentService->fromCents($outstandingBalanceCents),
                'transactions_count' => $paymentRows->count(),
            ],
            'series' => $series,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Compute total_billed and authoritative outstanding_balance (in centavos)
     * across non-cancelled reservations.
     *
     * When $reservationIds is null (unfiltered revenue report), scopes to reservations
     * whose check_in_date falls within the period. When $reservationIds is provided
     * (search-filtered revenue report), scopes strictly to those matched reservations.
     *
     * @param  array<string, mixed>  $period
     * @param  list<int>|null  $reservationIds
     * @return array{0: int, 1: int}
     */
    private function computePeriodReservationFinancials(array $period, ?array $reservationIds = null): array
    {
        if ($reservationIds === []) {
            return [0, 0];
        }

        $completedTotalsSubquery = DB::table('payments')
            ->where('status', PaymentRecordStatus::COMPLETED->value)
            ->selectRaw(
                'reservation_id, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_paid, '
                .'ROUND(COALESCE(SUM(CASE WHEN transaction_type = ? THEN amount ELSE 0 END), 0), 2) as total_refunded',
                [
                    PaymentTransactionType::PAYMENT->value,
                    PaymentTransactionType::REFUND->value,
                ]
            )
            ->groupBy('reservation_id');

        $totalBilledCents = 0;
        $outstandingCents = 0;

        $chunks = $reservationIds === null ? [null] : array_chunk($reservationIds, 500);

        foreach ($chunks as $idChunk) {
            $query = DB::table('reservations')
                ->leftJoinSub($completedTotalsSubquery, 'pay_agg', static function ($join): void {
                    $join->on('pay_agg.reservation_id', '=', 'reservations.id');
                })
                ->where('reservations.status', '!=', ReservationStatus::CANCELLED->value);

            if ($idChunk === null) {
                $query
                    ->whereDate('reservations.check_in_date', '>=', $period['date_from'])
                    ->whereDate('reservations.check_in_date', '<=', $period['date_to']);
            } else {
                $query->whereIn('reservations.id', $idChunk);
            }

            $rows = $query
                ->select([
                    'reservations.total_amount',
                    'pay_agg.total_paid',
                    'pay_agg.total_refunded',
                ])
                ->get();

            foreach ($rows as $row) {
                $billedCents = $this->paymentService->toCents((string) $row->total_amount);
                $paidCents = $this->paymentService->toCents((string) ($row->total_paid ?? '0'));
                $refundedCents = $this->paymentService->toCents((string) ($row->total_refunded ?? '0'));
                $effectivePaidCents = max(0, $paidCents - $refundedCents);

                $totalBilledCents += $billedCents;
                $outstandingCents += max(0, $billedCents - $effectivePaidCents);
            }
        }

        return [$totalBilledCents, $outstandingCents];
    }

    // -------------------------------------------------------------------------
    // 3. Occupancy Report
    // -------------------------------------------------------------------------

    /**
     * @return Builder<Room>
     */
    private function buildOccupancyRoomsQuery(?string $search): Builder
    {
        $query = Room::query();

        if ($search !== null) {
            $query->where(static function (Builder $q) use ($search): void {
                SqlLike::whereContains($q, 'room_number', $search);
                SqlLike::orWhereContains($q, 'status', $search);
                $q->orWhereHas('roomType', static function (Builder $rtq) use ($search): void {
                    SqlLike::whereContains($rtq, 'name', $search);
                });
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{summary: array<string, mixed>, series: list<array<string, mixed>>, breakdown: list<array<string, mixed>>}
     */
    private function computeOccupancyAnalytics(array $period): array
    {
        $statusCounts = Room::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->toBase()
            ->pluck('aggregate', 'status');

        $occupied = (int) ($statusCounts[RoomStatus::OCCUPIED->value] ?? 0);
        $available = (int) ($statusCounts[RoomStatus::AVAILABLE->value] ?? 0);
        $cleaning = (int) ($statusCounts[RoomStatus::CLEANING->value] ?? 0);
        $maintenance = (int) ($statusCounts[RoomStatus::MAINTENANCE->value] ?? 0);
        $inactive = (int) ($statusCounts[RoomStatus::INACTIVE->value] ?? 0);

        $operationalTotal = $occupied + $available + $cleaning + $maintenance;
        $occupancyRate = $operationalTotal > 0
            ? round(($occupied / $operationalTotal) * 100, 1)
            : 0.0;

        // Reservations overlapping [date_from, date_to] (excluding cancelled & no_show)
        $overlappingReservations = DB::table('reservations')
            ->leftJoin('reservation_rooms', 'reservation_rooms.reservation_id', '=', 'reservations.id')
            ->whereNotIn('reservations.status', [
                ReservationStatus::CANCELLED->value,
                ReservationStatus::NO_SHOW->value,
            ])
            ->whereDate('reservations.check_in_date', '<=', $period['date_to'])
            ->whereDate('reservations.check_out_date', '>=', $period['date_from'])
            ->selectRaw('reservations.id, reservations.check_in_date, reservations.check_out_date, COUNT(reservation_rooms.id) as rooms_count')
            ->groupBy('reservations.id', 'reservations.check_in_date', 'reservations.check_out_date')
            ->get();

        $series = [];
        foreach ($period['buckets'] as $bucket) {
            $occupiedRoomsInBucket = 0;
            foreach ($overlappingReservations as $res) {
                $checkIn = substr((string) $res->check_in_date, 0, 10);
                $checkOut = substr((string) $res->check_out_date, 0, 10);
                $overlaps = $checkIn <= $bucket['end_date']
                    && ($checkOut > $bucket['start_date'] || ($checkOut === $checkIn && $checkIn >= $bucket['start_date']));

                if ($overlaps) {
                    $occupiedRoomsInBucket += max(1, (int) $res->rooms_count);
                }
            }

            $pct = $operationalTotal > 0
                ? min(100.0, round(($occupiedRoomsInBucket / $operationalTotal) * 100, 1))
                : 0.0;

            $series[] = [
                'label' => $bucket['label'],
                'start_date' => $bucket['start_date'],
                'end_date' => $bucket['end_date'],
                'value' => $pct,
            ];
        }

        $breakdown = [
            ['key' => RoomStatus::OCCUPIED->value, 'label' => RoomStatus::OCCUPIED->label(), 'count' => $occupied],
            ['key' => RoomStatus::AVAILABLE->value, 'label' => RoomStatus::AVAILABLE->label(), 'count' => $available],
            ['key' => RoomStatus::CLEANING->value, 'label' => RoomStatus::CLEANING->label(), 'count' => $cleaning],
            ['key' => RoomStatus::MAINTENANCE->value, 'label' => RoomStatus::MAINTENANCE->label(), 'count' => $maintenance],
        ];

        return [
            'summary' => [
                'occupancy_rate' => $occupancyRate,
                'occupied' => $occupied,
                'available' => $available,
                'cleaning' => $cleaning,
                'maintenance' => $maintenance,
                'inactive' => $inactive,
                'operational_total' => $operationalTotal,
            ],
            'series' => $series,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Serialize physical room rows enriched with currently checked-in reservation (zero N+1).
     *
     * @param  Collection<int, Room>  $rooms
     * @return list<array<string, mixed>>
     */
    private function serializeOccupancyRooms(Collection $rooms, Request $request): array
    {
        $roomIds = $rooms->pluck('id')->all();

        $activeStaysByRoomId = [];
        if ($roomIds !== []) {
            $activeLines = ReservationRoom::query()
                ->with(['reservation.primaryGuest'])
                ->whereIn('room_id', $roomIds)
                ->where('status', ReservationRoomStatus::CHECKED_IN->value)
                ->whereHas('reservation', static function (Builder $rq): void {
                    $rq->where('status', ReservationStatus::CHECKED_IN->value);
                })
                ->orderByDesc('checked_in_at')
                ->orderByDesc('id')
                ->get();

            foreach ($activeLines as $line) {
                if ($line->room_id !== null && ! isset($activeStaysByRoomId[$line->room_id]) && $line->reservation !== null) {
                    $activeStaysByRoomId[$line->room_id] = $line->reservation;
                }
            }
        }

        $serialized = [];
        foreach ($rooms as $room) {
            $row = (new RoomResource($room))->resolve($request);
            $activeReservation = $activeStaysByRoomId[$room->id] ?? null;

            $row['current_reservation'] = $activeReservation ? [
                'id' => $activeReservation->id,
                'reservation_code' => $activeReservation->reservation_code,
                'status' => $activeReservation->status?->value,
                'status_label' => $activeReservation->status?->label(),
                'check_in_date' => $activeReservation->check_in_date?->toDateString(),
                'check_out_date' => $activeReservation->check_out_date?->toDateString(),
                'guest_name' => $activeReservation->primaryGuest?->full_name,
            ] : null;

            $serialized[] = $row;
        }

        return $serialized;
    }

    // -------------------------------------------------------------------------
    // 4. Guests Report
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $period
     * @return Builder<Guest>
     */
    private function buildGuestsQuery(array $period, ?string $search, bool $withIndicators): Builder
    {
        $query = Guest::query();

        if ($withIndicators) {
            $query->select('guests.*')
                ->withCount('primaryReservations');
            $this->attachGuestStayIndicators($query);
        }

        $query->where(static function (Builder $q) use ($period): void {
            $q->whereBetween('guests.created_at', [$period['start_app'], $period['end_app']])
                ->orWhereExists(static function ($sub) use ($period): void {
                    $sub->selectRaw('1')
                        ->from('reservations')
                        ->whereDate('reservations.check_in_date', '<=', $period['date_to'])
                        ->whereDate('reservations.check_out_date', '>=', $period['date_from'])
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
        });

        if ($search !== null) {
            $query->where(static function (Builder $q) use ($search): void {
                SqlLike::whereContains($q, 'guests.first_name', $search);
                SqlLike::orWhereContains($q, 'guests.middle_name', $search);
                SqlLike::orWhereContains($q, 'guests.last_name', $search);
                SqlLike::orWhereContains($q, 'guests.email', $search);
                SqlLike::orWhereContains($q, 'guests.phone', $search);
                SqlLike::orWhereContains($q, 'guests.id_number', $search);
            });
        }

        return $query;
    }

    /**
     * Mirror GuestController stay indicators plus non-cancelled reservation count for returning classification.
     *
     * @param  Builder<Guest>  $query
     */
    private function attachGuestStayIndicators(Builder $query): void
    {
        $query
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
            )
            ->selectSub(
                Reservation::query()
                    ->selectRaw('COUNT(*)')
                    ->where('reservations.status', '!=', ReservationStatus::CANCELLED->value)
                    ->where(static function (Builder $rq): void {
                        $rq->whereColumn('reservations.primary_guest_id', 'guests.id')
                            ->orWhereExists(static function ($sub): void {
                                $sub->selectRaw('1')
                                    ->from('reservation_guests')
                                    ->whereColumn('reservation_guests.reservation_id', 'reservations.id')
                                    ->whereColumn('reservation_guests.guest_id', 'guests.id');
                            });
                    }),
                'non_cancelled_reservations_count'
            );
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{summary: array<string, int>, series: list<array<string, mixed>>, breakdown: list<array<string, mixed>>}
     */
    private function computeGuestsAnalytics(array $period, ?string $search): array
    {
        $guestRows = $this->buildGuestsQuery($period, $search, false)
            ->select(['guests.id', 'guests.created_at'])
            ->selectSub(
                Reservation::query()
                    ->selectRaw('COUNT(*)')
                    ->where('reservations.status', '!=', ReservationStatus::CANCELLED->value)
                    ->where(static function (Builder $rq): void {
                        $rq->whereColumn('reservations.primary_guest_id', 'guests.id')
                            ->orWhereExists(static function ($sub): void {
                                $sub->selectRaw('1')
                                    ->from('reservation_guests')
                                    ->whereColumn('reservation_guests.reservation_id', 'reservations.id')
                                    ->whereColumn('reservation_guests.guest_id', 'guests.id');
                            });
                    }),
                'non_cancelled_reservations_count'
            )
            ->get();

        $guestIds = $guestRows->pluck('id')->all();

        $totalGuests = $guestRows->count();
        $newGuests = 0;
        $returningGuests = 0;
        $classReturning = 0;
        $classNew = 0;
        $classRegular = 0;

        $appTimezone = (string) config('app.timezone', 'UTC');
        $createdDatesByGuestId = [];

        foreach ($guestRows as $guest) {
            $nonCancelledCount = (int) $guest->getAttribute('non_cancelled_reservations_count');
            $createdManila = $guest->created_at
                ? CarbonImmutable::parse($guest->created_at->format('Y-m-d H:i:s'), $appTimezone)
                    ->setTimezone(self::TIMEZONE)
                    ->toDateString()
                : null;

            $createdDatesByGuestId[$guest->id] = $createdManila;

            $isNewInPeriod = $createdManila !== null
                && $createdManila >= $period['date_from']
                && $createdManila <= $period['date_to'];
            $isReturning = $nonCancelledCount > 1;

            if ($isNewInPeriod) {
                $newGuests++;
            }
            if ($isReturning) {
                $returningGuests++;
                $classReturning++;
            } elseif ($isNewInPeriod) {
                $classNew++;
            } else {
                $classRegular++;
            }
        }

        // Gather reservation check_in_date associations within the period for series bucketing
        $stayDatesByGuestId = [];
        if ($guestIds !== []) {
            $primaryStays = DB::table('reservations')
                ->whereIn('primary_guest_id', $guestIds)
                ->whereDate('check_in_date', '>=', $period['date_from'])
                ->whereDate('check_in_date', '<=', $period['date_to'])
                ->select(['primary_guest_id as guest_id', 'check_in_date'])
                ->get();

            foreach ($primaryStays as $row) {
                $stayDatesByGuestId[$row->guest_id][] = substr((string) $row->check_in_date, 0, 10);
            }

            $companionStays = DB::table('reservation_guests')
                ->join('reservations', 'reservations.id', '=', 'reservation_guests.reservation_id')
                ->whereIn('reservation_guests.guest_id', $guestIds)
                ->whereDate('reservations.check_in_date', '>=', $period['date_from'])
                ->whereDate('reservations.check_in_date', '<=', $period['date_to'])
                ->select(['reservation_guests.guest_id', 'reservations.check_in_date'])
                ->get();

            foreach ($companionStays as $row) {
                $stayDatesByGuestId[$row->guest_id][] = substr((string) $row->check_in_date, 0, 10);
            }
        }

        $series = [];
        foreach ($period['buckets'] as $bucket) {
            $activeCount = 0;
            foreach ($guestIds as $gid) {
                $createdDate = $createdDatesByGuestId[$gid] ?? null;
                if ($createdDate !== null && $createdDate >= $bucket['start_date'] && $createdDate <= $bucket['end_date']) {
                    $activeCount++;

                    continue;
                }

                $stays = $stayDatesByGuestId[$gid] ?? [];
                foreach ($stays as $checkInDate) {
                    if ($checkInDate >= $bucket['start_date'] && $checkInDate <= $bucket['end_date']) {
                        $activeCount++;
                        break;
                    }
                }
            }

            $series[] = [
                'label' => $bucket['label'],
                'start_date' => $bucket['start_date'],
                'end_date' => $bucket['end_date'],
                'value' => $activeCount,
            ];
        }

        $breakdown = [
            ['key' => 'returning', 'label' => 'Returning', 'count' => $classReturning],
            ['key' => 'new', 'label' => 'New', 'count' => $classNew],
            ['key' => 'regular', 'label' => 'Regular', 'count' => $classRegular],
        ];

        return [
            'summary' => [
                'total_guests' => $totalGuests,
                'new_guests' => $newGuests,
                'returning_guests' => $returningGuests,
            ],
            'series' => $series,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @param  Collection<int, Guest>  $guests
     * @param  array<string, mixed>  $period
     * @return list<array<string, mixed>>
     */
    private function serializeGuestsRows(Collection $guests, array $period, Request $request): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');
        $rows = [];

        foreach ($guests as $guest) {
            $resource = (new GuestResource($guest))->resolve($request);
            $nonCancelledCount = (int) $guest->getAttribute('non_cancelled_reservations_count');

            $createdManila = $guest->created_at
                ? CarbonImmutable::parse($guest->created_at->format('Y-m-d H:i:s'), $appTimezone)
                    ->setTimezone(self::TIMEZONE)
                    ->toDateString()
                : null;

            $isNewInPeriod = $createdManila !== null
                && $createdManila >= $period['date_from']
                && $createdManila <= $period['date_to'];

            $classification = $nonCancelledCount > 1
                ? 'returning'
                : ($isNewInPeriod ? 'new' : 'regular');

            $resource['total_reservations'] = $nonCancelledCount;
            $resource['classification'] = $classification;
            $resource['classification_label'] = ucfirst($classification);

            $rows[] = $resource;
        }

        return $rows;
    }
}
