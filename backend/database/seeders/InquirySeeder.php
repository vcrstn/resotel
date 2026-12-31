<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\UserRole;
use App\Models\ReservationInquiry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InquirySeeder extends Seeder
{
    /**
     * Environments permitted to seed local/UAT inquiry QA records.
     *
     * @var list<string>
     */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    /**
     * Distinct QA reference prefix so seeded records never collide with live
     * `INQ-YYYYMMDD-XXXXX` submissions and are clearly identifiable during QA.
     */
    public const REFERENCE_PREFIX = 'INQ-QA-';

    /**
     * Seed 18 realistic, idempotent reservation inquiry records covering all 5 statuses.
     * Never modifies existing inquiries, UAT records, Guests, or Reservations.
     */
    public function run(): void
    {
        $this->guardEnvironment();

        DB::transaction(function (): void {
            $now = CarbonImmutable::now('Asia/Manila');

            $frontDesk = $this->resolveHandler('frontdesk@resotel.test', UserRole::FRONT_DESK);
            $manager = $this->resolveHandler('manager@resotel.test', UserRole::MANAGER);
            $admin = $this->resolveHandler('admin@resotel.test', UserRole::ADMIN);

            $records = $this->buildInquiryDefinitions($now, $frontDesk?->id, $manager?->id, $admin?->id);

            $createdCount = 0;
            $skippedCount = 0;

            foreach ($records as $record) {
                if (ReservationInquiry::query()->where('reference', $record['reference'])->exists()) {
                    $skippedCount++;

                    continue;
                }

                $inquiry = new ReservationInquiry;
                $inquiry->forceFill($record);
                $inquiry->save();
                $createdCount++;
            }

            $this->command?->info(
                "InquirySeeder complete: {$createdCount} created, {$skippedCount} skipped (already existed)."
            );
        });
    }

    private function resolveHandler(string $preferredDemoEmail, UserRole $fallbackRole): ?User
    {
        return User::query()->where('email', $preferredDemoEmail)->first()
            ?? User::query()->where('role', $fallbackRole->value)->orderBy('id')->first();
    }

    /**
     * Build 18 diverse QA inquiries:
     * - new: 5
     * - contacted: 4
     * - in_progress: 3
     * - resolved: 4
     * - rejected: 2
     *
     * @return list<array<string, mixed>>
     */
    private function buildInquiryDefinitions(
        CarbonImmutable $now,
        ?int $frontDeskId,
        ?int $managerId,
        ?int $adminId,
    ): array {
        $day = static fn (int $offset): string => $now->addDays($offset)->toDateString();

        return [
            // --- NEW (5) ---
            [
                'reference' => self::REFERENCE_PREFIX.'0001',
                'full_name' => 'Sofia Mendoza',
                'email' => 'sofia.mendoza@example.com',
                'contact_number' => '+63 917 420 1101',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(4),
                'check_out_date' => $day(7),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Celebrating our anniversary — hoping for a quiet high-floor suite with late check-out if available.',
                'status' => InquiryStatus::NEW,
                'internal_notes' => null,
                'handled_by' => null,
                'handled_at' => null,
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subHours(2),
                'updated_at' => $now->subHours(2),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0002',
                'full_name' => 'Liam Villanueva',
                'email' => 'liam.villanueva@example.com',
                'contact_number' => '+63 918 551 2202',
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(6),
                'check_out_date' => $day(8),
                'guests_count' => 1,
                'guests_label' => '1 Guest',
                'special_requests' => 'Arriving around 10:30 PM from Davao International Airport. Requesting confirmation of 24/7 front desk check-in.',
                'status' => InquiryStatus::NEW,
                'internal_notes' => null,
                'handled_by' => null,
                'handled_at' => null,
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subHours(5),
                'updated_at' => $now->subHours(5),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0003',
                'full_name' => 'Aiko Takahashi',
                'email' => 'aiko.takahashi@example.jp',
                'contact_number' => '+81 90 1234 5678',
                'preferred_room_type' => 'Presidential Suite',
                'check_in_date' => $day(14),
                'check_out_date' => $day(18),
                'guests_count' => 4,
                'guests_label' => '4 Guests',
                'special_requests' => 'Do you offer private airport limousine pickup for Presidential Suite guests?',
                'status' => InquiryStatus::NEW,
                'internal_notes' => null,
                'handled_by' => null,
                'handled_at' => null,
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subHours(9),
                'updated_at' => $now->subHours(9),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0004',
                'full_name' => 'Gabriel Bautista',
                'email' => 'gabriel.bautista@example.com',
                'contact_number' => null,
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(9),
                'check_out_date' => $day(11),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => null,
                'status' => InquiryStatus::NEW,
                'internal_notes' => null,
                'handled_by' => null,
                'handled_at' => null,
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDay()->addHours(3),
                'updated_at' => $now->subDay()->addHours(3),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0005',
                'full_name' => 'Camille Soriano',
                'email' => 'camille.soriano@example.com',
                'contact_number' => '+63 920 882 3305',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(21),
                'check_out_date' => $day(25),
                'guests_count' => 3,
                'guests_label' => '3 Guests',
                'special_requests' => 'Traveling with a toddler. Can you provide a crib and extra pillows?',
                'status' => InquiryStatus::NEW,
                'internal_notes' => null,
                'handled_by' => null,
                'handled_at' => null,
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(2),
                'updated_at' => $now->subDays(2),
            ],

            // --- CONTACTED (4) ---
            [
                'reference' => self::REFERENCE_PREFIX.'0006',
                'full_name' => 'Miguel Tan',
                'email' => 'miguel.tan@example.com',
                'contact_number' => '+63 917 610 4406',
                'preferred_room_type' => 'Presidential Suite',
                'check_in_date' => $day(10),
                'check_out_date' => $day(13),
                'guests_count' => 4,
                'guests_label' => '4 Guests',
                'special_requests' => 'Requesting an executive corporate quote with breakfast included for all 4 guests.',
                'status' => InquiryStatus::CONTACTED,
                'internal_notes' => 'Emailed corporate rate sheet (PHP 16,500/night) and breakfast add-on options. Awaiting guest reply.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subHours(6),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(3),
                'updated_at' => $now->subHours(6),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0007',
                'full_name' => 'Hannah Reyes',
                'email' => 'hannah.reyes@example.com',
                'contact_number' => '+63 919 332 5507',
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(12),
                'check_out_date' => $day(14),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Is early check-in around 11:00 AM possible?',
                'status' => InquiryStatus::CONTACTED,
                'internal_notes' => 'Called guest and explained early check-in depends on morning housekeeping readiness.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subDay(),
                'source' => 'phone',
                'ip_address' => null,
                'created_at' => $now->subDays(4),
                'updated_at' => $now->subDay(),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0008',
                'full_name' => 'David Ong',
                'email' => 'david.ong@example.com',
                'contact_number' => '+63 917 905 6608',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(18),
                'check_out_date' => $day(22),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Need fast Wi-Fi and a quiet workspace for remote video calls.',
                'status' => InquiryStatus::CONTACTED,
                'internal_notes' => 'Confirmed suite lounge desk setup and complimentary fiber Wi-Fi via email.',
                'handled_by' => $managerId,
                'handled_at' => $now->subDays(2)->addHours(4),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(5),
                'updated_at' => $now->subDays(2)->addHours(4),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0009',
                'full_name' => 'Isabella Cruz',
                'email' => 'isabella.cruz@example.com',
                'contact_number' => '+63 922 714 7709',
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(16),
                'check_out_date' => $day(17),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Quick weekend staycation; asking about pool hours and spa booking.',
                'status' => InquiryStatus::CONTACTED,
                'internal_notes' => 'Sent pool schedule (6 AM–10 PM) and spa menu PDF. Follow up in 2 days.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subDays(3)->addHours(2),
                'source' => 'email',
                'ip_address' => null,
                'created_at' => $now->subDays(6),
                'updated_at' => $now->subDays(3)->addHours(2),
            ],

            // --- IN PROGRESS (3) ---
            [
                'reference' => self::REFERENCE_PREFIX.'0010',
                'full_name' => 'Rafael Lim',
                'email' => 'rafael.lim@example.com',
                'contact_number' => '+63 917 228 8810',
                'preferred_room_type' => 'Presidential Suite',
                'check_in_date' => $day(20),
                'check_out_date' => $day(24),
                'guests_count' => 6,
                'guests_label' => '6 Guests',
                'special_requests' => 'Small family reunion — may also need an adjoining Deluxe Room for grandparents.',
                'status' => InquiryStatus::IN_PROGRESS,
                'internal_notes' => 'Checking adjacent room block availability and preparing combined package quote for manager review.',
                'handled_by' => $managerId,
                'handled_at' => $now->subHours(4),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(7),
                'updated_at' => $now->subHours(4),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0011',
                'full_name' => 'Patricia Aquino',
                'email' => 'patricia.aquino@example.com',
                'contact_number' => '+63 915 449 9911',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(26),
                'check_out_date' => $day(29),
                'guests_count' => 3,
                'guests_label' => '3 Guests',
                'special_requests' => 'Vegetarian breakfast options requested for the duration of stay.',
                'status' => InquiryStatus::IN_PROGRESS,
                'internal_notes' => 'Coordinating with kitchen supervisor on custom vegetarian menu; will confirm rates tomorrow.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subDay()->subHours(2),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(8),
                'updated_at' => $now->subDay()->subHours(2),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0012',
                'full_name' => 'Marcus Fernandez',
                'email' => 'marcus.fernandez@example.com',
                'contact_number' => '+63 928 770 1012',
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(30),
                'check_out_date' => $day(35),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Inquiring about long-stay discount for 5 nights.',
                'status' => InquiryStatus::IN_PROGRESS,
                'internal_notes' => 'Escalated to Hotel Manager for approval of 10% extended-stay discount.',
                'handled_by' => $managerId,
                'handled_at' => $now->subDays(2),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(10),
                'updated_at' => $now->subDays(2),
            ],

            // --- RESOLVED (4) ---
            [
                'reference' => self::REFERENCE_PREFIX.'0013',
                'full_name' => 'Bianca Flores',
                'email' => 'bianca.flores@example.com',
                'contact_number' => '+63 917 834 1113',
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(3),
                'check_out_date' => $day(5),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Non-smoking room away from elevator.',
                'status' => InquiryStatus::RESOLVED,
                'internal_notes' => 'Guest confirmed booking dates by phone; advised front desk to create manual reservation.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subDays(4),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(12),
                'updated_at' => $now->subDays(4),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0014',
                'full_name' => 'Daniel Morales',
                'email' => 'daniel.morales@example.com',
                'contact_number' => '+63 916 602 1214',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(7),
                'check_out_date' => $day(10),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Honeymoon stay — requesting rose petal turndown details and pricing.',
                'status' => InquiryStatus::RESOLVED,
                'internal_notes' => 'Quoted honeymoon setup package; guest accepted and completed booking confirmation directly.',
                'handled_by' => $managerId,
                'handled_at' => $now->subDays(6),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(14),
                'updated_at' => $now->subDays(6),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0015',
                'full_name' => 'Katrina Gomez',
                'email' => 'katrina.gomez@example.com',
                'contact_number' => '+63 921 945 1315',
                'preferred_room_type' => 'Presidential Suite',
                'check_in_date' => $day(15),
                'check_out_date' => $day(17),
                'guests_count' => 4,
                'guests_label' => '4 Guests',
                'special_requests' => 'Need official receipt issued to our company name.',
                'status' => InquiryStatus::RESOLVED,
                'internal_notes' => 'Verified corporate billing requirements and shared BIR invoice procedure with guest.',
                'handled_by' => $adminId,
                'handled_at' => $now->subDays(8),
                'source' => 'email',
                'ip_address' => null,
                'created_at' => $now->subDays(17),
                'updated_at' => $now->subDays(8),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0016',
                'full_name' => 'Nathaniel Ramos',
                'email' => 'nathaniel.ramos@example.com',
                'contact_number' => null,
                'preferred_room_type' => 'Deluxe Room',
                'check_in_date' => $day(5),
                'check_out_date' => $day(6),
                'guests_count' => 1,
                'guests_label' => '1 Guest',
                'special_requests' => null,
                'status' => InquiryStatus::RESOLVED,
                'internal_notes' => 'Answered parking and check-in policy inquiry via email; guest satisfied.',
                'handled_by' => $frontDeskId,
                'handled_at' => $now->subDays(10),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(20),
                'updated_at' => $now->subDays(10),
            ],

            // --- REJECTED (2) ---
            [
                'reference' => self::REFERENCE_PREFIX.'0017',
                'full_name' => 'Victor Castillo',
                'email' => 'victor.castillo@example.com',
                'contact_number' => '+63 917 318 1417',
                'preferred_room_type' => 'Presidential Suite',
                'check_in_date' => $day(8),
                'check_out_date' => $day(9),
                'guests_count' => 12,
                'guests_label' => '12 Guests',
                'special_requests' => 'Hosting a private bachelor party inside the suite until 3 AM.',
                'status' => InquiryStatus::REJECTED,
                'internal_notes' => 'Declined politely — exceeds maximum occupancy (4 guests) and violates quiet-hours policy. Offered banquet inquiry option instead.',
                'handled_by' => $managerId,
                'handled_at' => $now->subDays(12),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(23),
                'updated_at' => $now->subDays(12),
            ],
            [
                'reference' => self::REFERENCE_PREFIX.'0018',
                'full_name' => 'Clarissa Navarro',
                'email' => 'clarissa.navarro@example.com',
                'contact_number' => '+63 918 742 1518',
                'preferred_room_type' => 'Executive Suite',
                'check_in_date' => $day(11),
                'check_out_date' => $day(13),
                'guests_count' => 2,
                'guests_label' => '2 Guests',
                'special_requests' => 'Bringing two medium-sized dogs during our stay.',
                'status' => InquiryStatus::REJECTED,
                'internal_notes' => 'Unable to accommodate pets under current property policy. Informed guest promptly via email.',
                'handled_by' => $adminId,
                'handled_at' => $now->subDays(15),
                'source' => 'landing_page',
                'ip_address' => null,
                'created_at' => $now->subDays(27),
                'updated_at' => $now->subDays(15),
            ],
        ];
    }

    private function guardEnvironment(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(
                'InquirySeeder cannot run in the production environment.'
            );
        }

        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            $currentEnvironment = (string) app()->environment();

            throw new RuntimeException(
                "InquirySeeder may only run in local or testing environments (current: {$currentEnvironment})."
            );
        }
    }
}
