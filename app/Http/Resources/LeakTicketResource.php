<?php

namespace App\Http\Resources;

use App\Models\LeakTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LeakTicket
 */
class LeakTicketResource extends JsonResource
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
            'lat' => $this->lat,
            'lng' => $this->lng,
            'status' => $this->status->value,
            'report_count' => $this->report_count,
            'first_seen_at' => $this->first_seen_at->toIso8601String(),
            'reports' => $this->whenLoaded(
                'leakReports',
                fn (): array => LeakReportResource::collection($this->leakReports)->resolve($request),
            ),
        ];
    }
}
