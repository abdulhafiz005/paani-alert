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
        $latestStatus = $this->getAttribute('latest_status');
        $latestReportedAt = $this->getAttribute('latest_reported_at');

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
                'signal' => AreaSupplySummary::signalFor($cameCount, $noneCount),
                'latest_status' => is_string($latestStatus) ? $latestStatus : null,
                'latest_reported_at' => is_string($latestReportedAt)
                    ? CarbonImmutable::parse($latestReportedAt)->toIso8601String()
                    : null,
            ],
            'recent_reports' => $this->whenLoaded(
                'supplyReports',
                fn (): array => SupplyReportResource::collection($this->supplyReports)->resolve($request),
            ),
        ];
    }
}
