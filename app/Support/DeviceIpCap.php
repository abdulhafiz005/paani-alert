<?php

namespace App\Support;

use App\Enums\SupplyStatus;
use App\Models\SupplyReport;

class DeviceIpCap
{
    /**
     * Deduplicate reports by device hash and cap distinct devices counted per IP hash.
     *
     * Expects reports ordered chronologically (reported_at ASC, id ASC) so each device
     * keeps its earliest arrival slot and IP bucket while adopting its latest status.
     *
     * @param  iterable<int, SupplyReport>  $reports
     * @return list<array{device_hash: string, ip_key: string, status: SupplyStatus, first_seen: int, is_demo: bool}>
     */
    public static function apply(iterable $reports, int $maxPerIp): array
    {
        /** @var array<string, array{device_hash: string, ip_key: string, status: SupplyStatus, first_seen: int, is_demo: bool}> $devices */
        $devices = [];
        $order = 0;

        foreach ($reports as $report) {
            $deviceHash = $report->device_hash;
            $ipKey = $report->ip_hash ?? 'legacy:'.$deviceHash;

            if (! isset($devices[$deviceHash])) {
                $devices[$deviceHash] = [
                    'device_hash' => $deviceHash,
                    'ip_key' => $ipKey,
                    'status' => $report->status,
                    'first_seen' => $order++,
                    'is_demo' => $report->is_demo,
                ];
            } else {
                $devices[$deviceHash]['status'] = $report->status;
                $devices[$deviceHash]['is_demo'] = $devices[$deviceHash]['is_demo'] || $report->is_demo;
            }
        }

        uasort($devices, fn (array $left, array $right): int => $left['first_seen'] <=> $right['first_seen']);

        /** @var array<string, int> $devicesCountedPerIp */
        $devicesCountedPerIp = [];
        /** @var list<array{device_hash: string, ip_key: string, status: SupplyStatus, first_seen: int, is_demo: bool}> $capped */
        $capped = [];

        foreach ($devices as $device) {
            $ipKey = $device['ip_key'];
            $used = $devicesCountedPerIp[$ipKey] ?? 0;

            if ($used >= $maxPerIp) {
                continue;
            }

            $devicesCountedPerIp[$ipKey] = $used + 1;
            $capped[] = $device;
        }

        return $capped;
    }
}
