<?php

namespace App\Queries;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use Illuminate\Database\Eloquent\Builder;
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
        return $this->baseQuery($includeDemo)
            ->orderBy('name')
            ->get();
    }

    /**
     * Load a single area with its aggregated rolling-window supply report counts and latest signal.
     */
    public function find(Area $area, bool $includeDemo): Area
    {
        /** @var Area $summary */
        $summary = $this->baseQuery($includeDemo)
            ->whereKey($area->id)
            ->firstOrFail();

        return $summary;
    }

    /**
     * Derive a human-friendly supply signal from rolling-window counts.
     */
    public static function signalFor(int $cameCount, int $noneCount): string
    {
        $total = $cameCount + $noneCount;

        if ($total === 0) {
            return 'no_data';
        }

        $cameRatio = $cameCount / $total;

        if ($cameRatio >= 0.7) {
            return 'flowing';
        }

        if ($cameRatio <= 0.3) {
            return 'dry';
        }

        return 'mixed';
    }

    /**
     * @return Builder<Area>
     */
    private function baseQuery(bool $includeDemo): Builder
    {
        $windowHours = max(1, (int) config('paani.supply_window_hours', 24));
        $since = now()->subHours($windowHours);

        $latestScope = fn (Builder $query): Builder => $query
            ->whereColumn('area_id', 'areas.id')
            ->where('reported_at', '>=', $since)
            ->when(! $includeDemo, fn (Builder $inner): Builder => $inner->where('is_demo', false))
            ->orderByDesc('reported_at')
            ->orderByDesc('id')
            ->limit(1);

        return Area::query()
            ->select('areas.*')
            ->withCount([
                'supplyReports as came_count' => fn (Builder $query): Builder => $query
                    ->where('status', SupplyStatus::Came)
                    ->where('reported_at', '>=', $since)
                    ->when(! $includeDemo, fn (Builder $inner): Builder => $inner->where('is_demo', false)),
                'supplyReports as none_count' => fn (Builder $query): Builder => $query
                    ->where('status', SupplyStatus::None)
                    ->where('reported_at', '>=', $since)
                    ->when(! $includeDemo, fn (Builder $inner): Builder => $inner->where('is_demo', false)),
            ])
            ->addSelect([
                'latest_status' => SupplyReport::query()->select('status')->tap($latestScope),
                'latest_reported_at' => SupplyReport::query()->select('reported_at')->tap($latestScope),
            ]);
    }
}
