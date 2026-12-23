<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservationInquiry extends Model
{
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected $fillable = [
        'reference',
        'full_name',
        'email',
        'contact_number',
        'preferred_room_type',
        'check_in_date',
        'check_out_date',
        'guests_count',
        'guests_label',
        'special_requests',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'check_in_date' => 'date',
            'check_out_date' => 'date',
            'guests_count' => 'integer',
            'status' => InquiryStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public static function generateUniqueReference(): string
    {
        $datePrefix = CarbonImmutable::now('Asia/Manila')->format('Ymd');
        $maxIndex = strlen(self::REFERENCE_ALPHABET) - 1;

        for ($attempt = 0; $attempt < 15; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 5; $i++) {
                $suffix .= self::REFERENCE_ALPHABET[random_int(0, $maxIndex)];
            }

            $candidate = "INQ-{$datePrefix}-{$suffix}";
            if (! self::query()->where('reference', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'INQ-'.$datePrefix.'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    }
}
