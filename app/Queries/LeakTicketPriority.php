<?php

namespace App\Queries;

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeakTicketPriority
{
    /**
     * Load open and in-progress tickets ranked by priority score, highest first.
     *
     * Ties go to the older ticket, then the lower id, so the order is stable.
     *
     * @return list<array{ticket: LeakTicket, priority: array{score: float, distinct_devices: int, device_weight: float, device_points: float, days_open: int, day_weight: float, day_points: float}}>
     */
    public function rankedActiveTickets(): array
    {
        $now = now()->toImmutable();

        $tickets = LeakTicket::query()
            ->whereIn('status', [LeakTicketStatus::Open, LeakTicketStatus::InProgress])
            ->with([
                'leakReports' => fn (HasMany $query) => $query
                    ->select(['id', 'leak_ticket_id', 'device_hash', 'ip_hash', 'created_at'])
                    ->orderBy('created_at')
                    ->orderBy('id'),
                'latestStatusChange.user' => fn (BelongsTo $query) => $query->select(['id', 'name']),
            ])
            ->orderBy('first_seen_at')
            ->orderBy('id')
            ->get();

        $ranked = [];

        foreach ($tickets as $ticket) {
            $ranked[] = [
                'ticket' => $ticket,
                'priority' => $this->scoreFor($ticket, $now),
            ];
        }

        usort($ranked, function (array $left, array $right): int {
            $byScore = $right['priority']['score'] <=> $left['priority']['score'];

            if ($byScore !== 0) {
                return $byScore;
            }

            $byAge = $left['ticket']->first_seen_at <=> $right['ticket']->first_seen_at;

            return $byAge !== 0 ? $byAge : $left['ticket']->id <=> $right['ticket']->id;
        });

        return $ranked;
    }

    /**
     * Score a ticket from its capped distinct reporting devices and whole days open.
     *
     * Expects the ticket's leakReports relation to be loaded in chronological order.
     *
     * @return array{score: float, distinct_devices: int, device_weight: float, device_points: float, days_open: int, day_weight: float, day_points: float}
     */
    public function scoreFor(LeakTicket $ticket, CarbonImmutable $now): array
    {
        $deviceWeight = max(0.0, (float) config('paani.leak_priority.device_weight', 2.0));
        $dayWeight = max(0.0, (float) config('paani.leak_priority.day_weight', 1.0));
        $maxPerIp = max(1, (int) config('paani.leak_priority.max_devices_per_ip', 2));

        $distinctDevices = $this->countCappedDevices($ticket->leakReports, $maxPerIp);
        $daysOpen = max(0, (int) floor($ticket->first_seen_at->diffInDays($now)));

        $devicePoints = round($distinctDevices * $deviceWeight, 2);
        $dayPoints = round($daysOpen * $dayWeight, 2);

        return [
            'score' => round($devicePoints + $dayPoints, 2),
            'distinct_devices' => $distinctDevices,
            'device_weight' => $deviceWeight,
            'device_points' => $devicePoints,
            'days_open' => $daysOpen,
            'day_weight' => $dayWeight,
            'day_points' => $dayPoints,
        ];
    }

    /**
     * Count distinct devices, letting at most $maxPerIp devices from one IP hash count.
     *
     * Each device is bucketed by the IP hash of its first report. Reports stored before
     * IP hashes existed fall back to a per-device bucket so they are never capped together.
     *
     * @param  iterable<int, LeakReport>  $reports
     */
    private function countCappedDevices(iterable $reports, int $maxPerIp): int
    {
        /** @var array<string, string> $ipKeyByDevice */
        $ipKeyByDevice = [];

        foreach ($reports as $report) {
            $ipKeyByDevice[$report->device_hash] ??= $report->ip_hash ?? 'legacy:'.$report->device_hash;
        }

        /** @var array<string, int> $devicesPerIp */
        $devicesPerIp = [];
        $counted = 0;

        foreach ($ipKeyByDevice as $ipKey) {
            $used = $devicesPerIp[$ipKey] ?? 0;

            if ($used >= $maxPerIp) {
                continue;
            }

            $devicesPerIp[$ipKey] = $used + 1;
            $counted++;
        }

        return $counted;
    }
}
