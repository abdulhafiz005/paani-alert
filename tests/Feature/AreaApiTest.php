<?php

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;

test('lists areas with 3-hour supply summaries, distinct device thresholds, and ties', function () {
    $this->freezeTime();

    $flowingArea = Area::factory()->create(['name' => 'Clifton']);
    $dryArea = Area::factory()->create(['name' => 'Korangi']);
    $mixedArea = Area::factory()->create(['name' => 'Saddar']);
    $emptyArea = Area::factory()->create(['name' => 'Lyari']);

    SupplyReport::factory()->for($flowingArea)->came()->create(['device_hash' => hash('sha256', 'f1'), 'reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($flowingArea)->came()->create(['device_hash' => hash('sha256', 'f2'), 'reported_at' => now()->subMinutes(40)]);
    SupplyReport::factory()->for($flowingArea)->none()->create(['device_hash' => hash('sha256', 'f3'), 'reported_at' => now()->subMinutes(10)]);

    SupplyReport::factory()->for($dryArea)->none()->create(['device_hash' => hash('sha256', 'd1'), 'reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($dryArea)->none()->create(['device_hash' => hash('sha256', 'd2'), 'reported_at' => now()->subMinutes(30)]);
    SupplyReport::factory()->for($dryArea)->came()->create(['device_hash' => hash('sha256', 'd3'), 'reported_at' => now()->subMinutes(20)]);

    SupplyReport::factory()->for($mixedArea)->came()->create(['device_hash' => hash('sha256', 'm1'), 'reported_at' => now()->subHours(2)]);
    SupplyReport::factory()->for($mixedArea)->came()->create(['device_hash' => hash('sha256', 'm2'), 'reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($mixedArea)->none()->create(['device_hash' => hash('sha256', 'm3'), 'reported_at' => now()->subMinutes(20)]);
    SupplyReport::factory()->for($mixedArea)->none()->create(['device_hash' => hash('sha256', 'm4'), 'reported_at' => now()->subMinute()]);

    $response = $this->getJson(route('api.areas.index'));

    $response->assertOk()
        ->assertJsonCount(4, 'data');

    $areas = collect($response->json('data'))->keyBy('name');

    expect($areas[$flowingArea->name]['summary'])->toMatchArray([
        'came_count' => 2,
        'none_count' => 1,
        'total_count' => 3,
        'distinct_device_count' => 3,
        'has_demo_reports' => false,
        'signal' => 'flowing',
        'latest_status' => SupplyStatus::None->value,
        'latest_reported_at' => now()->subMinutes(10)->toIso8601String(),
    ]);
    expect($areas[$dryArea->name]['summary'])->toMatchArray([
        'came_count' => 1,
        'none_count' => 2,
        'total_count' => 3,
        'distinct_device_count' => 3,
        'signal' => 'dry',
        'latest_status' => SupplyStatus::Came->value,
    ]);
    expect($areas[$mixedArea->name]['summary'])->toMatchArray([
        'came_count' => 2,
        'none_count' => 2,
        'total_count' => 4,
        'distinct_device_count' => 4,
        'signal' => 'mixed',
        'latest_status' => SupplyStatus::None->value,
    ]);
    expect($areas[$emptyArea->name]['summary'])->toMatchArray([
        'came_count' => 0,
        'none_count' => 0,
        'total_count' => 0,
        'distinct_device_count' => 0,
        'has_demo_reports' => false,
        'signal' => 'not_enough_reports',
        'latest_status' => null,
        'latest_reported_at' => null,
    ]);
});

test('includes reports just inside 3 hours and excludes reports just outside 3 hours', function () {
    $this->freezeTime();

    $area = Area::factory()->create(['name' => 'Nazimabad']);
    $justInside = now()->subHours(3)->addSecond();
    $justOutside = now()->subHours(3)->subSecond();

    SupplyReport::factory()->for($area)->came()->create([
        'device_hash' => hash('sha256', 'inside-1'),
        'reported_at' => $justInside,
    ]);
    SupplyReport::factory()->for($area)->came()->create([
        'device_hash' => hash('sha256', 'inside-2'),
        'reported_at' => now()->subHour(),
    ]);
    SupplyReport::factory()->for($area)->came()->create([
        'device_hash' => hash('sha256', 'inside-3'),
        'reported_at' => now()->subMinutes(15),
    ]);
    SupplyReport::factory()->for($area)->none()->create([
        'device_hash' => hash('sha256', 'outside-1'),
        'reported_at' => $justOutside,
    ]);

    $response = $this->getJson(route('api.areas.index'));

    $response->assertOk()
        ->assertJsonPath('data.0.summary.came_count', 3)
        ->assertJsonPath('data.0.summary.none_count', 0)
        ->assertJsonPath('data.0.summary.distinct_device_count', 3)
        ->assertJsonPath('data.0.summary.signal', 'flowing')
        ->assertJsonPath('data.0.summary.latest_reported_at', now()->subMinutes(15)->toIso8601String());
});

test('reports not_enough_reports for 2 distinct devices even with multiple reports and resolves at 3 devices', function () {
    $area = Area::factory()->create(['name' => 'Malir']);
    $deviceOne = hash('sha256', 'device-1');
    $deviceTwo = hash('sha256', 'device-2');
    $deviceThree = hash('sha256', 'device-3');

    SupplyReport::factory()->count(3)->for($area)->came()->create([
        'device_hash' => $deviceOne,
        'reported_at' => now()->subMinutes(30),
    ]);
    SupplyReport::factory()->count(2)->for($area)->came()->create([
        'device_hash' => $deviceTwo,
        'reported_at' => now()->subMinutes(20),
    ]);

    $withTwoDevices = $this->getJson(route('api.areas.index'));
    $withTwoDevices->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 5)
        ->assertJsonPath('data.0.summary.distinct_device_count', 2)
        ->assertJsonPath('data.0.summary.signal', 'not_enough_reports');

    SupplyReport::factory()->for($area)->came()->create([
        'device_hash' => $deviceThree,
        'reported_at' => now()->subMinutes(5),
    ]);

    $withThreeDevices = $this->getJson(route('api.areas.index'));
    $withThreeDevices->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 6)
        ->assertJsonPath('data.0.summary.distinct_device_count', 3)
        ->assertJsonPath('data.0.summary.signal', 'flowing');
});

test('excludes demo reports when include_demo is false and flags has_demo_reports accurately', function () {
    $area = Area::factory()->create(['name' => 'PECHS']);
    SupplyReport::factory()->for($area)->demo()->came()->create([
        'device_hash' => hash('sha256', 'demo-1'),
        'reported_at' => now()->subHour(),
    ]);
    SupplyReport::factory()->for($area)->none()->create([
        'device_hash' => hash('sha256', 'live-1'),
        'reported_at' => now()->subMinutes(30),
    ]);

    $withDemo = $this->getJson(route('api.areas.index', ['include_demo' => 1]));
    $withoutDemo = $this->getJson(route('api.areas.index', ['include_demo' => 0]));

    $withDemo->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 2)
        ->assertJsonPath('data.0.summary.has_demo_reports', true)
        ->assertJsonPath('data.0.summary.signal', 'not_enough_reports');

    $withoutDemo->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 1)
        ->assertJsonPath('data.0.summary.none_count', 1)
        ->assertJsonPath('data.0.summary.has_demo_reports', false)
        ->assertJsonPath('data.0.summary.signal', 'not_enough_reports');
});

test('shows a single area with recent reports and omits device_hash', function () {
    $area = Area::factory()->create();
    SupplyReport::factory()->count(2)->for($area)->came()->create(['reported_at' => now()->subHour()]);

    $response = $this->getJson(route('api.areas.show', $area));

    $response->assertOk()
        ->assertJsonPath('data.id', $area->id)
        ->assertJsonPath('data.summary.came_count', 2)
        ->assertJsonCount(2, 'data.recent_reports')
        ->assertJsonMissingPath('data.recent_reports.0.device_hash');
});

test('returns 404 when requesting a missing area', function () {
    $this->getJson('/api/areas/99999')->assertNotFound();
});

test('three rotated device IDs from one IP stay not_enough_reports until a device from another IP reports', function () {
    $area = Area::factory()->create(['name' => 'Clifton']);
    $sameIpHash = hash('sha256', 'ip:198.51.100.10');
    $otherIpHash = hash('sha256', 'ip:203.0.113.25');

    for ($i = 1; $i <= 3; $i++) {
        SupplyReport::factory()->for($area)->came()->create([
            'device_hash' => hash('sha256', "rotated-device-{$i}"),
            'ip_hash' => $sameIpHash,
            'reported_at' => now()->subMinutes(30 - $i),
        ]);
    }

    $singleIp = $this->getJson(route('api.areas.index'));
    $singleIp->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 3)
        ->assertJsonPath('data.0.summary.distinct_device_count', 2)
        ->assertJsonPath('data.0.summary.effective_came_count', 2)
        ->assertJsonPath('data.0.summary.signal', 'not_enough_reports');

    SupplyReport::factory()->for($area)->came()->create([
        'device_hash' => hash('sha256', 'other-ip-device'),
        'ip_hash' => $otherIpHash,
        'reported_at' => now()->subMinutes(5),
    ]);

    $twoIps = $this->getJson(route('api.areas.index'));
    $twoIps->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 4)
        ->assertJsonPath('data.0.summary.distinct_device_count', 3)
        ->assertJsonPath('data.0.summary.effective_came_count', 3)
        ->assertJsonPath('data.0.summary.signal', 'flowing');
});

