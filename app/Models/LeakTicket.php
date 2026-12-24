<?php

namespace App\Models;

use App\Enums\LeakTicketStatus;
use Carbon\CarbonImmutable;
use Database\Factories\LeakTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property float $lat
 * @property float $lng
 * @property LeakTicketStatus $status
 * @property int $report_count
 * @property CarbonImmutable $first_seen_at
 * @property bool $is_demo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, LeakReport> $leakReports
 * @property-read Collection<int, LeakTicketStatusChange> $statusChanges
 * @property-read LeakTicketStatusChange|null $latestStatusChange
 */
#[Fillable(['lat', 'lng', 'status', 'report_count', 'first_seen_at', 'is_demo'])]
class LeakTicket extends Model
{
    /** @use HasFactory<LeakTicketFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'status' => LeakTicketStatus::class,
            'report_count' => 'integer',
            'first_seen_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LeakReport, $this>
     */
    public function leakReports(): HasMany
    {
        return $this->hasMany(LeakReport::class);
    }

    /**
     * @return HasMany<LeakTicketStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(LeakTicketStatusChange::class);
    }

    /**
     * @return HasOne<LeakTicketStatusChange, $this>
     */
    public function latestStatusChange(): HasOne
    {
        return $this->hasOne(LeakTicketStatusChange::class)->ofMany([
            'changed_at' => 'max',
            'id' => 'max',
        ]);
    }
}
