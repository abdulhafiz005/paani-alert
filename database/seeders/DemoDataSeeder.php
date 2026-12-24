<?php

namespace Database\Seeders;

use App\Enums\LeakTicketStatus;
use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use App\Support\DeviceHash;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed realistic demo supply reports (live 3-hour mix + valid 30-day event history) and leak tickets idempotently.
     */
    public function run(): void
    {
        $this->call(AreaSeeder::class);

        $areas = Area::query()->get()->keyBy('name');

        if (! SupplyReport::query()->where('is_demo', true)->exists()) {
            $now = now()->toImmutable();
            $this->seedLiveWindowReports($areas, $now);
            $this->seedSupplyEventHistory($areas, $now);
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
    private function seedLiveWindowReports(Collection $areas, CarbonImmutable $now): void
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
     * Populate valid 3-device "came" supply events over the last 30 days to cover
     * high, medium, and low confidence estimates, overdue cases, and no-estimate areas.
     *
     * @param  Collection<string, Area>  $areas
     */
    private function seedSupplyEventHistory(Collection $areas, CarbonImmutable $now): void
    {
        // Offsets are hours ago from $now for each historical event start.
        // Flowing areas already have a live 3+ device "came" event inside the last 3 hours.
        $eventSchedules = [
            // High confidence, upcoming (regular 24h gaps + live event ~2h ago)
            'Clifton' => [26, 50, 74, 98, 122, 146, 170],
            // High confidence, upcoming (regular 24h gaps + live event ~1h ago)
            'Defence (DHA)' => [25, 49, 73, 97, 121],
            // High confidence, upcoming (regular 48h gaps + live event ~2h ago)
            'PECHS' => [50, 98, 146, 194, 242],
            // Low confidence, upcoming (gaps: 12h, 48h, 16h, 64h, 24h -> median 24h, high MAD)
            'Saddar' => [6, 30, 94, 110, 158, 170],
            // Medium confidence, upcoming (gaps: 14h, 24h, 30h, 18h, 30h -> median 24h, moderate MAD)
            'North Nazimabad' => [8, 38, 56, 86, 110, 124],
            // Overdue (regular 24h gaps, latest was 48h ago -> missed ~24h ago)
            'Korangi' => [48, 72, 96, 120, 144, 168],
            // Overdue (regular 36h gaps, latest was 60h ago -> missed ~24h ago)
            'Gulistan-e-Johar' => [60, 96, 132, 168, 204],
            // Insufficient history (2 events < 4)
            'Nazimabad' => [72, 144],
            // Insufficient history (1 event < 4)
            'Lyari' => [96],
        ];

        $rows = [];

        foreach ($eventSchedules as $areaName => $hoursAgoList) {
            $area = $areas->get($areaName);

            if ($area === null) {
                continue;
            }

            foreach ($hoursAgoList as $eventIndex => $hoursAgo) {
                $eventStart = $now->subHours($hoursAgo);

                // 3 distinct devices from 3 distinct IPs inside 45 minutes -> valid supply event.
                for ($deviceIndex = 0; $deviceIndex < 3; $deviceIndex++) {
                    $rows[] = [
                        'area_id' => $area->id,
                        'status' => SupplyStatus::Came->value,
                        'reported_at' => $eventStart->addMinutes($deviceIndex * 20)->toDateTimeString(),
                        'device_hash' => DeviceHash::make("demo-event-{$areaName}-{$eventIndex}-{$deviceIndex}"),
                        'ip_hash' => DeviceHash::makeIp("10.220.{$area->id}.".($eventIndex * 10 + $deviceIndex)),
                        'is_demo' => true,
                        'created_at' => $now->toDateTimeString(),
                        'updated_at' => $now->toDateTimeString(),
                    ];
                }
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
