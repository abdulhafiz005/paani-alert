<?php

namespace App\Http\Resources;

use App\Models\Area;
use App\Queries\AreaSupplySummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Area
 */
class AreaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cameCount = (int) ($this->getAttribute('came_count') ?? 0);
        $noneCount = (int) ($this->getAttribute('none_count') ?? 0);
        $effectiveCameCount = (int) ($this->getAttribute('effective_came_count') ?? $cameCount);
        $effectiveNoneCount = (int) ($this->getAttribute('effective_none_count') ?? $noneCount);
        $demoCount = (int) ($this->getAttribute('demo_count') ?? 0);
        $distinctDeviceCount = (int) ($this->getAttribute('distinct_device_count') ?? 0);
        $latestStatus = $this->getAttribute('latest_status');
        $latestReportedAt = $this->getAttribute('latest_reported_at');
        $nextEstimate = $this->getAttribute('next_estimate');
        $history14d = $this->getAttribute('history_14d');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ur' => $this->name_ur,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'summary' => [
                'came_count' => $cameCount,
                'none_count' => $noneCount,
                'total_count' => $cameCount + $noneCount,
                'effective_came_count' => $effectiveCameCount,
                'effective_none_count' => $effectiveNoneCount,
                'distinct_device_count' => $distinctDeviceCount,
                'has_demo_reports' => $demoCount > 0,
                'signal' => AreaSupplySummary::signalFor($effectiveCameCount, $effectiveNoneCount, $distinctDeviceCount),
                'latest_status' => is_string($latestStatus) ? $latestStatus : null,
                'latest_reported_at' => is_string($latestReportedAt)
                    ? CarbonImmutable::parse($latestReportedAt)->toIso8601String()
                    : null,
            ],
            'estimate' => $nextEstimate,
            'history_14d' => is_array($history14d) ? $history14d : [],
            'recent_reports' => $this->whenLoaded(
                'supplyReports',
                fn (): array => SupplyReportResource::collection($this->supplyReports)->resolve($request),
            ),
        ];
    }
}
