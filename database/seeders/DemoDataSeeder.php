<?php

namespace Database\Seeders;

use App\Enums\LeakTicketStatus;
use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use App\Support\DeviceHash;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed realistic demo supply reports (live 3-hour mix + 30-day history) and leak tickets idempotently.
     */
    public function run(): void
    {
        $this->call(AreaSeeder::class);

        $areas = Area::query()->get()->keyBy('name');

        if (! SupplyReport::query()->where('is_demo', true)->exists()) {
            $this->seedLiveWindowReports($areas);
            $this->seedThirtyDayHistory($areas);
        }

        if (! LeakReport::query()->where('device_hash', DeviceHash::make('demo-leak-0'))->exists()) {
            $this->seedDemoLeaks();
        }
    }

    /**
     * Populate reports inside the last 3 hours so the map shows all 4 statuses immediately.
     *
     * @param  Collection<string, Area>  $areas
     */
    private function seedLiveWindowReports($areas): void
    {
        $livePatterns = [
            // Flowing (4)
            'Clifton' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            'Defence (DHA)' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came],
            'PECHS' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            'Malir' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            // Dry (3)
            'Gulistan-e-Johar' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None, SupplyStatus::None],
            'Korangi' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None, SupplyStatus::None, SupplyStatus::Came],
            'Orangi Town' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None],
            // Mixed (3)
            'Saddar' => [SupplyStatus::Came, SupplyStatus::None, SupplyStatus::Came, SupplyStatus::None],
            'Gulshan-e-Iqbal' => [SupplyStatus::Came, SupplyStatus::None, SupplyStatus::None, SupplyStatus::Came],
            'North Nazimabad' => [SupplyStatus::None, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            // Not enough reports (2)
            'Nazimabad' => [SupplyStatus::Came],
            'Lyari' => [SupplyStatus::None, SupplyStatus::Came],
        ];

        $minuteOffsets = [12, 34, 58, 92, 138];
        $rows = [];
        $now = now();

        foreach ($livePatterns as $areaName => $statuses) {
            $area = $areas->get($areaName);

            if ($area === null) {
                continue;
            }

            foreach ($statuses as $index => $status) {
                $minutesAgo = $minuteOffsets[$index];

                $rows[] = [
                    'area_id' => $area->id,
                    'status' => $status->value,
                    'reported_at' => $now->subMinutes($minutesAgo)->toDateTimeString(),
                    'device_hash' => DeviceHash::make("demo-live-{$areaName}-{$index}"),
                    'ip_hash' => DeviceHash::makeIp("10.200.{$area->id}.{$index}"),
                    'is_demo' => true,
                    'created_at' => $now->toDateTimeString(),
                    'updated_at' => $now->toDateTimeString(),
                ];
            }
        }

        if ($rows !== []) {
            SupplyReport::query()->insert($rows);
        }
    }

    /**
     * Populate 30 days of supply history at irregular intervals for selected Karachi areas.
     *
     * @param  Collection<string, Area>  $areas
     */
    private function seedThirtyDayHistory($areas): void
    {
        $historyProfiles = [
            'Clifton' => 0.78,
            'Saddar' => 0.52,
            'Gulshan-e-Iqbal' => 0.45,
            'North Nazimabad' => 0.62,
            'Korangi' => 0.24,
            'Orangi Town' => 0.20,
        ];

        // Irregular gaps (hours) repeating deterministically across 30 days.
        $gapsHours = [9, 17, 13, 27, 11, 21, 15, 29, 8, 19];
        $rows = [];
        $now = now();
        $maxHoursAgo = 30 * 24;

        foreach ($historyProfiles as $areaName => $cameChance) {
            $area = $areas->get($areaName);

            if ($area === null) {
                continue;
            }

            $hoursAgo = 6;
            $step = 0;

            while ($hoursAgo <= $maxHoursAgo) {
                $bucket = (($area->id * 31) + ($step * 17)) % 100;
                $status = ($bucket / 100) < $cameChance
                    ? SupplyStatus::Came
                    : SupplyStatus::None;

                $rows[] = [
                    'area_id' => $area->id,
                    'status' => $status->value,
                    'reported_at' => $now->subHours($hoursAgo)->subMinutes(($step * 13) % 55)->toDateTimeString(),
                    'device_hash' => DeviceHash::make("demo-history-{$areaName}-{$step}"),
                    'ip_hash' => DeviceHash::makeIp("10.210.{$area->id}.".($step % 250)),
                    'is_demo' => true,
                    'created_at' => $now->toDateTimeString(),
                    'updated_at' => $now->toDateTimeString(),
                ];

                $hoursAgo += $gapsHours[($step + $area->id) % count($gapsHours)];
                $step++;
            }
        }

        if ($rows !== []) {
            foreach (array_chunk($rows, 200) as $chunk) {
                SupplyReport::query()->insert($chunk);
            }
        }
    }

    private function seedDemoLeaks(): void
    {
        $demoTickets = [
            [
                'lat' => 24.9182,
                'lng' => 67.0974,
                'status' => LeakTicketStatus::Open,
                'report_count' => 3,
                'hours_ago' => 18,
                'note' => 'Continuous flow flooding Block 13-D service lane.',
            ],
            [
                'lat' => 24.8611,
                'lng' => 67.0110,
                'status' => LeakTicketStatus::InProgress,
                'report_count' => 2,
                'hours_ago' => 36,
                'note' => 'Main pipe joint leaking near bus stop.',
            ],
            [
                'lat' => 24.8142,
                'lng' => 67.0305,
                'status' => LeakTicketStatus::Resolved,
                'report_count' => 1,
                'hours_ago' => 72,
                'note' => 'Valve leak repaired near Block 4 park.',
            ],
        ];

        foreach ($demoTickets as $index => $data) {
            $ticket = LeakTicket::query()->create([
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'status' => $data['status'],
                'report_count' => $data['report_count'],
                'first_seen_at' => now()->subHours($data['hours_ago']),
            ]);

            LeakReport::query()->create([
                'leak_ticket_id' => $ticket->id,
                'photo_path' => "leaks/demo-{$index}.jpg",
                'note' => $data['note'],
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'device_hash' => DeviceHash::make("demo-leak-{$index}"),
            ]);
        }
    }
}
