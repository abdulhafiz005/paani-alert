<?php

namespace App\Queries;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use Illuminate\Database\Eloquent\Collection;

class AreaSupplySummary
{
    /**
     * Load all areas with aggregated rolling-window supply report counts and latest signal.
     *
     * @return Collection<int, Area>
     */
    public function get(bool $includeDemo): Collection
    {
        $areas = Area::query()->orderBy('name')->get();

        return $this->hydrateSummaries($areas, $includeDemo);
    }

    /**
     * Load a single area with its aggregated rolling-window supply report counts and latest signal.
     */
    public function find(Area $area, bool $includeDemo): Area
    {
        /** @var Collection<int, Area> $collection */
        $collection = new Collection([$area]);

        /** @var Area $hydrated */
        $hydrated = $this->hydrateSummaries($collection, $includeDemo)->firstOrFail();

        return $hydrated;
    }

    /**
     * Derive a human-friendly supply signal from capped per-IP device counts.
     */
    public static function signalFor(int $effectiveCameCount, int $effectiveNoneCount, int $distinctDeviceCount): string
    {
        $minDevices = max(1, (int) config('paani.supply_min_distinct_devices', 3));

        if ($distinctDeviceCount < $minDevices || ($effectiveCameCount + $effectiveNoneCount) === 0) {
            return 'not_enough_reports';
        }

        if ($effectiveCameCount === $effectiveNoneCount) {
            return 'mixed';
        }

        return $effectiveCameCount > $effectiveNoneCount ? 'flowing' : 'dry';
    }

    /**
     * Attach rolling-window counts, latest report metadata, and IP-capped signals to areas.
     *
     * @param  Collection<int, Area>  $areas
     * @return Collection<int, Area>
     */
    private function hydrateSummaries(Collection $areas, bool $includeDemo): Collection
    {
        if ($areas->isEmpty()) {
            return $areas;
        }

        $windowHours = max(1, (int) config('paani.supply_window_hours', 3));
        $maxPerIp = max(1, (int) config('paani.supply_max_devices_per_ip', 2));
        $since = now()->subHours($windowHours);

        $reportsByArea = SupplyReport::query()
            ->select(['id', 'area_id', 'status', 'device_hash', 'ip_hash', 'reported_at', 'is_demo'])
            ->whereIn('area_id', $areas->modelKeys())
            ->where('reported_at', '>=', $since)
            ->when(! $includeDemo, fn ($query) => $query->where('is_demo', false))
            ->orderBy('reported_at')
            ->orderBy('id')
            ->get()
            ->groupBy('area_id');

        foreach ($areas as $area) {
            /** @var Collection<int, SupplyReport> $reports */
            $reports = $reportsByArea->get($area->id, new Collection);

            $cameCount = 0;
            $noneCount = 0;
            $demoCount = 0;
            $latestReport = null;

            /** @var array<string, array{ip_key: string, status: SupplyStatus, first_seen: int}> $devices */
            $devices = [];
            $order = 0;

            foreach ($reports as $report) {
                if ($report->status === SupplyStatus::Came) {
                    $cameCount++;
                } else {
                    $noneCount++;
                }

                if ($report->is_demo) {
                    $demoCount++;
                }

                $latestReport = $report;
                $deviceHash = $report->device_hash;
                $ipKey = $report->ip_hash ?? 'legacy:'.$deviceHash;

                if (! isset($devices[$deviceHash])) {
                    $devices[$deviceHash] = [
                        'ip_key' => $ipKey,
                        'status' => $report->status,
                        'first_seen' => $order++,
                    ];
                } else {
                    // Keep the device's first IP bucket & arrival slot while using its latest status.
                    $devices[$deviceHash]['status'] = $report->status;
                }
            }

            uasort($devices, fn (array $left, array $right): int => $left['first_seen'] <=> $right['first_seen']);

            /** @var array<string, int> $devicesCountedPerIp */
            $devicesCountedPerIp = [];
            $effectiveCameCount = 0;
            $effectiveNoneCount = 0;

            foreach ($devices as $device) {
                $ipKey = $device['ip_key'];
                $used = $devicesCountedPerIp[$ipKey] ?? 0;

                if ($used >= $maxPerIp) {
                    continue;
                }

                $devicesCountedPerIp[$ipKey] = $used + 1;

                if ($device['status'] === SupplyStatus::Came) {
                    $effectiveCameCount++;
                } else {
                    $effectiveNoneCount++;
                }
            }

            $distinctDeviceCount = $effectiveCameCount + $effectiveNoneCount;

            $area->setAttribute('came_count', $cameCount);
            $area->setAttribute('none_count', $noneCount);
            $area->setAttribute('demo_count', $demoCount);
            $area->setAttribute('effective_came_count', $effectiveCameCount);
            $area->setAttribute('effective_none_count', $effectiveNoneCount);
            $area->setAttribute('distinct_device_count', $distinctDeviceCount);
            $area->setAttribute('latest_status', $latestReport?->status->value);
            $area->setAttribute('latest_reported_at', $latestReport?->reported_at->toDateTimeString());
        }

        return $areas;
    }
}
