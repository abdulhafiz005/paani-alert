<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LeakReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $leak_ticket_id
 * @property string $photo_path
 * @property string|null $note
 * @property float $lat
 * @property float $lng
 * @property string $device_hash
 * @property string|null $ip_hash
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read LeakTicket $leakTicket
 */
#[Fillable(['leak_ticket_id', 'photo_path', 'note', 'lat', 'lng', 'device_hash', 'ip_hash'])]
#[Hidden(['device_hash', 'ip_hash'])]
class LeakReport extends Model
{
    /** @use HasFactory<LeakReportFactory> */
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
     * @return BelongsTo<LeakTicket, $this>
     */
    public function leakTicket(): BelongsTo
    {
        return $this->belongsTo(LeakTicket::class);
    }
}
