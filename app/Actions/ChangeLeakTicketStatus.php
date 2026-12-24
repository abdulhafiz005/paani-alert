<?php

namespace App\Actions;

use App\Enums\LeakTicketStatus;
use App\Models\LeakTicket;
use App\Models\LeakTicketStatusChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeLeakTicketStatus
{
    /**
     * Move a leak ticket to a new status and record which admin changed it and when.
     *
     * Setting the status a ticket already has is a no-op and records nothing.
     */
    public function handle(LeakTicket $ticket, LeakTicketStatus $status, User $admin): ?LeakTicketStatusChange
    {
        return DB::transaction(function () use ($ticket, $status, $admin): ?LeakTicketStatusChange {
            /** @var LeakTicket $locked */
            $locked = LeakTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $previous = $locked->status;

            if ($previous === $status) {
                return null;
            }

            $locked->update(['status' => $status]);

            return $locked->statusChanges()->create([
                'user_id' => $admin->id,
                'from_status' => $previous,
                'to_status' => $status,
                'changed_at' => now(),
            ]);
        });
    }
}
