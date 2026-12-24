<?php

namespace App\Queries;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use App\Support\DeviceIpCap;
use Illuminate\Database\Eloquent\Collection;

class AreaSupplySummary
{
    public function __construct(
        private NextSupplyEstimate $nextSupplyEstimate = new NextSupplyEstimate,
    ) {}

    /**
     * Load all areas with aggregated rolling-window supply report counts, latest signal, and next-supply estimate.
     *
     * @return Collection<int, Area>
     */
    public function get(bool $includeDemo): Collection
    {
        $areas = Area::query()->orderBy('name')->get();

        return $this->hydrateSummaries($areas, $includeDemo);
    }

    /**
     * Load a single area with its aggregated rolling-window supply report counts, latest signal, and next-supply estimate.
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
     * Attach rolling-window counts, latest report metadata, IP-capped signals, and estimates to areas.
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

        $estimatesByArea = $this->nextSupplyEstimate->forAreas($areas, $includeDemo);

        foreach ($areas as $area) {
            /** @var Collection<int, SupplyReport> $reports */
            $reports = $reportsByArea->get($area->id, new Collection);

            $cameCount = 0;
            $noneCount = 0;
            $demoCount = 0;
            $latestReport = null;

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
            }

            $cappedDevices = DeviceIpCap::apply($reports, $maxPerIp);
            $effectiveCameCount = 0;
            $effectiveNoneCount = 0;

            foreach ($cappedDevices as $device) {
                if ($device['status'] === SupplyStatus::Came) {
                    $effectiveCameCount++;
                } else {
                    $effectiveNoneCount++;
                }
            }

            $distinctDeviceCount = $effectiveCameCount + $effectiveNoneCount;
            $estimateData = $estimatesByArea[$area->id] ?? [
                'estimate' => null,
                'history_14d' => [],
            ];

            $area->setAttribute('came_count', $cameCount);
            $area->setAttribute('none_count', $noneCount);
            $area->setAttribute('demo_count', $demoCount);
            $area->setAttribute('effective_came_count', $effectiveCameCount);
            $area->setAttribute('effective_none_count', $effectiveNoneCount);
            $area->setAttribute('distinct_device_count', $distinctDeviceCount);
            $area->setAttribute('latest_status', $latestReport?->status->value);
            $area->setAttribute('latest_reported_at', $latestReport?->reported_at->toDateTimeString());
            $area->setAttribute('next_estimate', $estimateData['estimate']);
            $area->setAttribute('history_14d', $estimateData['history_14d']);
        }

        return $areas;
    }
}
