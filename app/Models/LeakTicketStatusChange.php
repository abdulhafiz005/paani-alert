<?php

namespace App\Models;

use App\Enums\LeakTicketStatus;
use Carbon\CarbonImmutable;
use Database\Factories\LeakTicketStatusChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $leak_ticket_id
 * @property int|null $user_id
 * @property LeakTicketStatus $from_status
 * @property LeakTicketStatus $to_status
 * @property CarbonImmutable $changed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read LeakTicket $leakTicket
 * @property-read User|null $user
 */
#[Fillable(['leak_ticket_id', 'user_id', 'from_status', 'to_status', 'changed_at'])]
class LeakTicketStatusChange extends Model
{
    /** @use HasFactory<LeakTicketStatusChangeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => LeakTicketStatus::class,
            'to_status' => LeakTicketStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LeakTicket, $this>
     */
    public function leakTicket(): BelongsTo
    {
        return $this->belongsTo(LeakTicket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
