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

/**
 * @property int $id
 * @property float $lat
 * @property float $lng
 * @property LeakTicketStatus $status
 * @property int $report_count
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, LeakReport> $leakReports
 */
#[Fillable(['lat', 'lng', 'status', 'report_count', 'first_seen_at'])]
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
        ];
    }

    /**
     * @return HasMany<LeakReport, $this>
     */
    public function leakReports(): HasMany
    {
        return $this->hasMany(LeakReport::class);
    }
}
