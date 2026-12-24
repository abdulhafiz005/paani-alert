<?php

namespace Database\Seeders;

use App\Enums\LeakTicketStatus;
use App\Enums\SupplyStatus;
use App\Enums\TankerGroupStatus;
use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use App\Models\TankerGroup;
use App\Support\DeviceHash;
use App\Support\TankerToken;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DemoDataSeeder extends Seeder
{
    /**
     * Fictional full names for demo tanker members; members only ever see the first name.
     */
    private const array DEMO_RESIDENT_NAMES = [
        'Sana Qureshi', 'Bilal Ahmed', 'Ayesha Siddiqui', 'Imran Shaikh', 'Fatima Baloch', 'Kamran Memon',
        'Hina Rizvi', 'Usman Khan', 'Rabia Jafri', 'Faisal Abbasi', 'Nadia Hussain', 'Tariq Mirza',
    ];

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

        if (! LeakTicket::query()->where('is_demo', true)->exists()) {
            $this->seedDemoLeaks();
        }

        if (! TankerGroup::query()->where('is_demo', true)->exists()) {
            $this->seedDemoTankerGroups($areas);
        }
    }

    /**
     * Seed one demo tanker group per stage. Phone numbers are obviously fake (+92300000xxxx).
     *
     * Only token hashes are stored, so the private demo links are printed once here.
     *
     * @param  Collection<string, Area>  $areas
     */
    private function seedDemoTankerGroups(Collection $areas): void
    {
        $now = now()->toImmutable();
        $demoGroups = [
            ['area' => 'Clifton', 'status' => TankerGroupStatus::Forming, 'landmark' => 'Demo: Street 4, near the park gate', 'shares_needed' => 5, 'price' => 7500, 'members' => [2, 1], 'hours_ago' => 3],
            ['area' => 'Gulshan-e-Iqbal', 'status' => TankerGroupStatus::Full, 'landmark' => 'Demo: Block 13-D, behind the bakery', 'shares_needed' => 4, 'price' => 6000, 'members' => [2, 1, 1], 'hours_ago' => 8],
            ['area' => 'PECHS', 'status' => TankerGroupStatus::OnTheWay, 'landmark' => 'Demo: Block 2, lane opposite the school', 'shares_needed' => 3, 'price' => 5400, 'members' => [1, 1, 1], 'hours_ago' => 20],
            ['area' => 'Malir', 'status' => TankerGroupStatus::Delivered, 'landmark' => 'Demo: Street 9, by the mosque', 'shares_needed' => 2, 'price' => 4000, 'members' => [1, 1], 'hours_ago' => 48],
        ];
        $printedLinks = [];

        foreach ($demoGroups as $index => $data) {
            $area = $areas->get($data['area']);

            if ($area === null) {
                continue;
            }

            $createdAt = $now->subHours($data['hours_ago']);
            $group = new TankerGroup([
                'area_id' => $area->id,
                'lane_landmark' => $data['landmark'],
                'shares_needed' => $data['shares_needed'],
                'total_price_pkr' => $data['price'],
                'status' => $data['status'],
                'is_demo' => true,
            ]);
            $group->created_at = $createdAt;

            if (in_array($data['status'], [TankerGroupStatus::OnTheWay, TankerGroupStatus::Delivered], true)) {
                $driverToken = TankerToken::generate();
                $group->driver_name = 'Demo Driver '.($index + 1);
                $group->driver_phone = '+92300000090'.$index;
                $group->driver_token_hash = $driverToken['hash'];
                $group->driver_assigned_at = $createdAt->addHours(2);
                $group->driver_link_expires_at = $data['status'] === TankerGroupStatus::OnTheWay
                    ? $now->addHours(max(1, (int) config('paani.tanker.driver_link_hours', 12)))
                    : $createdAt->addHours(14);

                if ($data['status'] === TankerGroupStatus::OnTheWay) {
                    $group->tanker_lat = round($area->lat + 0.004, 6);
                    $group->tanker_lng = round($area->lng - 0.003, 6);
                    $group->tanker_location_at = $now;
                    $printedLinks[] = "Driver, {$data['area']}: ".route('tanker.driver.show', $driverToken['token']);
                } else {
                    $group->delivered_at = $createdAt->addHours(5);
                }
            }

            $group->save();

            foreach ($data['members'] as $position => $shares) {
                $memberToken = TankerToken::generate();
                $group->members()->create([
                    'name' => self::DEMO_RESIDENT_NAMES[($index * 3 + $position) % count(self::DEMO_RESIDENT_NAMES)],
                    'phone' => sprintf('+9230000%02d%03d', $index, $position + 1),
                    'shares' => $shares,
                    'is_creator' => $position === 0,
                    'token_hash' => $memberToken['hash'],
                    'device_hash' => DeviceHash::make("demo-tanker-{$index}-{$position}"),
                    'ip_hash' => DeviceHash::makeIp("demo-tanker-{$index}-{$position}"),
                ]);

                if ($position === 0) {
                    $printedLinks[] = "Member, {$data['area']}: ".route('tanker.members.show', $memberToken['token']);
                }
            }
        }

        if ($printedLinks !== [] && $this->command !== null) {
            $this->command->info('Demo Saanjha Tanker private links (shown once; only hashes are stored):');

            foreach ($printedLinks as $link) {
                $this->command->line('  '.$link);
            }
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

    /**
     * Seed demo leak tickets whose priority scores differ clearly at the default weights
     * (2 per capped device + 1 per day open): about 18, 12, 8 and 6, plus one resolved.
     */
    private function seedDemoLeaks(): void
    {
        $demoTickets = [
            [
                'lat' => 24.9182,
                'lng' => 67.0974,
                'status' => LeakTicketStatus::Open,
                'hours_ago' => 6 * 24 + 3,
                'note' => 'Continuous flow flooding Block 13-D service lane.',
                // 6 phones on 6 networks -> 6 devices.
                'reports' => [['p1', 'n1'], ['p2', 'n2'], ['p3', 'n3'], ['p4', 'n4'], ['p5', 'n5'], ['p6', 'n6']],
            ],
            [
                'lat' => 24.8790,
                'lng' => 67.0630,
                'status' => LeakTicketStatus::Open,
                'hours_ago' => 10 * 24 + 5,
                'note' => 'Slow but steady drip from valve chamber, unattended for days.',
                // 1 phone -> 1 device, but open longest.
                'reports' => [['p1', 'n1']],
            ],
            [
                'lat' => 24.8611,
                'lng' => 67.0110,
                'status' => LeakTicketStatus::InProgress,
                'hours_ago' => 2 * 24 + 4,
                'note' => 'Main pipe joint leaking near bus stop.',
                // 3 phones on 3 networks -> 3 devices.
                'reports' => [['p1', 'n1'], ['p2', 'n2'], ['p3', 'n3']],
            ],
            [
                'lat' => 24.9265,
                'lng' => 67.0335,
                'status' => LeakTicketStatus::Open,
                'hours_ago' => 12,
                'note' => 'Same phone reported 4 times; 3 more phones share one network.',
                // p1 x4 (1 device) + p2..p4 on one shared network (capped to 2) -> 3 devices.
                'reports' => [['p1', 'n1'], ['p1', 'n1'], ['p1', 'n1'], ['p1', 'n1'], ['p2', 'shared'], ['p3', 'shared'], ['p4', 'shared']],
            ],
            [
                'lat' => 24.8142,
                'lng' => 67.0305,
                'status' => LeakTicketStatus::Resolved,
                'hours_ago' => 72,
                'note' => 'Valve leak repaired near Block 4 park.',
                'reports' => [['p1', 'n1']],
            ],
        ];

        foreach ($demoTickets as $index => $data) {
            $firstSeenAt = now()->toImmutable()->subHours($data['hours_ago']);

            $ticket = LeakTicket::query()->create([
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'status' => $data['status'],
                'report_count' => count($data['reports']),
                'first_seen_at' => $firstSeenAt,
                'is_demo' => true,
            ]);

            foreach ($data['reports'] as $position => [$phone, $network]) {
                $report = new LeakReport([
                    'leak_ticket_id' => $ticket->id,
                    'photo_path' => "leaks/demo-{$index}.jpg",
                    'note' => $position === 0 ? $data['note'] : null,
                    'lat' => $data['lat'],
                    'lng' => $data['lng'],
                    'device_hash' => DeviceHash::make("demo-leak-{$index}-{$phone}"),
                    'ip_hash' => DeviceHash::makeIp("demo-leak-{$index}-{$network}"),
                ]);
                $report->created_at = $firstSeenAt->addMinutes($position * 25);
                $report->updated_at = $report->created_at;
                $report->save();
            }
        }
    }
}
