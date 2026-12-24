<?php

namespace App\Queries;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use App\Support\DeviceIpCap;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class NextSupplyEstimate
{
    /**
     * Compute next-supply estimates and 14-day event histories for a collection of areas in one query.
     *
     * @param  Collection<int, Area>  $areas
     * @return array<int, array{estimate: array<string, mixed>, history_14d: list<array<string, mixed>>}>
     */
    public function forAreas(Collection $areas, bool $includeDemo): array
    {
        if ($areas->isEmpty()) {
            return [];
        }

        $lookbackDays = max(1, (int) config('paani.estimate.lookback_days', 30));
        $historyDays = max(1, (int) config('paani.estimate.history_days', 14));
        $windowHours = max(1, (int) config('paani.supply_window_hours', 3));
        $minDistinctDevices = max(1, (int) config('paani.supply_min_distinct_devices', 3));
        $maxPerIp = max(1, (int) config('paani.supply_max_devices_per_ip', 2));
        $minEvents = max(2, (int) config('paani.estimate.min_events', 4));
        $quietGapHours = max(1, (int) config('paani.estimate.event_quiet_gap_hours', 6));
        $minExtensionIps = max(1, (int) config('paani.estimate.event_extension_min_distinct_ips', 2));
        $displayTimezone = (string) config('paani.estimate.display_timezone', 'Asia/Karachi');

        $now = now()->toImmutable();
        $since = $now->subDays($lookbackDays);
        $historyCutoff = $now->subDays($historyDays);

        $reportsByArea = SupplyReport::query()
            ->select(['id', 'area_id', 'status', 'device_hash', 'ip_hash', 'reported_at', 'is_demo'])
            ->whereIn('area_id', $areas->modelKeys())
            ->where('status', SupplyStatus::Came)
            ->where('reported_at', '>=', $since)
            ->when(! $includeDemo, fn ($query) => $query->where('is_demo', false))
            ->orderBy('reported_at')
            ->orderBy('id')
            ->get()
            ->groupBy('area_id');

        $results = [];

        foreach ($areas as $area) {
            /** @var Collection<int, SupplyReport> $reports */
            $reports = $reportsByArea->get($area->id, new Collection);
            $events = $this->detectEvents(array_values($reports->all()), $windowHours, $minDistinctDevices, $maxPerIp, $quietGapHours, $minExtensionIps);

            $results[$area->id] = [
                'estimate' => $this->buildEstimate(
                    events: $events,
                    minEvents: $minEvents,
                    displayTimezone: $displayTimezone,
                    now: $now,
                ),
                'history_14d' => $this->formatHistory($events, $historyCutoff, $displayTimezone),
            ];
        }

        return $results;
    }

    /**
     * Group chronological "came" reports into non-overlapping supply events.
     *
     * Each event requires at least $minDistinctDevices distinct devices (capped per IP hash)
     * inside $windowHours. Once confirmed, a later report extends the event only when at
     * least $minExtensionIps distinct IP hashes reported inside the $windowHours ending at it,
     * so a single network cannot keep an event open. The event closes once $quietGapHours pass
     * after its last qualifying report. Non-qualifying reports seen meanwhile join the event if
     * a qualifying report follows; otherwise detection resumes from the first of them, so they
     * can still confirm the next event. Absorbed reports are never counted twice.
     *
     * @param  list<SupplyReport>  $reports
     * @return list<array{started_at: CarbonImmutable, ended_at: CarbonImmutable, device_count: int, has_demo: bool}>
     */
    public function detectEvents(
        array $reports,
        int $windowHours,
        int $minDistinctDevices,
        int $maxPerIp,
        int $quietGapHours,
        int $minExtensionIps,
    ): array {
        $quietGapSeconds = $quietGapHours * 3600;
        $events = [];
        $count = count($reports);
        $index = 0;

        while ($index < $count) {
            $anchor = $reports[$index]->reported_at->toImmutable();
            $windowEnd = $anchor->addHours($windowHours);

            $windowReports = [];
            $cursor = $index;

            while ($cursor < $count && $reports[$cursor]->reported_at->lessThanOrEqualTo($windowEnd)) {
                $windowReports[] = $reports[$cursor];
                $cursor++;
            }

            $cappedDevices = DeviceIpCap::apply($windowReports, $maxPerIp);

            if (count($cappedDevices) >= $minDistinctDevices) {
                $eventReports = $windowReports;
                $lastReportedAt = $eventReports[count($eventReports) - 1]->reported_at->toImmutable();
                $pendingReports = [];
                $firstPendingIndex = null;

                while (
                    $cursor < $count
                    && $lastReportedAt->diffInSeconds($reports[$cursor]->reported_at) < $quietGapSeconds
                ) {
                    if ($this->hasDistinctIpsInTrailingWindow($reports, $cursor, $windowHours, $minExtensionIps)) {
                        array_push($eventReports, ...$pendingReports, ...[$reports[$cursor]]);
                        $pendingReports = [];
                        $firstPendingIndex = null;
                        $lastReportedAt = $reports[$cursor]->reported_at->toImmutable();
                    } else {
                        $pendingReports[] = $reports[$cursor];
                        $firstPendingIndex ??= $cursor;
                    }

                    $cursor++;
                }

                $hasDemo = false;

                foreach ($eventReports as $eventReport) {
                    if ($eventReport->is_demo) {
                        $hasDemo = true;
                        break;
                    }
                }

                $events[] = [
                    'started_at' => $anchor,
                    'ended_at' => $lastReportedAt,
                    'device_count' => count(DeviceIpCap::apply($eventReports, $maxPerIp)),
                    'has_demo' => $hasDemo,
                ];

                $index = $firstPendingIndex ?? $cursor;

                continue;
            }

            $index++;
        }

        return $events;
    }

