<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeakTicketStatus;
use App\Http\Controllers\Controller;
use App\Models\LeakTicket;
use App\Models\LeakTicketStatusChange;
use App\Queries\LeakTicketPriority;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Inertia\Inertia;
use Inertia\Response;

class LeakDashboardController extends Controller
{
    /**
     * Number of most recently resolved tickets listed so admins can reopen them.
     */
    private const int RECENTLY_RESOLVED_LIMIT = 10;

    public function index(LeakTicketPriority $priority): Response
    {
        $ranked = [];

        foreach ($priority->rankedActiveTickets() as $position => $entry) {
            $ranked[] = [
                ...$this->ticketData($entry['ticket']),
                'rank' => $position + 1,
                'priority' => $entry['priority'],
            ];
        }

        $recentlyResolved = LeakTicket::query()
            ->where('status', LeakTicketStatus::Resolved)
            ->with(['latestStatusChange.user' => fn (BelongsTo $query) => $query->select(['id', 'name'])])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::RECENTLY_RESOLVED_LIMIT)
            ->get()
            ->map(fn (LeakTicket $ticket): array => $this->ticketData($ticket))
            ->all();

        return Inertia::render('admin/leaks', [
            'tickets' => $ranked,
            'recentlyResolved' => $recentlyResolved,
            'weights' => [
                'device_weight' => max(0.0, (float) config('paani.leak_priority.device_weight', 2.0)),
                'day_weight' => max(0.0, (float) config('paani.leak_priority.day_weight', 1.0)),
                'max_devices_per_ip' => max(1, (int) config('paani.leak_priority.max_devices_per_ip', 2)),
            ],
        ]);
    }

    /**
     * Admin-facing ticket fields. Device and IP hashes are deliberately never included.
     *
     * @return array<string, mixed>
     */
    private function ticketData(LeakTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'lat' => $ticket->lat,
            'lng' => $ticket->lng,
            'status' => $ticket->status->value,
            'report_count' => $ticket->report_count,
            'first_seen_at' => $ticket->first_seen_at->toIso8601String(),
            'is_demo' => $ticket->is_demo,
            'last_status_change' => $this->statusChangeData($ticket->latestStatusChange),
        ];
    }

    /**
     * @return array{from_status: string, to_status: string, changed_at: string, changed_by: string|null}|null
     */
    private function statusChangeData(?LeakTicketStatusChange $change): ?array
    {
        if ($change === null) {
            return null;
        }

        return [
            'from_status' => $change->from_status->value,
            'to_status' => $change->to_status->value,
            'changed_at' => $change->changed_at->toIso8601String(),
            'changed_by' => $change->user?->name,
        ];
    }
}
