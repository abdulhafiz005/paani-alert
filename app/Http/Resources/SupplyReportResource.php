<?php

namespace App\Http\Resources;

use App\Models\SupplyReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupplyReport
 */
class SupplyReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'area_id' => $this->area_id,
            'area' => $this->whenLoaded('area', fn (): array => [
                'id' => $this->area->id,
                'name' => $this->area->name,
                'name_ur' => $this->area->name_ur,
            ]),
            'status' => $this->status->value,
            'reported_at' => $this->reported_at->toIso8601String(),
            'is_demo' => $this->is_demo,
        ];
    }
}