    /**
     * Determine whether at least $minDistinctIps IP hashes reported within the $windowHours
     * ending at the report at $position (inclusive), using only reports up to that position.
     *
     * @param  list<SupplyReport>  $reports
     */
    private function hasDistinctIpsInTrailingWindow(
        array $reports,
        int $position,
        int $windowHours,
        int $minDistinctIps,
    ): bool {
        $windowStart = $reports[$position]->reported_at->toImmutable()->subHours($windowHours);

        /** @var array<string, true> $ipKeys */
        $ipKeys = [];

        for ($i = $position; $i >= 0 && $reports[$i]->reported_at->greaterThanOrEqualTo($windowStart); $i--) {
            $ipKeys[$reports[$i]->ip_hash ?? 'legacy:'.$reports[$i]->device_hash] = true;

            if (count($ipKeys) >= $minDistinctIps) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compute the median of a non-empty list of numbers.
     *
     * @param  list<float>  $values
     */
    public static function median(array $values): float
    {
        sort($values, SORT_NUMERIC);
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return $values[$middle];
        }

        return ($values[$middle - 1] + $values[$middle]) / 2.0;
    }

    /**
     * @param  list<array{started_at: CarbonImmutable, ended_at: CarbonImmutable, device_count: int, has_demo: bool}>  $events
     * @return array<string, mixed>
     */
    private function buildEstimate(
        array $events,
        int $minEvents,
        string $displayTimezone,
        CarbonImmutable $now,
    ): array {
        $eventCount = count($events);
        $latestEvent = $eventCount > 0 ? $events[$eventCount - 1] : null;
        $usesDemoData = false;

        foreach ($events as $event) {
            if ($event['has_demo']) {
                $usesDemoData = true;
                break;
            }
        }

        if ($eventCount < $minEvents || $latestEvent === null) {
            return [
                'status' => 'insufficient_events',
                'confidence' => null,
                'event_count' => $eventCount,
                'min_events' => $minEvents,
                'median_gap_hours' => null,
                'variability' => null,
                'latest_event_at' => $latestEvent !== null
                    ? $latestEvent['started_at']->utc()->toIso8601String()
                    : null,
                'latest_event_local' => $latestEvent !== null
                    ? $latestEvent['started_at']->setTimezone($displayTimezone)->toIso8601String()
                    : null,
                'window_start_at' => null,
                'window_end_at' => null,
                'window_start_local' => null,
                'window_end_local' => null,
                'display_range' => null,
                'display_range_ur' => null,
                'timezone' => $displayTimezone,
                'is_overdue' => false,
                'uses_demo_data' => $usesDemoData,
            ];
        }

        $gapsSeconds = [];
        for ($i = 1; $i < $eventCount; $i++) {
            $gapsSeconds[] = (float) $events[$i - 1]['started_at']->diffInSeconds($events[$i]['started_at']);
        }

        $medianGapSeconds = self::median($gapsSeconds);
        $deviations = array_map(
            fn (float $gap): float => abs($gap - $medianGapSeconds),
            $gapsSeconds,
        );
        $madSeconds = self::median($deviations);
        $variability = $medianGapSeconds > 0.0 ? $madSeconds / $medianGapSeconds : 0.0;

        $confidence = $this->confidenceFor($variability);
        $halfWidthMinutes = max(15, (int) config("paani.estimate.range_half_width_minutes.{$confidence}", 120));

        $predictedAt = $latestEvent['started_at']->utc()->addSeconds((int) round($medianGapSeconds));
        $windowStart = $this->floorToQuarterHour($predictedAt->subMinutes($halfWidthMinutes));
        $windowEnd = $this->ceilToQuarterHour($predictedAt->addMinutes($halfWidthMinutes));
        $isOverdue = $now->utc()->greaterThan($windowEnd);

        $windowStartLocal = $windowStart->setTimezone($displayTimezone);
        $windowEndLocal = $windowEnd->setTimezone($displayTimezone);

        return [
            'status' => $isOverdue ? 'overdue' : 'estimated',
            'confidence' => $confidence,
            'event_count' => $eventCount,
            'min_events' => $minEvents,
            'median_gap_hours' => round($medianGapSeconds / 3600, 1),
            'variability' => round($variability, 3),
            'latest_event_at' => $latestEvent['started_at']->utc()->toIso8601String(),
            'latest_event_local' => $latestEvent['started_at']->setTimezone($displayTimezone)->toIso8601String(),
            'window_start_at' => $windowStart->toIso8601String(),
            'window_end_at' => $windowEnd->toIso8601String(),
            'window_start_local' => $windowStartLocal->toIso8601String(),
            'window_end_local' => $windowEndLocal->toIso8601String(),
            'display_range' => $this->formatRange($windowStartLocal, $windowEndLocal),
            'display_range_ur' => $this->formatRangeUrdu($windowStartLocal, $windowEndLocal),
            'timezone' => $displayTimezone,
            'is_overdue' => $isOverdue,
            'uses_demo_data' => $usesDemoData,
        ];
    }

    /**
     * @param  list<array{started_at: CarbonImmutable, ended_at: CarbonImmutable, device_count: int, has_demo: bool}>  $events
     * @return list<array<string, mixed>>
     */
    private function formatHistory(
        array $events,
        CarbonImmutable $historyCutoff,
        string $displayTimezone,
    ): array {
        $recent = [];

        foreach ($events as $event) {
            if ($event['started_at']->lessThan($historyCutoff)) {
                continue;
            }

            $local = $event['started_at']->setTimezone($displayTimezone);
            $recent[] = [
                'started_at' => $event['started_at']->utc()->toIso8601String(),
                'ended_at' => $event['ended_at']->utc()->toIso8601String(),
                'started_at_local' => $local->toIso8601String(),
                'display_date' => $local->format('D j M'),
                'display_time' => $local->format('g:i A').' PKT',
                'device_count' => $event['device_count'],
                'has_demo_reports' => $event['has_demo'],
            ];
        }

        return array_reverse($recent);
    }

    /**
     * @return 'high'|'medium'|'low'
     */
    private function confidenceFor(float $variability): string
    {
        $highMax = (float) config('paani.estimate.high_confidence_max_variability', 0.15);
        $mediumMax = (float) config('paani.estimate.medium_confidence_max_variability', 0.35);

        if ($variability <= $highMax) {
            return 'high';
        }

        if ($variability <= $mediumMax) {
            return 'medium';
        }

        return 'low';
    }

    private function floorToQuarterHour(CarbonImmutable $dateTime): CarbonImmutable
    {
        $flooredMinute = (int) (floor($dateTime->minute / 15) * 15);

        return $dateTime->setTime($dateTime->hour, $flooredMinute, 0);
    }

    private function ceilToQuarterHour(CarbonImmutable $dateTime): CarbonImmutable
    {
        $secondsIntoQuarter = (($dateTime->minute * 60) + $dateTime->second) % 900;

        if ($secondsIntoQuarter === 0) {
            return $dateTime->setSecond(0);
        }

        return $dateTime->addSeconds(900 - $secondsIntoQuarter)->setSecond(0);
    }

    private function formatRange(CarbonImmutable $startLocal, CarbonImmutable $endLocal): string
    {
        if ($startLocal->isSameDay($endLocal)) {
            return $startLocal->format('D j M, g:i A').' – '.$endLocal->format('g:i A').' PKT';
        }

        return $startLocal->format('D j M, g:i A').' – '.$endLocal->format('D j M, g:i A').' PKT';
    }

    private function formatRangeUrdu(CarbonImmutable $startLocal, CarbonImmutable $endLocal): string
    {
        if ($startLocal->isSameDay($endLocal)) {
            return $startLocal->format('j M، g:i A').' – '.$endLocal->format('g:i A').' PKT';
        }

        return $startLocal->format('j M، g:i A').' – '.$endLocal->format('j M، g:i A').' PKT';
    }
}
