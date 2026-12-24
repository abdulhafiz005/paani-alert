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

class DemoDataSeeder extends Seeder
{
    /**
     * Seed realistic demo supply reports and leak tickets idempotently.
     */
    public function run(): void
    {
        $this->call(AreaSeeder::class);

        if (SupplyReport::query()->where('is_demo', true)->exists()) {
            return;
        }

        $patterns = [
            'Clifton' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            'Defence (DHA)' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came],
            'Saddar' => [SupplyStatus::Came, SupplyStatus::None, SupplyStatus::Came, SupplyStatus::None],
            'Gulshan-e-Iqbal' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::Came, SupplyStatus::None],
            'Gulistan-e-Johar' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None],
            'North Nazimabad' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::None],
            'Nazimabad' => [SupplyStatus::None, SupplyStatus::Came, SupplyStatus::None],
            'PECHS' => [SupplyStatus::Came, SupplyStatus::Came, SupplyStatus::Came],
            'Korangi' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None, SupplyStatus::None],
            'Malir' => [SupplyStatus::None, SupplyStatus::Came, SupplyStatus::Came],
            'Orangi Town' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::None],
            'Lyari' => [SupplyStatus::None, SupplyStatus::None, SupplyStatus::Came, SupplyStatus::None],
        ];

        $areas = Area::query()->get()->keyBy('name');

        foreach ($patterns as $areaName => $statuses) {
            $area = $areas->get($areaName);

            if ($area === null) {
                continue;
            }

            foreach ($statuses as $index => $status) {
                SupplyReport::query()->create([
                    'area_id' => $area->id,
                    'status' => $status,
                    'reported_at' => now()->subHours(($index * 3) + 1),
                    'device_hash' => DeviceHash::make("demo-supply-{$areaName}-{$index}"),
                    'is_demo' => true,
                ]);
            }
        }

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
