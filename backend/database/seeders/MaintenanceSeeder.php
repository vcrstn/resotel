<?php

namespace Database\Seeders;

use App\Enums\EmploymentStatus;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MaintenanceSeeder extends Seeder
{
    /**
     * Environments permitted to seed local/UAT maintenance QA records.
     *
     * @var list<string>
     */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    /**
     * Clearly identifiable QA prefix for seeded maintenance requests.
     * Deliberately non-numeric after `MNT-` so real operational `MNT-000001` sequencing is unaffected.
     */
    public const REQUEST_CODE_PREFIX = 'MNT-QA-';

    /**
     * Clearly identifiable QA maintenance staff profiles (created only if absent).
     *
     * @return list<array{
     *     employee_number: string,
     *     first_name: string,
     *     last_name: string,
     *     department: StaffDepartment,
     *     position: string,
     *     contact_number: string,
     *     employment_status: EmploymentStatus,
     *     notes: string
     * }>
     */
    public static function staffDefinitions(): array
    {
        return [
            [
                'employee_number' => 'EMP-MNT-901',
                'first_name' => 'Mateo',
                'last_name' => 'Santos',
                'department' => StaffDepartment::MAINTENANCE,
                'position' => 'Senior Maintenance Technician',
                'contact_number' => '+63 917 501 0901',
                'employment_status' => EmploymentStatus::ACTIVE,
                'notes' => 'QA/Demo maintenance staff record created by MaintenanceSeeder.',
            ],
            [
                'employee_number' => 'EMP-MNT-902',
                'first_name' => 'Ramon',
                'last_name' => 'Dela Cruz',
                'department' => StaffDepartment::MAINTENANCE,
                'position' => 'HVAC & Electrical Specialist',
                'contact_number' => '+63 917 501 0902',
                'employment_status' => EmploymentStatus::ACTIVE,
                'notes' => 'QA/Demo maintenance staff record created by MaintenanceSeeder.',
            ],
            [
                'employee_number' => 'EMP-MNT-903',
                'first_name' => 'Dante',
                'last_name' => 'Navarro',
                'department' => StaffDepartment::MAINTENANCE,
                'position' => 'Facilities Technician',
                'contact_number' => '+63 917 501 0903',
                'employment_status' => EmploymentStatus::ON_LEAVE,
                'notes' => 'QA/Demo on-leave maintenance staff record to verify assignment eligibility filtering.',
            ],
        ];
    }

    /**
     * Clearly identifiable QA rooms for exercising out-of-service room integration without touching UAT rooms.
     *
     * @return list<array{
     *     room_number: string,
     *     room_type_name: string,
     *     floor: int,
     *     initial_status: RoomStatus,
     *     description: string
     * }>
     */
    public static function roomDefinitions(): array
    {
        return [
            [
                'room_number' => 'QA-201',
                'room_type_name' => 'Deluxe Room',
                'floor' => 2,
                'initial_status' => RoomStatus::MAINTENANCE,
                'description' => 'QA/Demo room for MaintenanceSeeder (concurrent out-of-service repair scenarios).',
            ],
            [
                'room_number' => 'QA-202',
                'room_type_name' => 'Executive Suite',
                'floor' => 2,
                'initial_status' => RoomStatus::MAINTENANCE,
                'description' => 'QA/Demo room for MaintenanceSeeder (awaiting-verification out-of-service scenario).',
            ],
            [
                'room_number' => 'QA-203',
                'room_type_name' => 'Presidential Suite',
                'floor' => 3,
                'initial_status' => RoomStatus::AVAILABLE,
                'description' => 'QA/Demo room for MaintenanceSeeder (available room for new OOS request testing).',
            ],
        ];
    }

    /**
     * Seed realistic, idempotent maintenance QA records for local/UAT testing.
     * Never modifies existing UAT rooms, staff profiles, or previously seeded/modified requests.
     */
    public function run(): void
    {
        $this->guardEnvironment();

        DB::transaction(function (): void {
            $now = CarbonImmutable::now('Asia/Manila');

            [$primaryTech, $secondaryTech] = $this->resolveOrSeedMaintenanceStaff();
            $qaRooms = $this->resolveOrSeedQaRooms();
            $existingRooms = Room::query()
                ->where('status', '!=', RoomStatus::INACTIVE->value)
                ->orderBy('room_number')
                ->get()
                ->keyBy('room_number');

            $occupiedOrFirstRoom = $existingRooms->get('UAT-101') ?? $qaRooms['QA-203'] ?? $existingRooms->first();
            $cleaningOrSecondRoom = $existingRooms->get('UAT-102') ?? $qaRooms['QA-203'] ?? $existingRooms->first();
            $qa201 = $qaRooms['QA-201'] ?? null;
            $qa202 = $qaRooms['QA-202'] ?? null;
            $qa203 = $qaRooms['QA-203'] ?? $occupiedOrFirstRoom;

            $frontDeskUser = User::query()->where('role', UserRole::FRONT_DESK->value)->orderBy('id')->first();
            $managerUser = User::query()->where('role', UserRole::MANAGER->value)->orderBy('id')->first();
            $adminUser = User::query()->where('role', UserRole::ADMIN->value)->orderBy('id')->first();

            $reporter = $frontDeskUser ?? $managerUser ?? $adminUser;
            $supervisor = $managerUser ?? $adminUser ?? $frontDeskUser;

            $records = $this->buildRequestDefinitions(
                now: $now,
                primaryTech: $primaryTech,
                secondaryTech: $secondaryTech,
                reporterId: $reporter?->id,
                supervisorId: $supervisor?->id,
                qa201: $qa201,
                qa202: $qa202,
                qa203: $qa203,
                roomA: $occupiedOrFirstRoom,
                roomB: $cleaningOrSecondRoom,
            );

            $createdCount = 0;
            $skippedCount = 0;

            foreach ($records as $record) {
                $code = $record['request_code'];
                $existing = MaintenanceRequest::query()->where('request_code', $code)->first();

                if ($existing !== null) {
                    $skippedCount++;

                    continue;
                }

                $isNewOosEntryLogSource = (bool) ($record['_seed_oos_entry_log'] ?? false);
                unset($record['_seed_oos_entry_log']);

                $created = MaintenanceRequest::query()->create($record);
                $createdCount++;

                // Record RoomStatusLog source link only for newly created QA room OOS entries
                // so cancel-before-start restoration behaves identically to live API creation.
                if ($isNewOosEntryLogSource && $created->room_id !== null) {
                    RoomStatusLog::query()->firstOrCreate(
                        [
                            'room_id' => $created->room_id,
                            'source_type' => $created->getMorphClass(),
                            'source_id' => $created->id,
                            'to_status' => RoomStatus::MAINTENANCE->value,
                        ],
                        [
                            'from_status' => RoomStatus::AVAILABLE->value,
                            'reason' => "QA seed: Out-of-service maintenance request {$created->request_code} placed room under maintenance.",
                            'changed_by' => $reporter?->id,
                        ]
                    );
                }
            }

            $this->command?->info(
                "MaintenanceSeeder complete: {$createdCount} created, {$skippedCount} skipped (already existed)."
            );
        });
    }

    /**
     * Reuse existing active maintenance staff if available; otherwise seed QA maintenance staff idempotently.
     *
     * @return array{0: StaffProfile, 1: StaffProfile}
     */
    private function resolveOrSeedMaintenanceStaff(): array
    {
        $existingActive = StaffProfile::query()
            ->where('department', StaffDepartment::MAINTENANCE->value)
            ->where('employment_status', EmploymentStatus::ACTIVE->value)
            ->orderBy('id')
            ->get();

        if ($existingActive->count() >= 2) {
            return [$existingActive[0], $existingActive[1]];
        }

        $seeded = [];
        foreach (self::staffDefinitions() as $definition) {
            $profile = StaffProfile::withTrashed()
                ->where('employee_number', $definition['employee_number'])
                ->first();

            if ($profile === null) {
                $profile = StaffProfile::query()->create($definition);
            }

            $seeded[$definition['employee_number']] = $profile;
        }

        $activeList = StaffProfile::query()
            ->where('department', StaffDepartment::MAINTENANCE->value)
            ->where('employment_status', EmploymentStatus::ACTIVE->value)
            ->orderBy('id')
            ->get();

        if ($activeList->count() >= 2) {
            return [$activeList[0], $activeList[1]];
        }

        return [
            $seeded['EMP-MNT-901'],
            $seeded['EMP-MNT-902'] ?? $seeded['EMP-MNT-901'],
        ];
    }

    /**
     * Seed QA-only rooms without modifying any existing operational or UAT rooms.
     *
     * @return array<string, Room>
     */
    private function resolveOrSeedQaRooms(): array
    {
        $activeRoomTypes = RoomType::query()
            ->where('status', RoomTypeStatus::ACTIVE->value)
            ->orderBy('id')
            ->get();

        if ($activeRoomTypes->isEmpty()) {
            return [];
        }

        $rooms = [];
        foreach (self::roomDefinitions() as $index => $definition) {
            $existing = Room::withTrashed()
                ->where('room_number', $definition['room_number'])
                ->first();

            if ($existing !== null) {
                if (! $existing->trashed()) {
                    $rooms[$definition['room_number']] = $existing;
                }

                continue;
            }

            $roomType = $activeRoomTypes->firstWhere('name', $definition['room_type_name'])
                ?? $activeRoomTypes[$index % $activeRoomTypes->count()];

            $rooms[$definition['room_number']] = Room::query()->create([
                'room_type_id' => $roomType->id,
                'room_number' => $definition['room_number'],
                'floor' => $definition['floor'],
                'status' => $definition['initial_status'],
                'description' => $definition['description'],
            ]);
        }

        return $rooms;
    }

    /**
     * Build 18 realistic QA maintenance request definitions spanning:
     * - All 5 statuses: pending (5), in_progress (4), awaiting_verification (3), completed (4), cancelled (2)
     * - All 4 priorities: low (4), normal (6), high (5), urgent (3)
     * - All 6 categories: electrical, plumbing, air_conditioning, furniture, general, other
     * - Both location types: guest_room (10) & common_area (8)
     * - Assigned (13) & unassigned (5, including 4 open)
     * - Out-of-service (4 open on QA-201 & QA-202) & non-OOS (14)
     * - Recent (today–3 days) & older (4–28 days) reported timestamps for date filtering & pagination
     *
     * @return list<array<string, mixed>>
     */
    private function buildRequestDefinitions(
        CarbonImmutable $now,
        StaffProfile $primaryTech,
        StaffProfile $secondaryTech,
        ?int $reporterId,
        ?int $supervisorId,
        ?Room $qa201,
        ?Room $qa202,
        ?Room $qa203,
        ?Room $roomA,
        ?Room $roomB,
    ): array {
        $guestRoom = static function (?Room $room, string $fallbackCommonLocation, bool $oos = false): array {
            if ($room !== null) {
                return [
                    'location_type' => MaintenanceLocationType::GUEST_ROOM,
                    'room_id' => $room->id,
                    'common_location' => null,
                    'room_out_of_service' => $oos,
                ];
            }

            return [
                'location_type' => MaintenanceLocationType::COMMON_AREA,
                'room_id' => null,
                'common_location' => $fallbackCommonLocation,
                'room_out_of_service' => false,
            ];
        };

        $commonArea = static fn (string $location): array => [
            'location_type' => MaintenanceLocationType::COMMON_AREA,
            'room_id' => null,
            'common_location' => $location,
            'room_out_of_service' => false,
        ];

        $isQa201Oos = $qa201 !== null;
        $isQa202Oos = $qa202 !== null;

        return [
            // 1. Air conditioning not cooling | High | Pending | Unassigned | OOS on QA-201
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0001',
                ...$guestRoom($qa201, '2nd Floor East Wing', $isQa201Oos),
                'category' => MaintenanceCategory::AIR_CONDITIONING,
                'description' => 'Air conditioning not cooling effectively; evaporator fan runs but room temperature stays above 27°C.',
                'priority' => MaintenancePriority::HIGH,
                'status' => MaintenanceRequestStatus::PENDING,
                'assigned_staff_id' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'reported_by' => $reporterId,
                'reported_at' => $now->subHours(2),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Check refrigerant pressure and condenser coil cleanliness.',
                '_seed_oos_entry_log' => $isQa201Oos,
            ],
            // 2. Bathroom faucet leaking | Normal (Medium) | Pending | Assigned | Non-OOS on UAT-102
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0002',
                ...$guestRoom($roomB, 'Ground Floor Restroom', false),
                'category' => MaintenanceCategory::PLUMBING,
                'description' => 'Bathroom faucet leaking steadily at the base handle; minor drip inside vanity cabinet.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::PENDING,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subHours(4),
                'reported_by' => $reporterId,
                'reported_at' => $now->subHours(5),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Non-out-of-service task logged alongside room cleaning.',
            ],
            // 3. Broken room door lock | Urgent | Pending | Unassigned | OOS on QA-201
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0003',
                ...$guestRoom($qa201, '2nd Floor Service Door', $isQa201Oos),
                'category' => MaintenanceCategory::GENERAL,
                'description' => 'Broken room door lock; electronic keycard latch fails to engage and manual deadbolt sticks.',
                'priority' => MaintenancePriority::URGENT,
                'status' => MaintenanceRequestStatus::PENDING,
                'assigned_staff_id' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'reported_by' => $reporterId,
                'reported_at' => $now->subHour(),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Priority safety lock issue; keep room out of service.',
                '_seed_oos_entry_log' => $isQa201Oos,
            ],
            // 4. Television not working | Low | In Progress | Assigned | Non-OOS on UAT-101
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0004',
                ...$guestRoom($roomA, 'Lobby Media Wall', false),
                'category' => MaintenanceCategory::ELECTRICAL,
                'description' => 'Television not working; screen remains blank with standby indicator blinking twice.',
                'priority' => MaintenancePriority::LOW,
                'status' => MaintenanceRequestStatus::IN_PROGRESS,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subHours(20),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDay(),
                'started_at' => $now->subHours(8),
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Checking HDMI box and power supply board during guest-approved window.',
            ],
            // 5. Electrical outlet malfunction | High | In Progress | Assigned | OOS on QA-201
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0005',
                ...$guestRoom($qa201, '2nd Floor Linen Room', $isQa201Oos),
                'category' => MaintenanceCategory::ELECTRICAL,
                'description' => 'Electrical outlet malfunction near bedside table; wall socket trips room breaker when loaded.',
                'priority' => MaintenancePriority::HIGH,
                'status' => MaintenanceRequestStatus::IN_PROGRESS,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subHours(22),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDay()->subHours(3),
                'started_at' => $now->subHours(6),
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Concurrent OOS request on QA-201; closing one request keeps room in maintenance.',
                '_seed_oos_entry_log' => $isQa201Oos,
            ],
            // 6. Shower drain clogged | Normal (Medium) | Awaiting Verification | Assigned | OOS on QA-202
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0006',
                ...$guestRoom($qa202, 'Spa Shower Area', $isQa202Oos),
                'category' => MaintenanceCategory::PLUMBING,
                'description' => 'Shower drain clogged causing slow water drainage and pooling during extended use.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::AWAITING_VERIFICATION,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(2)->addHours(2),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(2),
                'started_at' => $now->subDay()->subHours(6),
                'completed_at' => $now->subHours(3),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Cleared buildup using drain auger snake, flushed line with hot water, and verified steady drainage.',
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Ready for Manager/Admin Verify & Close (default D10 moves QA-202 to Cleaning).',
                '_seed_oos_entry_log' => $isQa202Oos,
            ],
            // 7. Damaged ceiling light | High | Completed | Assigned | Non-OOS on QA-203
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0007',
                ...$guestRoom($qa203, 'Main Entry Foyer', false),
                'category' => MaintenanceCategory::ELECTRICAL,
                'description' => 'Damaged ceiling light fixture flickering intermittently above the entry foyer.',
                'priority' => MaintenancePriority::HIGH,
                'status' => MaintenanceRequestStatus::COMPLETED,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(5)->addHour(),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(5),
                'started_at' => $now->subDays(5)->addHours(3),
                'completed_at' => $now->subDays(4)->subHours(4),
                'completed_by' => $secondaryTech->user_id ?? $reporterId,
                'resolution_notes' => 'Replaced defective LED driver and tightened ceiling junction box terminals.',
                'verified_at' => $now->subDays(4),
                'verified_by' => $supervisorId,
                'verification_notes' => 'Tested lighting stability for 45 minutes with zero flickering.',
                'notes' => 'QA seed: Completed electrical repair.',
            ],
            // 8. Furniture repair | Low | Completed | Assigned | Non-OOS on QA-203
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0008',
                ...$guestRoom($qa203, 'Lobby Reading Corner', false),
                'category' => MaintenanceCategory::FURNITURE,
                'description' => 'Furniture repair: dining chair armrest loosened and slight wobble on rear right leg.',
                'priority' => MaintenancePriority::LOW,
                'status' => MaintenanceRequestStatus::COMPLETED,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(8)->addHours(2),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(8),
                'started_at' => $now->subDays(8)->addHours(4),
                'completed_at' => $now->subDays(7)->subHours(2),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Re-glued mortise joint, installed steel corner brace, and replaced worn floor glide pad.',
                'verified_at' => $now->subDays(7),
                'verified_by' => $supervisorId,
                'verification_notes' => 'Chair is level, sturdy, and ready for guest use.',
                'notes' => 'QA seed: Completed carpentry task.',
            ],
            // 9. Plumbing issue resolved | Normal (Medium) | Cancelled | Unassigned | Non-OOS on UAT-102
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0009',
                ...$guestRoom($roomB, '2nd Floor Pantry', false),
                'category' => MaintenanceCategory::PLUMBING,
                'description' => 'Plumbing issue resolved on inspection; minor condensation mistaken for pipe leak behind toilet.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::CANCELLED,
                'assigned_staff_id' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(10),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => "QA seed: Initial report from housekeeping check.\nCancelled: Verified dry during inspection; no plumbing repair required.",
            ],
            // 10. Common Area | Urgent | In Progress | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0010',
                ...$commonArea('Main Lobby'),
                'category' => MaintenanceCategory::ELECTRICAL,
                'description' => 'Main chandelier dimming circuit intermittently flickers above the reception desk.',
                'priority' => MaintenancePriority::URGENT,
                'status' => MaintenanceRequestStatus::IN_PROGRESS,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subHours(3)->addMinutes(20),
                'reported_by' => $reporterId,
                'reported_at' => $now->subHours(3),
                'started_at' => $now->subHour(),
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: High-visibility common area electrical issue.',
            ],
            // 11. Common Area | High | Awaiting Verification | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0011',
                ...$commonArea('Pool Deck'),
                'category' => MaintenanceCategory::PLUMBING,
                'description' => 'Poolside rinse shower mixer valve leaking continuously even when shut off.',
                'priority' => MaintenancePriority::HIGH,
                'status' => MaintenanceRequestStatus::AWAITING_VERIFICATION,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(3)->addHour(),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(3),
                'started_at' => $now->subDays(2)->subHours(5),
                'completed_at' => $now->subDay()->subHours(4),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Replaced worn ceramic cartridge and O-ring seals; pressure-tested valve for zero drips.',
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Common area repair awaiting supervisor sign-off.',
            ],
            // 12. Common Area | Low | Pending | Unassigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0012',
                ...$commonArea('3rd Floor Corridor'),
                'category' => MaintenanceCategory::OTHER,
                'description' => 'Scuff marks and minor drywall chip along east wing corridor wall near the elevator bank.',
                'priority' => MaintenancePriority::LOW,
                'status' => MaintenanceRequestStatus::PENDING,
                'assigned_staff_id' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(4),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Touch-up paint matching ivory corridor coat.',
            ],
            // 13. Common Area | Normal | In Progress | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0013',
                ...$commonArea('Fitness Center'),
                'category' => MaintenanceCategory::AIR_CONDITIONING,
                'description' => 'Secondary split-type AC unit producing low airflow; filters and coils scheduled for service.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::IN_PROGRESS,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(6)->addHours(2),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(6),
                'started_at' => $now->subDays(5)->subHours(3),
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Preventive coil flush in progress after morning gym hours.',
            ],
            // 14. Common Area | Normal | Completed | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0014',
                ...$commonArea('Restaurant Lounge'),
                'category' => MaintenanceCategory::FURNITURE,
                'description' => 'Loose brass foot cap and uneven leveling glide on corner booth dining table.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::COMPLETED,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(12)->addHour(),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(12),
                'started_at' => $now->subDays(12)->addHours(3),
                'completed_at' => $now->subDays(11)->subHours(5),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Secured brass collar with epoxy adhesive and adjusted all four leveling feet.',
                'verified_at' => $now->subDays(11),
                'verified_by' => $supervisorId,
                'verification_notes' => 'Table inspected stable with zero rocking.',
                'notes' => 'QA seed: Completed lounge furniture repair.',
            ],
            // 15. Guest Room | Low | Pending | Unassigned | Non-OOS on UAT-101
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0015',
                ...$guestRoom($roomA, 'Executive Lounge', false),
                'category' => MaintenanceCategory::OTHER,
                'description' => 'Window sheer curtain track glides stiffly when closing the blackout drape panel.',
                'priority' => MaintenancePriority::LOW,
                'status' => MaintenanceRequestStatus::PENDING,
                'assigned_staff_id' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(14),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Older open pending request for date-range filtering QA.',
            ],
            // 16. Common Area | Urgent | Awaiting Verification | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0016',
                ...$commonArea('Roof Deck'),
                'category' => MaintenanceCategory::GENERAL,
                'description' => 'Emergency exit door closer arm detached at the Stairwell B upper landing.',
                'priority' => MaintenancePriority::URGENT,
                'status' => MaintenanceRequestStatus::AWAITING_VERIFICATION,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(16)->addMinutes(45),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(16),
                'started_at' => $now->subDays(16)->addHours(2),
                'completed_at' => $now->subDays(15)->subHours(3),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Re-anchored hydraulic closer bracket with stainless anchors and calibrated latch closing speed.',
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => 'QA seed: Safety closer awaiting final manager inspection sign-off.',
            ],
            // 17. Common Area | High | Completed | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0017',
                ...$commonArea('Banquet Hall'),
                'category' => MaintenanceCategory::AIR_CONDITIONING,
                'description' => 'Wall thermostat sensor reading 4°C off actual ambient hall temperature during events.',
                'priority' => MaintenancePriority::HIGH,
                'status' => MaintenanceRequestStatus::COMPLETED,
                'assigned_staff_id' => $secondaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(21)->addHours(2),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(21),
                'started_at' => $now->subDays(20)->subHours(6),
                'completed_at' => $now->subDays(20)->subHours(2),
                'completed_by' => $reporterId,
                'resolution_notes' => 'Recalibrated NTC sensor against reference thermometer and insulated backing plate.',
                'verified_at' => $now->subDays(20),
                'verified_by' => $supervisorId,
                'verification_notes' => 'Verified hall reading matches handheld probe within 0.3°C.',
                'notes' => 'QA seed: Older completed record for date-range & pagination QA.',
            ],
            // 18. Common Area | Normal | Cancelled | Assigned
            [
                'request_code' => self::REQUEST_CODE_PREFIX.'0018',
                ...$commonArea('Parking Basement'),
                'category' => MaintenanceCategory::GENERAL,
                'description' => 'Duplicate work order logged for basement directional column signage realignment.',
                'priority' => MaintenancePriority::NORMAL,
                'status' => MaintenanceRequestStatus::CANCELLED,
                'assigned_staff_id' => $primaryTech->id,
                'assigned_by' => $supervisorId,
                'assigned_at' => $now->subDays(28)->addHour(),
                'reported_by' => $reporterId,
                'reported_at' => $now->subDays(28),
                'started_at' => null,
                'completed_at' => null,
                'completed_by' => null,
                'resolution_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
                'verification_notes' => null,
                'notes' => "QA seed: Older cancelled record for date-range & pagination QA.\nCancelled: Consolidated under external signage vendor contract.",
            ],
        ];
    }

    private function guardEnvironment(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(
                'MaintenanceSeeder cannot run in the production environment.'
            );
        }

        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            $currentEnvironment = (string) app()->environment();

            throw new RuntimeException(
                "MaintenanceSeeder may only run in local or testing environments (current: {$currentEnvironment})."
            );
        }
    }
}
