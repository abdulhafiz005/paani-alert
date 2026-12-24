<?php

namespace App\Models;

use App\Enums\SupplyStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SupplyReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $area_id
 * @property SupplyStatus $status
 * @property CarbonImmutable $reported_at
 * @property string $device_hash
 * @property string|null $ip_hash
 * @property bool $is_demo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Area $area
 */
#[Fillable(['area_id', 'status', 'reported_at', 'device_hash', 'ip_hash', 'is_demo'])]
#[Hidden(['device_hash', 'ip_hash'])]
class SupplyReport extends Model
{
    /** @use HasFactory<SupplyReportFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupplyStatus::class,
            'reported_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
