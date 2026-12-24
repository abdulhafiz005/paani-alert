<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $name_ur
 * @property float $lat
 * @property float $lng
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, SupplyReport> $supplyReports
 */
#[Fillable(['name', 'name_ur', 'lat', 'lng'])]
class Area extends Model
{
    /** @use HasFactory<AreaFactory> */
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
        ];
    }

    /**
     * @return HasMany<SupplyReport, $this>
     */
    public function supplyReports(): HasMany
    {
        return $this->hasMany(SupplyReport::class);
    }
}
