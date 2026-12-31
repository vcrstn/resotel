<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'contact_number', 'password', 'role', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Per-instance memoized permission names for the user's assigned role.
     *
     * @var list<string>|null
     */
    private ?array $cachedPermissionNames = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        if ($this->role === null) {
            return false;
        }

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : $role;
            if ($this->role->value === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve permission names granted to this user's role from the RBAC tables.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if ($this->role === null) {
            return [];
        }

        if ($this->cachedPermissionNames !== null) {
            return $this->cachedPermissionNames;
        }

        if ($this->relationLoaded('roleDefinition') && $this->roleDefinition?->relationLoaded('permissions')) {
            return $this->cachedPermissionNames = $this->roleDefinition->permissions
                ->pluck('name')
                ->sort()
                ->values()
                ->all();
        }

        $roleSlug = $this->role->value;

        return $this->cachedPermissionNames = Permission::query()
            ->whereHas('roles', static function ($query) use ($roleSlug): void {
                $query->where('slug', $roleSlug);
            })
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionNames(), true);
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function flushPermissionCache(): void
    {
        $this->cachedPermissionNames = null;
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'slug');
    }

    /**
     * @return HasOne<StaffProfile, $this>
     */
    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function createdGuests(): HasMany
    {
        return $this->hasMany(Guest::class, 'created_by');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function createdReservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'created_by');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function cancelledReservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'cancelled_by');
    }

    /**
     * @return HasMany<ReservationRoom, $this>
     */
    public function checkedInRooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class, 'checked_in_by');
    }

    /**
     * @return HasMany<ReservationRoom, $this>
     */
    public function checkedOutRooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class, 'checked_out_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function receivedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'received_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function voidedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'voided_by');
    }

    /**
     * @return HasMany<HousekeepingTask, $this>
     */
    public function createdHousekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class, 'created_by');
    }

    /**
     * @return HasMany<HousekeepingTask, $this>
     */
    public function assignedHousekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class, 'assigned_by');
    }

    /**
     * @return HasMany<HousekeepingTask, $this>
     */
    public function completedHousekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class, 'completed_by');
    }

    /**
     * @return HasMany<HousekeepingTask, $this>
     */
    public function verifiedHousekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class, 'verified_by');
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function reportedMaintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'reported_by');
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function assignedMaintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'assigned_by');
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function completedMaintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'completed_by');
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function verifiedMaintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'verified_by');
    }

    /**
     * @return HasMany<RoomStatusLog, $this>
     */
    public function roomStatusChanges(): HasMany
    {
        return $this->hasMany(RoomStatusLog::class, 'changed_by');
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'causer_id');
    }

    /**
     * @return HasMany<Setting, $this>
     */
    public function updatedSettings(): HasMany
    {
        return $this->hasMany(Setting::class, 'updated_by');
    }
}
