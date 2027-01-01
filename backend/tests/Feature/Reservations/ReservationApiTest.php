<?php

namespace Tests\Feature\Reservations;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Requests\Reservations\StoreReservationRequest;
use App\Http\Requests\Reservations\UpdateReservationRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\RoomAvailabilityService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ReservationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @return array{deluxe: RoomType, suite: RoomType, r301: Room, r302: Room, r501: Room, r502: Room}
     */
    private function seedInventory(): array
    {
        $deluxe = RoomType::query()->create([
            'name' => 'Deluxe Room',
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $suite = RoomType::query()->create([
            'name' => 'Executive Suite',
            'base_price' => 6000.00,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $r301 = Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '301',
            'floor' => 3,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $r302 = Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '302',
            'floor' => 3,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $r501 = Room::query()->create([
            'room_type_id' => $suite->id,
            'room_number' => '501',
            'floor' => 5,
            'status' => RoomStatus::AVAILABLE,
        ]);

        // Maintenance room must NOT be counted as reservable inventory
        $r502 = Room::query()->create([
            'room_type_id' => $suite->id,
            'room_number' => '502',
            'floor' => 5,
            'status' => RoomStatus::MAINTENANCE,
        ]);

        return compact('deluxe', 'suite', 'r301', 'r302', 'r501', 'r502');
    }

    private function createGuest(string $first, string $last, ?string $email = null): Guest
    {
        return Guest::query()->create([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'phone' => '+63 917 '.random_int(100, 999).' '.random_int(1000, 9999),
        ]);
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_reservation_endpoints(): void
    {
        $this->getJson('/api/reservations')->assertUnauthorized();
        $this->getJson('/api/reservations/availability?check_in_date=2026-12-20&check_out_date=2026-12-22')->assertUnauthorized();
        $this->postJson('/api/reservations', [])->assertUnauthorized();

        $frontDesk = User::factory()->create();
        $role = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $cancelPerm = Permission::query()->where('name', 'reservations.cancel')->firstOrFail();
        $role->permissions()->detach($cancelPerm->id);

        $inv = $this->seedInventory();
        $guest = $this->createGuest('Maria', 'Santos', 'maria@email.com');

        Sanctum::actingAs($frontDesk);

        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])->assertCreated();

        // Cancel denied because reservations.cancel was detached in DB
        $this->postJson("/api/reservations/{$created->json('data.id')}/cancel", [
            'cancellation_reason' => 'Guest request',
        ])->assertForbidden();
    }

    public function test_can_create_multi_room_multi_guest_reservation_with_totals_and_primary_guest(): void
    {
        $frontDesk = User::factory()->create();
        $inv = $this->seedInventory();
        $primary = $this->createGuest('Maria', 'Santos', 'maria@email.com');
        $companion1 = $this->createGuest('Jose', 'Santos');
        $companion2 = $this->createGuest('Clara', 'Santos');

        Sanctum::actingAs($frontDesk);

        $response = $this->postJson('/api/reservations', [
            'primary_guest_id' => $primary->id,
            'guest_ids' => [$companion1->id, $companion2->id],
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-23', // 3 nights
            'guests_count' => 4,
            'preferred_payment_method' => PaymentMethod::CARD->value,
            'special_requests' => 'High floor if possible',
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'quantity' => 2], // 2 * 3500 * 3 = 21,000
                ['room_type_id' => $inv['suite']->id, 'room_id' => $inv['r501']->id], // 1 * 6000 * 3 = 18,000
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.reservation_code', 'RSV-2026-0001')
            ->assertJsonPath('data.primary_guest_id', $primary->id)
            ->assertJsonPath('data.nights', 3)
            ->assertJsonPath('data.rooms_count', 3)
            ->assertJsonPath('data.guests_count', 4)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.total_amount', 39000)
            ->assertJsonCount(3, 'data.guests')
            ->assertJsonCount(3, 'data.reservation_rooms');

        $reservationId = $response->json('data.id');

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Reservation::class,
            'subject_id' => $reservationId,
            'event' => 'created',
            'causer_id' => $frontDesk->id,
        ]);

        // Verify listing filters
        $this->getJson("/api/reservations?status=confirmed&primary_guest_id={$primary->id}&search=RSV-2026-0001")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reservationId);
    }

    public function test_date_validation_and_occupancy_capacity_validation(): void
    {
        $frontDesk = User::factory()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Juan', 'Dela Cruz', 'juan@email.com');

        Sanctum::actingAs($frontDesk);

        // Check-out equal to or before check-in rejected
        $this->getJson('/api/reservations/availability?check_in_date=2026-12-22&check_out_date=2026-12-22')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_out_date']);

        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-24',
            'guests_count' => 1,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_out_date']);

        // Guests count exceeds combined max_occupancy (Deluxe max_occupancy = 2)
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-27',
            'guests_count' => 3,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guests_count']);
    }

    public function test_date_based_availability_prevents_overlap_allows_back_to_back_and_does_not_rely_only_on_room_status(): void
    {
        $frontDesk = User::factory()->create();
        $inv = $this->seedInventory();
        $guestA = $this->createGuest('Guest', 'Alpha', 'alpha@email.com');
        $guestB = $this->createGuest('Guest', 'Beta', 'beta@email.com');

        // Mark r301 currently OCCUPIED (e.g. a stay ending Dec 14) to verify it IS bookable for future Dec 20-23
        $inv['r301']->update(['status' => RoomStatus::OCCUPIED]);

        Sanctum::actingAs($frontDesk);

        // Availability for Dec 20-23:
        // Deluxe has 2 reservable rooms (301 occupied today + 302 available today); Suite has 1 (501 available; 502 maintenance excluded)
        $availBefore = $this->getJson('/api/reservations/availability?check_in_date=2026-12-20&check_out_date=2026-12-23')
            ->assertOk();

        $typesBefore = collect($availBefore->json('data.room_types'))->keyBy('room_type.name');
        $this->assertSame(2, $typesBefore['Deluxe Room']['available_rooms_count']);
        $this->assertSame(1, $typesBefore['Executive Suite']['available_rooms_count']);

        // Book r302 specifically for Dec 20-23 (even though r302.status stays 'available'!)
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestA->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-23',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'room_id' => $inv['r302']->id],
            ],
        ])->assertCreated();

        // Overlapping booking on the SAME physical room r302 (Dec 22-24) MUST be rejected
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestB->id,
            'check_in_date' => '2026-12-22',
            'check_out_date' => '2026-12-24',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'room_id' => $inv['r302']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms.0.room_id']);

        // Back-to-back booking on r302 starting on Dec 23 (same day as previous check-out) MUST succeed
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestB->id,
            'check_in_date' => '2026-12-23',
            'check_out_date' => '2026-12-25',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'room_id' => $inv['r302']->id],
            ],
        ])->assertCreated();

        // Now Deluxe has 1 remaining room for Dec 20-23; requesting 2 Deluxe rooms MUST fail (overbooking guard)
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestB->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-23',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'quantity' => 2],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms']);

        // Competing bookings for the last single Executive Suite (r501): first wins, second is rejected
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestA->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['suite']->id],
            ],
        ])->assertCreated();

        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestB->id,
            'check_in_date' => '2026-12-21',
            'check_out_date' => '2026-12-23',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['suite']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms']);
    }

    public function test_cancelled_reservation_releases_inventory_for_new_bookings(): void
    {
        $manager = User::factory()->manager()->create();
        $inv = $this->seedInventory();
        $guestA = $this->createGuest('Carlo', 'Mendoza', 'carlo@email.com');
        $guestB = $this->createGuest('Elena', 'Villanueva', 'elena@email.com');

        Sanctum::actingAs($manager);

        // Book the only reservable Executive Suite (r501)
        $firstBooking = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestA->id,
            'check_in_date' => '2026-12-26',
            'check_out_date' => '2026-12-28',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['suite']->id, 'room_id' => $inv['r501']->id],
            ],
        ])->assertCreated();

        $reservationId = $firstBooking->json('data.id');

        // Confirm availability is now 0 for Executive Suite
        $availZero = $this->getJson("/api/reservations/availability?check_in_date=2026-12-26&check_out_date=2026-12-28&room_type_id={$inv['suite']->id}")
            ->assertOk();
        $this->assertSame(0, $availZero->json('data.room_types.0.available_rooms_count'));

        // Cancel the reservation
        $this->postJson("/api/reservations/{$reservationId}/cancel", [
            'cancellation_reason' => 'Guest changed travel plans',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', $manager->id)
            ->assertJsonPath('data.cancellation_reason', 'Guest changed travel plans')
            ->assertJsonPath('data.reservation_rooms.0.status', ReservationRoomStatus::CANCELLED->value);

        // Double cancellation rejected
        $this->postJson("/api/reservations/{$reservationId}/cancel")->assertUnprocessable();

        // Editing a cancelled reservation rejected
        $this->patchJson("/api/reservations/{$reservationId}", ['special_requests' => 'Too late'])
            ->assertUnprocessable();

        // Inventory is immediately available again and can be rebooked
        $availRestored = $this->getJson("/api/reservations/availability?check_in_date=2026-12-26&check_out_date=2026-12-28&room_type_id={$inv['suite']->id}")
            ->assertOk();
        $this->assertSame(1, $availRestored->json('data.room_types.0.available_rooms_count'));

        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guestB->id,
            'check_in_date' => '2026-12-26',
            'check_out_date' => '2026-12-28',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['suite']->id, 'room_id' => $inv['r501']->id],
            ],
        ])->assertCreated();
    }

    public function test_rate_per_night_snapshot_is_preserved_when_room_type_price_changes_and_stay_is_updated(): void
    {
        $manager = User::factory()->manager()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Sofia', 'Lim', 'sofia@email.com');

        Sanctum::actingAs($manager);

        // Create 2-night Deluxe booking at base_price 3500 -> total 7000
        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-15',
            'check_out_date' => '2026-12-17',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])->assertCreated();

        $reservationId = $created->json('data.id');
        $this->assertSame(3500, $created->json('data.reservation_rooms.0.rate_per_night'));
        $this->assertSame(7000, $created->json('data.total_amount'));

        // Later, room type rate increases from 3500 to 5000
        $inv['deluxe']->update(['base_price' => 5000.00]);

        // Extend stay from 2 nights to 4 nights -> rate snapshot MUST stay 3500 (4 * 3500 = 14000, NOT 20000)
        $updated = $this->patchJson("/api/reservations/{$reservationId}", [
            'check_out_date' => '2026-12-19',
            'special_requests' => 'Extended by 2 nights',
        ]);

        $updated->assertOk()
            ->assertJsonPath('data.nights', 4)
            ->assertJsonPath('data.reservation_rooms.0.rate_per_night', 3500)
            ->assertJsonPath('data.reservation_rooms.0.subtotal', 14000)
            ->assertJsonPath('data.total_amount', 14000)
            ->assertJsonPath('data.status', ReservationStatus::CONFIRMED->value);

        // Updating rooms payload while keeping existing reservation_room id preserves its 3500 snapshot;
        // adding a second Deluxe room uses the new base_price 5000 -> (3500 + 5000) * 4 = 34000
        $existingRoomLineId = $updated->json('data.reservation_rooms.0.id');
        $withAddedRoom = $this->patchJson("/api/reservations/{$reservationId}", [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id],
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ]);

        $withAddedRoom->assertOk()
            ->assertJsonPath('data.rooms_count', 2)
            ->assertJsonPath('data.reservation_rooms.0.rate_per_night', 3500)
            ->assertJsonPath('data.reservation_rooms.1.rate_per_night', 5000)
            ->assertJsonPath('data.total_amount', 34000);
    }

    public function test_arbitrary_rate_per_night_overrides_are_rejected_on_create_and_update(): void
    {
        $admin = User::factory()->admin()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Rafael', 'Aquino', 'rafael@email.com');

        Sanctum::actingAs($admin);

        // Create with client-supplied rate_per_night MUST be rejected (422)
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'rate_per_night' => 100.00],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms.0.rate_per_night']);

        // Valid creation derives rate from RoomType.base_price (3500)
        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])->assertCreated();

        $reservationId = $created->json('data.id');
        $roomLineId = $created->json('data.reservation_rooms.0.id');

        // Update with client-supplied rate_per_night MUST be rejected (422)
        $this->patchJson("/api/reservations/{$reservationId}", [
            'rooms' => [
                ['id' => $roomLineId, 'room_type_id' => $inv['deluxe']->id, 'rate_per_night' => 500.00],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms.0.rate_per_night']);
    }

    public function test_index_returns_global_summary_counts_across_pagination_and_filters(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Empty database returns zeroed summary counts
        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', [
                'total' => 0,
                'pending' => 0,
                'confirmed' => 0,
                'checked_in' => 0,
                'checked_out' => 0,
                'cancelled' => 0,
                'no_show' => 0,
            ]);

        $guest = $this->createGuest('Elena', 'Santos', 'elena-summary@email.com');

        $statuses = [
            ReservationStatus::PENDING,
            ReservationStatus::CONFIRMED,
            ReservationStatus::CONFIRMED,
            ReservationStatus::CHECKED_IN,
            ReservationStatus::CHECKED_OUT,
            ReservationStatus::CANCELLED,
            ReservationStatus::NO_SHOW,
        ];

        foreach ($statuses as $idx => $status) {
            Reservation::query()->create([
                'reservation_code' => sprintf('RSV-2026-7%03d', $idx + 1),
                'primary_guest_id' => $guest->id,
                'check_in_date' => sprintf('2026-12-%02d', 10 + $idx),
                'check_out_date' => sprintf('2026-12-%02d', 12 + $idx),
                'guests_count' => 2,
                'status' => $status,
                'payment_status' => PaymentStatus::UNPAID,
                'total_amount' => 7000,
            ]);
        }

        $expectedSummary = [
            'total' => 7,
            'pending' => 1,
            'confirmed' => 2,
            'checked_in' => 1,
            'checked_out' => 1,
            'cancelled' => 1,
            'no_show' => 1,
        ];

        // Filtered by status=confirmed with per_page=1&page=2 -> summary remains global
        $response = $this->getJson('/api/reservations?status=confirmed&payment_status=unpaid&per_page=1&page=2');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('summary', $expectedSummary);

        // Search filter that matches 0 rows still returns global summary
        $this->getJson('/api/reservations?search=NONEXISTENT-9999')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', $expectedSummary);
    }

    public function test_reservation_update_prevents_grandfathered_rate_cloning_and_applies_current_price_to_new_rooms(): void
    {
        $manager = User::factory()->manager()->create();
        $inv = $this->seedInventory();

        // Add a third Deluxe room so up to 3 Deluxe rooms are available for testing
        Room::query()->create([
            'room_type_id' => $inv['deluxe']->id,
            'room_number' => '303',
            'floor' => 3,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $guest = $this->createGuest('Mateo', 'Reyes', 'mateo.rate@email.com');

        Sanctum::actingAs($manager);

        // Book 1 Deluxe room for 2 nights at original base_price = 3,500 -> total 7,000
        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])->assertCreated();

        $reservationId = (int) $created->json('data.id');
        $existingRoomLineId = (int) $created->json('data.reservation_rooms.0.id');

        // Increase Deluxe Room base_price from 3,500 to 5,000
        $inv['deluxe']->update(['base_price' => 5000.00]);

        $reservationRoomsBefore = ReservationRoom::query()->where('reservation_id', $reservationId)->count();
        $logsBefore = ActivityLog::query()->count();

        // 1) Submitting existing reservation-room id with quantity > 1 MUST be rejected (422) with zero mutations
        $this->patchJson("/api/reservations/{$reservationId}", [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id, 'quantity' => 2],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms.0.quantity']);

        $this->assertSame($reservationRoomsBefore, ReservationRoom::query()->where('reservation_id', $reservationId)->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertEquals(7000.00, (float) Reservation::query()->findOrFail($reservationId)->total_amount);

        // 2) Reusing the same existing reservation-room id across repeated room lines MUST be rejected (422) with zero mutations
        $this->patchJson("/api/reservations/{$reservationId}", [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id],
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rooms.1.id']);

        $this->assertSame($reservationRoomsBefore, ReservationRoom::query()->where('reservation_id', $reservationId)->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertEquals(7000.00, (float) Reservation::query()->findOrFail($reservationId)->total_amount);

        // 3) Controller-level defense-in-depth (if validated payload somehow contains duplicate id or id + quantity > 1)
        $reservationModel = Reservation::query()->findOrFail($reservationId);
        $controller = app(ReservationController::class);

        $bypassRequest = new class extends UpdateReservationRequest
        {
            /** @var array<string, mixed> */
            public array $forcedPayload = [];

            public function validated($key = null, $default = null): array
            {
                return $this->forcedPayload;
            }
        };
        $bypassRequest->setUserResolver(static fn () => $manager);
        $bypassRequest->forcedPayload = [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id, 'quantity' => 2],
            ],
        ];

        try {
            $controller->update($bypassRequest, $reservationModel);
            $this->fail('Expected controller defense-in-depth to reject existing room id with quantity > 1.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rooms.0.quantity', $e->errors());
        }

        $bypassRequest->forcedPayload = [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id],
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id],
            ],
        ];

        try {
            $controller->update($bypassRequest, $reservationModel);
            $this->fail('Expected controller defense-in-depth to reject duplicate existing room id.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rooms.1.id', $e->errors());
        }

        $this->assertSame($reservationRoomsBefore, ReservationRoom::query()->where('reservation_id', $reservationId)->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());

        // 4) Legitimate update: retain existing room (keeps 3,500) + add 2 new rooms (both receive current 5,000)
        // Total for 2 nights = (3,500 + 5,000 + 5,000) * 2 = 27,000
        $legitUpdate = $this->patchJson("/api/reservations/{$reservationId}", [
            'rooms' => [
                ['id' => $existingRoomLineId, 'room_type_id' => $inv['deluxe']->id, 'quantity' => 1],
                ['id' => null, 'room_type_id' => $inv['deluxe']->id],
                ['id' => null, 'room_type_id' => $inv['deluxe']->id],
            ],
        ]);

        $legitUpdate->assertOk()
            ->assertJsonPath('data.rooms_count', 3)
            ->assertJsonPath('data.reservation_rooms.0.rate_per_night', 3500)
            ->assertJsonPath('data.reservation_rooms.1.rate_per_night', 5000)
            ->assertJsonPath('data.reservation_rooms.2.rate_per_night', 5000)
            ->assertJsonPath('data.total_amount', 27000);
    }

    public function test_malformed_reservation_and_front_desk_date_and_query_filters_return_422_instead_of_500(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/reservations?search[]=bad&check_in_from=not-a-date&check_in_to=2026-13-45')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'check_in_from', 'check_in_to']);

        $this->getJson('/api/front-desk/arrivals?date=not-a-date&search[]=bad')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date', 'search']);

        $this->getJson('/api/front-desk/departures?date=2026-99-99&status[]=checked_in')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date', 'status']);
    }

    public function test_reservation_code_generator_retries_on_collision_handles_exhaustion_and_preserves_format(): void
    {
        $manager = User::factory()->manager()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Lucas', 'Torres', 'lucas.code@email.com');

        // Seed RSV-2026-0001 and a non-numeric legacy code RSV-2026-CUSTOM
        Reservation::query()->create([
            'reservation_code' => 'RSV-2026-0001',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-10-01',
            'check_out_date' => '2026-10-02',
            'guests_count' => 1,
            'status' => ReservationStatus::CANCELLED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 3500,
        ]);
        Reservation::query()->create([
            'reservation_code' => 'RSV-2026-CUSTOM',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-10-03',
            'check_out_date' => '2026-10-04',
            'guests_count' => 1,
            'status' => ReservationStatus::CANCELLED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 3500,
        ]);

        $buildStoreRequest = static function (array $payload) use ($manager): StoreReservationRequest {
            $req = StoreReservationRequest::create('/api/reservations', 'POST', $payload);
            $req->setUserResolver(static fn () => $manager);
            $req->setContainer(app());
            $req->setRedirector(app('redirect'));
            $req->validateResolved();

            return $req;
        };

        // 1) Colliding on attempt 1 recovers via savepoint retry to RSV-2026-0002
        $retryingController = new class(app(RoomAvailabilityService::class), app(PaymentService::class)) extends ReservationController
        {
            public int $attempts = 0;

            protected function generateNextReservationCode(int $year, int $minSequence = 0): string
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    return "RSV-{$year}-0001";
                }

                return parent::generateNextReservationCode($year, $minSequence);
            }
        };

        $resp = $retryingController->store($buildStoreRequest([
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'rooms' => [['room_type_id' => $inv['deluxe']->id]],
        ]));

        $this->assertSame(201, $resp->getStatusCode());
        $this->assertSame(2, $retryingController->attempts);
        $this->assertSame('RSV-2026-0002', $resp->getData(true)['data']['reservation_code']);

        // 2) Persistent collision exhausts retries and rolls back atomically
        $exhaustingController = new class(app(RoomAvailabilityService::class), app(PaymentService::class)) extends ReservationController
        {
            public int $attempts = 0;

            protected function generateNextReservationCode(int $year, int $minSequence = 0): string
            {
                $this->attempts++;

                return "RSV-{$year}-0001";
            }
        };

        $reservationsBefore = Reservation::query()->count();
        try {
            $exhaustingController->store($buildStoreRequest([
                'primary_guest_id' => $guest->id,
                'check_in_date' => '2026-12-23',
                'check_out_date' => '2026-12-25',
                'guests_count' => 1,
                'rooms' => [['room_type_id' => $inv['deluxe']->id]],
            ]));
            $this->fail('Expected RuntimeException on reservation_code retry exhaustion.');
        } catch (RuntimeException $e) {
            $this->assertSame(10, $exhaustingController->attempts);
            $this->assertInstanceOf(QueryException::class, $e->getPrevious());
        }

        $this->assertSame($reservationsBefore, Reservation::query()->count());
    }

    public function test_reservation_update_locks_and_verifies_reassigned_guests_and_blocks_archived_guests_or_subsequent_deletion(): void
    {
        $manager = User::factory()->manager()->create();
        $inv = $this->seedInventory();
        $originalPrimary = $this->createGuest('Original', 'Primary', 'orig.primary@email.com');
        $newPrimary = $this->createGuest('New', 'Primary', 'new.primary@email.com');
        $newCompanion = $this->createGuest('New', 'Companion', 'new.companion@email.com');
        $archivedGuest = $this->createGuest('Archived', 'Guest', 'archived.guest@email.com');

        Sanctum::actingAs($manager);

        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $originalPrimary->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id],
            ],
        ])->assertCreated();

        $reservationId = (int) $created->json('data.id');

        // 1) Legitimate guest reassignment succeeds and prevents subsequent guest deletion
        $this->patchJson("/api/reservations/{$reservationId}", [
            'primary_guest_id' => $newPrimary->id,
            'guest_ids' => [$newCompanion->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.primary_guest_id', $newPrimary->id);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/guests/{$newPrimary->id}")->assertUnprocessable();
        $this->deleteJson("/api/guests/{$newCompanion->id}")->assertUnprocessable();

        // 2) Simulating a guest soft-deleted concurrently after FormRequest validation (direct controller call)
        // MUST fail inside the locked transaction with zero mutation to reservation or ActivityLog
        $archivedGuest->delete();
        $reservationModel = Reservation::query()->findOrFail($reservationId);
        $logsBefore = ActivityLog::query()->count();

        $bypassRequest = new class extends UpdateReservationRequest
        {
            /** @var array<string, mixed> */
            public array $forcedPayload = [];

            public function validated($key = null, $default = null): array
            {
                return $this->forcedPayload;
            }
        };
        $bypassRequest->setUserResolver(static fn () => $manager);
        $bypassRequest->forcedPayload = [
            'primary_guest_id' => $archivedGuest->id,
        ];

        try {
            app(ReservationController::class)->update($bypassRequest, $reservationModel);
            $this->fail('Expected ValidationException when reassigning to a soft-deleted primary guest.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('primary_guest_id', $e->errors());
        }

        // Same check when companion guest_ids contains a concurrently soft-deleted guest
        $bypassRequest->forcedPayload = [
            'guest_ids' => [$newPrimary->id, $archivedGuest->id],
        ];

        try {
            app(ReservationController::class)->update($bypassRequest, $reservationModel);
            $this->fail('Expected ValidationException when reassigning to a soft-deleted companion guest.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('guest_ids', $e->errors());
        }

        $this->assertSame($newPrimary->id, $reservationModel->fresh()->primary_guest_id);
        $this->assertSame($logsBefore, ActivityLog::query()->count());
    }

    public function test_preferred_payment_method_never_creates_payment_records_and_keeps_new_reservation_unpaid(): void
    {
        $frontDesk = User::factory()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Isabel', 'Cruz', 'isabel.cruz@email.com');

        Sanctum::actingAs($frontDesk);

        foreach ([PaymentMethod::CASH, PaymentMethod::CARD, PaymentMethod::ONLINE] as $index => $method) {
            $checkInDay = 10 + ($index * 3);
            $checkOutDay = $checkInDay + 2;

            $response = $this->postJson('/api/reservations', [
                'primary_guest_id' => $guest->id,
                'check_in_date' => sprintf('2026-11-%02d', $checkInDay),
                'check_out_date' => sprintf('2026-11-%02d', $checkOutDay),
                'guests_count' => 2,
                'preferred_payment_method' => $method->value,
                'rooms' => [
                    ['room_type_id' => $inv['deluxe']->id, 'quantity' => 1],
                ],
            ]);

            $response->assertCreated()
                ->assertJsonPath('data.preferred_payment_method', $method->value)
                ->assertJsonPath('data.preferred_payment_method_label', $method->label())
                ->assertJsonPath('data.payment_status', PaymentStatus::UNPAID->value)
                ->assertJsonPath('data.payment_status_label', PaymentStatus::UNPAID->label())
                ->assertJsonPath('data.nights', 2)
                ->assertJsonPath('data.total_amount', 7000);

            $reservationId = (int) $response->json('data.id');
            $this->assertDatabaseMissing('payments', ['reservation_id' => $reservationId]);
        }

        // Frontend cannot arbitrarily assign payment_status during reservation creation
        $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-29',
            'check_out_date' => '2026-12-31',
            'guests_count' => 1,
            'preferred_payment_method' => PaymentMethod::CASH->value,
            'payment_status' => PaymentStatus::PAID->value,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'quantity' => 1],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_status']);
    }

    public function test_reservation_totals_scale_with_quantity_reject_invalid_quantities_and_transition_payment_status_only_via_payments_module(): void
    {
        $frontDesk = User::factory()->create();
        $inv = $this->seedInventory();
        $guest = $this->createGuest('Gabriel', 'Ramos', 'gabriel.ramos@email.com');

        Sanctum::actingAs($frontDesk);

        // Zero and negative quantities are rejected
        foreach ([0, -1] as $badQuantity) {
            $this->postJson('/api/reservations', [
                'primary_guest_id' => $guest->id,
                'check_in_date' => '2026-12-29',
                'check_out_date' => '2026-12-31',
                'guests_count' => 1,
                'rooms' => [
                    ['room_type_id' => $inv['deluxe']->id, 'quantity' => $badQuantity],
                ],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['rooms.0.quantity']);
        }

        // Quantity 2 at ₱3,500/night for 2 nights (Dec 29-31, 2026) = ₱14,000, remains Unpaid
        $created = $this->postJson('/api/reservations', [
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-29',
            'check_out_date' => '2026-12-31',
            'guests_count' => 2,
            'preferred_payment_method' => PaymentMethod::ONLINE->value,
            'rooms' => [
                ['room_type_id' => $inv['deluxe']->id, 'quantity' => 2],
            ],
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.nights', 2)
            ->assertJsonPath('data.rooms_count', 2)
            ->assertJsonPath('data.total_amount', 14000)
            ->assertJsonPath('data.payment_status', PaymentStatus::UNPAID->value);

        $reservationId = (int) $created->json('data.id');
        $this->assertDatabaseMissing('payments', ['reservation_id' => $reservationId]);

        // Recording a partial payment via Payments module transitions status to Partial
        $this->postJson("/api/reservations/{$reservationId}/payments", [
            'amount' => 7000,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'GCASH-2026-99001',
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.outstanding_balance', 7000);

        // Recording the remaining balance transitions status to Paid
        $this->postJson("/api/reservations/{$reservationId}/payments", [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('summary.outstanding_balance', 0);
    }
}
