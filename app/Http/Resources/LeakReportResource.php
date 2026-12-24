<?php

namespace App\Http\Resources;

use App\Models\LeakReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin LeakReport
 */
class LeakReportResource extends JsonResource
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
            'leak_ticket_id' => $this->leak_ticket_id,
            'photo_url' => Storage::disk('public')->url($this->photo_path),
            'note' => $this->note,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
