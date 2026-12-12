<?php

namespace Tests\Feature\Guests;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GuestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_guest_endpoints(): void
    {
        $guest = Guest::query()->create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'phone' => '+63 912 345 6789',
        ]);

        $this->getJson('/api/guests')->assertUnauthorized();
        $this->postJson('/api/guests', [])->assertUnauthorized();
        $this->getJson("/api/guests/{$guest->id}")->assertUnauthorized();
        $this->patchJson("/api/guests/{$guest->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/guests/{$guest->id}")->assertUnauthorized();

        // Dynamically revoke guests.create from front_desk to confirm DB-driven RBAC
        $frontDesk = User::factory()->create();
        $frontDeskRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $createPerm = Permission::query()->where('name', 'guests.create')->firstOrFail();
        $frontDeskRole->permissions()->detach($createPerm->id);

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/guests')->assertOk();
        $this->postJson('/api/guests', [
            'first_name' => 'Blocked',
            'last_name' => 'Guest',
            'phone' => '+63 917 000 0000',
        ])->assertForbidden();
    }

    public function test_front_desk_can_perform_guest_crud_and_supports_nullable_unique_email(): void
    {
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        // Two walk-in guests with null email are both allowed (D3)
        $walkIn1 = $this->postJson('/api/guests', [
            'first_name' => 'Juan',
            'middle_name' => 'Reyes',
            'last_name' => 'Dela Cruz',
            'email' => null,
            'phone' => '+63 912 987 6543',
            'nationality' => 'Filipino',
        ]);

        $walkIn1->assertCreated()
            ->assertJsonPath('data.full_name', 'Juan Reyes Dela Cruz')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.created_by', $frontDesk->id);

        $walkIn2 = $this->postJson('/api/guests', [
            'first_name' => 'Pedro',
            'last_name' => 'Ramos',
            'email' => '',
            'phone' => '+63 918 222 3333',
        ]);

        $walkIn2->assertCreated()
            ->assertJsonPath('data.email', null);

        // Guest with email
        $withEmail = $this->postJson('/api/guests', [
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => '  MARIA@EMAIL.COM ',
            'phone' => '+63 917 111 2222',
            'address' => 'Makati City',
            'id_type' => 'Passport',
            'id_number' => 'P1234567A',
        ]);

        $withEmail->assertCreated()
            ->assertJsonPath('data.email', 'maria@email.com');

        // Duplicate email rejected
        $this->postJson('/api/guests', [
            'first_name' => 'Duplicate',
            'last_name' => 'Guest',
            'email' => 'maria@email.com',
            'phone' => '+63 917 999 8888',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $guestId = $withEmail->json('data.id');

        // Filtering & pagination
        $this->getJson('/api/guests?has_email=true&search=maria&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $guestId);

        $this->getJson('/api/guests?nationality=Filipino')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $walkIn1->json('data.id'));

        // Show & Update (allowing keeping own email)
        $this->getJson("/api/guests/{$guestId}")
            ->assertOk()
            ->assertJsonPath('data.id_number', 'P1234567A');

        $this->patchJson("/api/guests/{$guestId}", [
            'email' => 'maria@email.com',
            'address' => 'Taguig City',
        ])
            ->assertOk()
            ->assertJsonPath('data.address', 'Taguig City');

        // Soft delete unlinked guest
        $this->deleteJson("/api/guests/{$walkIn2->json('data.id')}")
            ->assertOk();

        $this->assertSoftDeleted('guests', ['id' => $walkIn2->json('data.id')]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Guest::class,
            'subject_id' => $walkIn2->json('data.id'),
            'event' => 'deleted',
            'causer_id' => $frontDesk->id,
        ]);
    }

    public function test_guest_deletion_is_blocked_when_linked_to_reservations_or_payments(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        $primaryGuest = Guest::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => 'ana@email.com',
            'phone' => '+63 917 111 2222',
        ]);

        $companionGuest = Guest::query()->create([
            'first_name' => 'Luis',
            'last_name' => 'Reyes',
            'phone' => '+63 917 111 2223',
        ]);

        $payerGuest = Guest::query()->create([
            'first_name' => 'Corporate',
            'last_name' => 'Payer',
            'phone' => '+63 917 111 2224',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-9001',
            'primary_guest_id' => $primaryGuest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 7000,
        ]);

        $reservation->guests()->attach([
            $primaryGuest->id => ['created_at' => now()],
            $companionGuest->id => ['created_at' => now()],
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-900001',
            'reservation_id' => $reservation->id,
            'guest_id' => $payerGuest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 1000,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => now(),
        ]);

        // Primary guest blocked
        $this->deleteJson("/api/guests/{$primaryGuest->id}")->assertUnprocessable();
        // Companion occupant blocked
        $this->deleteJson("/api/guests/{$companionGuest->id}")->assertUnprocessable();
        // Payment-linked guest blocked
        $this->deleteJson("/api/guests/{$payerGuest->id}")->assertUnprocessable();

        $this->assertNotSoftDeleted('guests', ['id' => $primaryGuest->id]);
        $this->assertNotSoftDeleted('guests', ['id' => $companionGuest->id]);
        $this->assertNotSoftDeleted('guests', ['id' => $payerGuest->id]);
    }
}
