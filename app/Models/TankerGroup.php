<?php

namespace App\Models;

use App\Enums\TankerGroupStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TankerGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shared ("saanjha") water tanker that residents of one area split into shares.
 *
 * The lane landmark, driver phone and live tanker position are private: they are only
 * serialized for group members (via their member token) and admins.
 *
 * @property int $id
 * @property int $area_id
 * @property string $lane_landmark
 * @property int $shares_needed
 * @property int $total_price_pkr
 * @property TankerGroupStatus $status
 * @property bool $is_demo
 * @property string|null $driver_name
 * @property string|null $driver_phone
 * @property string|null $driver_token_hash
 * @property CarbonImmutable|null $driver_link_expires_at
 * @property CarbonImmutable|null $driver_assigned_at
 * @property int|null $driver_assigned_by
 * @property float|null $tanker_lat
 * @property float|null $tanker_lng
 * @property CarbonImmutable|null $tanker_location_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property int|null $members_sum_shares
 * @property int|null $members_count
 * @property-read Area $area
 * @property-read Collection<int, TankerGroupMember> $members
 * @property-read User|null $assignedBy
 */
#[Fillable(['area_id', 'lane_landmark', 'shares_needed', 'total_price_pkr', 'status', 'is_demo'])]
#[Hidden([
    'lane_landmark',
    'driver_name',
    'driver_phone',
    'driver_token_hash',
    'tanker_lat',
    'tanker_lng',
    'tanker_location_at',
])]
class TankerGroup extends Model
{
    /** @use HasFactory<TankerGroupFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shares_needed' => 'integer',
            'total_price_pkr' => 'integer',
            'status' => TankerGroupStatus::class,
            'is_demo' => 'boolean',
            'driver_phone' => 'encrypted',
            'driver_link_expires_at' => 'datetime',
            'driver_assigned_at' => 'datetime',
            'tanker_lat' => 'float',
            'tanker_lng' => 'float',
            'tanker_location_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasMany<TankerGroupMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(TankerGroupMember::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_assigned_by');
    }

    /**
     * Estimated cost per share in rupees, rounded up so the shares always cover the total.
     */
    public function costPerShare(): int
    {
        return (int) ceil($this->total_price_pkr / max(1, $this->shares_needed));
    }

    /**
     * Whether the driver link exists and has passed its expiry time.
     */
    public function driverLinkExpired(): bool
    {
        return $this->driver_link_expires_at !== null && $this->driver_link_expires_at->isPast();
    }

    /**
     * Forget the tanker's last GPS fix so no exact position is kept once sharing ends.
     */
    public function clearTankerLocation(): void
    {
        $this->tanker_lat = null;
        $this->tanker_lng = null;
        $this->tanker_location_at = null;
    }
}
