<?php

namespace App\Actions;

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use Illuminate\Validation\ValidationException;

class RecordSupplyReport
{
    /**
     * Record a supply report for an area while enforcing per-device cooldown.
     *
     * @throws ValidationException
     */
    public function handle(Area $area, SupplyStatus $status, string $deviceHash, string $ipHash): SupplyReport
    {
        $cooldownMinutes = max(1, (int) config('paani.supply_cooldown_minutes', 60));
        $cutoff = now()->subMinutes($cooldownMinutes);

        $recentlyReported = SupplyReport::query()
            ->whereBelongsTo($area)
            ->where('device_hash', $deviceHash)
            ->where('is_demo', false)
            ->where('reported_at', '>=', $cutoff)
            ->exists();

        if ($recentlyReported) {
            throw ValidationException::withMessages([
                'area_id' => ["You already reported water supply for this area. Please wait {$cooldownMinutes} minutes before reporting again."],
            ]);
        }

        $report = SupplyReport::query()->create([
            'area_id' => $area->id,
            'status' => $status,
            'reported_at' => now(),
            'device_hash' => $deviceHash,
            'ip_hash' => $ipHash,
            'is_demo' => false,
        ]);

        return $report->load('area');
    }
}
