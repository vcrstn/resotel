<?php

namespace Tests\Feature\Inquiries;

use App\Enums\InquiryStatus;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\ReservationInquiry;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\InquirySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class InquirySeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_inquiry_seeder_populates_all_statuses_without_creating_guests_or_reservations(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@resotel.test']);
        $manager = User::factory()->manager()->create(['email' => 'manager@resotel.test']);
        $frontDesk = User::factory()->create(['email' => 'frontdesk@resotel.test']);

        $this->seed(InquirySeeder::class);

        $this->assertSame(18, ReservationInquiry::query()->count());
        $this->assertSame(0, Guest::query()->count());
        $this->assertSame(0, Reservation::query()->count());

        $expectedStatusCounts = [
            InquiryStatus::NEW->value => 5,
            InquiryStatus::CONTACTED->value => 4,
            InquiryStatus::IN_PROGRESS->value => 3,
            InquiryStatus::RESOLVED->value => 4,
            InquiryStatus::REJECTED->value => 2,
        ];

        foreach ($expectedStatusCounts as $status => $expectedCount) {
            $this->assertSame(
                $expectedCount,
                ReservationInquiry::query()->where('status', $status)->count(),
                "Expected {$expectedCount} inquiries with status '{$status}'."
            );
        }

        // All seeded records use the QA prefix and stay distinct from live references
        $this->assertSame(
            18,
            ReservationInquiry::query()->where('reference', 'like', 'INQ-QA-%')->count()
        );

        // Demo handlers are reused properly
        $this->assertTrue(ReservationInquiry::query()->where('handled_by', $admin->id)->exists());
        $this->assertTrue(ReservationInquiry::query()->where('handled_by', $manager->id)->exists());
        $this->assertTrue(ReservationInquiry::query()->where('handled_by', $frontDesk->id)->exists());
    }

    public function test_inquiry_seeder_is_idempotent_and_preserves_existing_inquiries(): void
    {
        $existing = new ReservationInquiry;
        $existing->forceFill([
            'reference' => 'INQ-20261231-UAT01',
            'full_name' => 'Existing UAT Guest',
            'email' => 'uat.guest@example.com',
            'preferred_room_type' => 'Deluxe Room',
            'check_in_date' => Carbon::now('Asia/Manila')->addDays(2)->toDateString(),
            'check_out_date' => Carbon::now('Asia/Manila')->addDays(4)->toDateString(),
            'guests_count' => 2,
            'status' => InquiryStatus::NEW,
            'source' => 'landing_page',
        ])->save();

        $this->seed(InquirySeeder::class);
        $this->assertSame(19, ReservationInquiry::query()->count());

        // Edit a seeded record to verify subsequent runs do not overwrite edits
        $seeded = ReservationInquiry::query()->where('reference', 'INQ-QA-0001')->firstOrFail();
        $seeded->forceFill([
            'status' => InquiryStatus::CONTACTED,
            'internal_notes' => 'Updated during manual QA',
        ])->save();

        $this->seed(InquirySeeder::class);

        $this->assertSame(19, ReservationInquiry::query()->count());
        $this->assertSame('Existing UAT Guest', $existing->fresh()->full_name);
        $this->assertSame(InquiryStatus::CONTACTED, $seeded->fresh()->status);
        $this->assertSame('Updated during manual QA', $seeded->fresh()->internal_notes);
    }

    public function test_inquiry_seeder_rejects_production_and_unsupported_environments(): void
    {
        $originalEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            try {
                app(InquirySeeder::class)->run();
                $this->fail('Expected RuntimeException in production environment.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('production', $e->getMessage());
            }

            $this->app['env'] = 'staging';
            try {
                app(InquirySeeder::class)->run();
                $this->fail('Expected RuntimeException in staging environment.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('staging', $e->getMessage());
            }
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
