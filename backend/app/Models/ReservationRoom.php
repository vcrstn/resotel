<?php

namespace App\Models;

use App\Enums\ReservationRoomStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'reservation_id',
    'room_type_id',
    'room_id',
    'rate_per_night',
    'subtotal',
    'status',
    'checked_in_at',
    'checked_in_by',
    'checked_out_at',
    'checked_out_by',
])]
class ReservationRoom extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_per_night' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'status' => ReservationRoomStatus::class,
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'occupied_room_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }

    /**
     * @return BelongsToMany<Guest, $this>
     */
    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(Guest::class, 'reservation_guests', 'reservation_room_id', 'guest_id')
            ->withPivot(['reservation_id', 'created_at']);
    }

    /**
     * @return HasMany<HousekeepingTask, $this>
     */
    public function housekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class);
    }

    /**
     * @return MorphMany<RoomStatusLog, $this>
     */
    public function roomStatusLogs(): MorphMany
    {
        return $this->morphMany(RoomStatusLog::class, 'source');
    }
}