test('per-IP cap applies to majority voting and respects configurable cap', function () {
    $area = Area::factory()->create(['name' => 'Saddar']);
    $attackerIp = hash('sha256', 'ip:198.51.100.77');
    $otherIp = hash('sha256', 'ip:203.0.113.88');

    for ($i = 1; $i <= 5; $i++) {
        SupplyReport::factory()->for($area)->none()->create([
            'device_hash' => hash('sha256', "attacker-{$i}"),
            'ip_hash' => $attackerIp,
            'reported_at' => now()->subMinutes(40 - $i),
        ]);
    }

    for ($i = 1; $i <= 2; $i++) {
        SupplyReport::factory()->for($area)->came()->create([
            'device_hash' => hash('sha256', "resident-{$i}"),
            'ip_hash' => $otherIp,
            'reported_at' => now()->subMinutes(10 - $i),
        ]);
    }

    $this->getJson(route('api.areas.index'))
        ->assertOk()
        ->assertJsonPath('data.0.summary.effective_none_count', 2)
        ->assertJsonPath('data.0.summary.effective_came_count', 2)
        ->assertJsonPath('data.0.summary.distinct_device_count', 4)
        ->assertJsonPath('data.0.summary.signal', 'mixed');

    config()->set('paani.supply_max_devices_per_ip', 1);

    $this->getJson(route('api.areas.index'))
        ->assertOk()
        ->assertJsonPath('data.0.summary.effective_none_count', 1)
        ->assertJsonPath('data.0.summary.effective_came_count', 1)
        ->assertJsonPath('data.0.summary.distinct_device_count', 2)
        ->assertJsonPath('data.0.summary.signal', 'not_enough_reports');
});
