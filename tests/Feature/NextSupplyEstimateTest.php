<?php

use App\Models\Area;
use App\Models\SupplyReport;
use Carbon\CarbonImmutable;

/**
 * Create a confirmed supply event (3 distinct devices from 3 distinct IPs) starting at $start.
 */
function seedSupplyEvent(Area $area, CarbonImmutable $start, string $tag, bool $isDemo = false): void
{
    for ($i = 0; $i < 3; $i++) {
        SupplyReport::factory()->for($area)->came()->create([
            'reported_at' => $start->addMinutes($i * 20),
            'device_hash' => hash('sha256', "{$tag}-device-{$i}"),
            'ip_hash' => hash('sha256', "ip:{$tag}-{$i}"),
            'is_demo' => $isDemo,
        ]);
    }
}

test('returns no estimate with 3 events and produces an estimate with 4 events', function () {
    $now = CarbonImmutable::parse('2026-12-25 06:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'Clifton']);

    seedSupplyEvent($area, $now->subHours(50), 'ev1');
    seedSupplyEvent($area, $now->subHours(26), 'ev2');
    seedSupplyEvent($area, $now->subHours(2), 'ev3');

    $withThree = $this->getJson(route('api.areas.show', $area));
    $withThree->assertOk()
        ->assertJsonPath('data.estimate.status', 'insufficient_events')
        ->assertJsonPath('data.estimate.event_count', 3)
        ->assertJsonPath('data.estimate.min_events', 4)
        ->assertJsonPath('data.estimate.window_start_at', null)
        ->assertJsonPath('data.estimate.window_end_at', null);

    seedSupplyEvent($area, $now->subHours(74), 'ev0');

    $withFour = $this->getJson(route('api.areas.show', $area));
    $withFour->assertOk()
        ->assertJsonPath('data.estimate.status', 'estimated')
        ->assertJsonPath('data.estimate.event_count', 4)
        ->assertJsonPath('data.estimate.median_gap_hours', 24)
        ->assertJsonPath('data.estimate.confidence', 'high')
        ->assertJsonPath('data.estimate.is_overdue', false)
        ->assertJsonPath('data.estimate.uses_demo_data', false);
});

test('computes the median gap accurately for both odd and even gap counts', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $oddArea = Area::factory()->create(['name' => 'OddGapArea']);
    // 4 events -> 3 gaps: 18h, 24h, 48h -> sorted [18, 24, 48] -> median 24h
    $latestOdd = $now->subHours(2);
    seedSupplyEvent($oddArea, $latestOdd->subHours(90), 'odd0');
    seedSupplyEvent($oddArea, $latestOdd->subHours(72), 'odd1');
    seedSupplyEvent($oddArea, $latestOdd->subHours(48), 'odd2');
    seedSupplyEvent($oddArea, $latestOdd, 'odd3');

    $evenArea = Area::factory()->create(['name' => 'EvenGapArea']);
    // 5 events -> 4 gaps: 12h, 20h, 28h, 40h -> sorted [12, 20, 28, 40] -> median 24h
    $latestEven = $now->subHours(2);
    seedSupplyEvent($evenArea, $latestEven->subHours(100), 'even0');
    seedSupplyEvent($evenArea, $latestEven->subHours(88), 'even1');
    seedSupplyEvent($evenArea, $latestEven->subHours(68), 'even2');
    seedSupplyEvent($evenArea, $latestEven->subHours(40), 'even3');
    seedSupplyEvent($evenArea, $latestEven, 'even4');

    $this->getJson(route('api.areas.show', $oddArea))
        ->assertOk()
        ->assertJsonPath('data.estimate.median_gap_hours', 24)
        ->assertJsonPath('data.estimate.confidence', 'medium');

    $this->getJson(route('api.areas.show', $evenArea))
        ->assertOk()
        ->assertJsonPath('data.estimate.median_gap_hours', 24)
        ->assertJsonPath('data.estimate.confidence', 'medium');
});

test('enforces the 3-hour event grouping boundary and never double-counts reports', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $exactBoundary = Area::factory()->create(['name' => 'Exact3h']);
    $base = $now->subHours(10);

    // Exactly 3 hours apart: valid single event.
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base, 'device_hash' => hash('sha256', 'b1')]);
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base->addHour(), 'device_hash' => hash('sha256', 'b2')]);
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base->addHours(3), 'device_hash' => hash('sha256', 'b3')]);
    // Extra reports inside the same window must not create a second event.
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base->addMinutes(15), 'device_hash' => hash('sha256', 'b4')]);
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base->addMinutes(30), 'device_hash' => hash('sha256', 'b5')]);
    SupplyReport::factory()->for($exactBoundary)->came()->create(['reported_at' => $base->addMinutes(45), 'device_hash' => hash('sha256', 'b6')]);

    $outsideBoundary = Area::factory()->create(['name' => 'Outside3h']);
    SupplyReport::factory()->for($outsideBoundary)->came()->create(['reported_at' => $base, 'device_hash' => hash('sha256', 'o1')]);
    SupplyReport::factory()->for($outsideBoundary)->came()->create(['reported_at' => $base->addHour(), 'device_hash' => hash('sha256', 'o2')]);
    SupplyReport::factory()->for($outsideBoundary)->came()->create(['reported_at' => $base->addHours(3)->addSecond(), 'device_hash' => hash('sha256', 'o3')]);

    $this->getJson(route('api.areas.show', $exactBoundary))
        ->assertOk()
        ->assertJsonPath('data.estimate.event_count', 1)
        ->assertJsonCount(1, 'data.history_14d');

    $this->getJson(route('api.areas.show', $outsideBoundary))
        ->assertOk()
        ->assertJsonPath('data.estimate.event_count', 0)
        ->assertJsonCount(0, 'data.history_14d');
});

test('applies the per-IP cap when detecting supply events', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'IpCapEvents']);
    $start = $now->subHours(10);
    $sharedIp = hash('sha256', 'ip:198.51.100.50');

    // 3 rotated devices from the same IP cap to 2 -> NOT a valid event.
    for ($i = 0; $i < 3; $i++) {
        SupplyReport::factory()->for($area)->came()->create([
            'reported_at' => $start->addMinutes($i * 15),
            'device_hash' => hash('sha256', "same-ip-dev-{$i}"),
            'ip_hash' => $sharedIp,
        ]);
    }

    $this->getJson(route('api.areas.show', $area))
        ->assertOk()
        ->assertJsonPath('data.estimate.event_count', 0);

    // One device from another IP pushes effective devices to 3 -> valid event.
    SupplyReport::factory()->for($area)->came()->create([
        'reported_at' => $start->addMinutes(50),
        'device_hash' => hash('sha256', 'other-ip-dev'),
        'ip_hash' => hash('sha256', 'ip:203.0.113.50'),
    ]);

    $this->getJson(route('api.areas.show', $area))
        ->assertOk()
        ->assertJsonPath('data.estimate.event_count', 1)
        ->assertJsonPath('data.history_14d.0.device_count', 3);
});

test('marks missed estimates as overdue without rolling the window forward', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'OverdueArea']);
    // 4 events spaced 24h apart, latest was 48h ago -> expected 24h ago (window ended ~23h ago).
    $latest = $now->subHours(48);
    seedSupplyEvent($area, $latest->subHours(72), 'ov0');
    seedSupplyEvent($area, $latest->subHours(48), 'ov1');
    seedSupplyEvent($area, $latest->subHours(24), 'ov2');
    seedSupplyEvent($area, $latest, 'ov3');

    $expectedWindowStart = $latest->addHours(24)->subHour()->toIso8601String();
    $expectedWindowEnd = $latest->addHours(24)->addHour()->toIso8601String();

    $this->getJson(route('api.areas.show', $area))
        ->assertOk()
        ->assertJsonPath('data.estimate.status', 'overdue')
        ->assertJsonPath('data.estimate.is_overdue', true)
        ->assertJsonPath('data.estimate.window_start_at', $expectedWindowStart)
        ->assertJsonPath('data.estimate.window_end_at', $expectedWindowEnd);
});

test('excludes demo events when include_demo=0 and labels demo-based estimates', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'DemoArea']);
    seedSupplyEvent($area, $now->subHours(74), 'demo0', isDemo: true);
    seedSupplyEvent($area, $now->subHours(50), 'demo1', isDemo: true);
    seedSupplyEvent($area, $now->subHours(26), 'demo2', isDemo: true);
    seedSupplyEvent($area, $now->subHours(2), 'demo3', isDemo: true);

    $this->getJson(route('api.areas.show', ['area' => $area, 'include_demo' => 1]))
        ->assertOk()
        ->assertJsonPath('data.estimate.status', 'estimated')
        ->assertJsonPath('data.estimate.uses_demo_data', true)
        ->assertJsonPath('data.history_14d.0.has_demo_reports', true);

    $this->getJson(route('api.areas.show', ['area' => $area, 'include_demo' => 0]))
        ->assertOk()
        ->assertJsonPath('data.estimate.status', 'insufficient_events')
        ->assertJsonPath('data.estimate.event_count', 0)
        ->assertJsonPath('data.estimate.uses_demo_data', false)
        ->assertJsonCount(0, 'data.history_14d');
});

test('keeps UTC storage unchanged while displaying estimate ranges in Asia/Karachi timezone', function () {
    $now = CarbonImmutable::parse('2026-12-25 06:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'TimezoneArea']);
    // Latest event at 2026-12-25 04:00 UTC (09:00 PKT) -> predicted 2026-12-26 04:00 UTC (09:00 PKT).
    // High confidence range (+-60m): 03:00-05:00 UTC = 08:00-10:00 PKT.
    $latest = CarbonImmutable::parse('2026-12-25 04:00:00', 'UTC');
    seedSupplyEvent($area, $latest->subHours(72), 'tz0');
    seedSupplyEvent($area, $latest->subHours(48), 'tz1');
    seedSupplyEvent($area, $latest->subHours(24), 'tz2');
    seedSupplyEvent($area, $latest, 'tz3');

    $response = $this->getJson(route('api.areas.show', $area))->assertOk();

    expect(config('app.timezone'))->toBe('UTC');
    $response->assertJsonPath('data.estimate.timezone', 'Asia/Karachi')
        ->assertJsonPath('data.estimate.window_start_at', '2026-12-26T03:00:00+00:00')
        ->assertJsonPath('data.estimate.window_end_at', '2026-12-26T05:00:00+00:00')
        ->assertJsonPath('data.estimate.window_start_local', '2026-12-26T08:00:00+05:00')
        ->assertJsonPath('data.estimate.window_end_local', '2026-12-26T10:00:00+05:00')
        ->assertJsonPath('data.estimate.display_range', 'Sat 26 Dec, 8:00 AM – 10:00 AM PKT')
        ->assertJsonPath('data.history_14d.0.display_time', '9:00 AM PKT');
});

test('uses events up to 30 days for estimates while limiting history_14d to 14 days', function () {
    $now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($now);

    $area = Area::factory()->create(['name' => 'WindowSplit']);
    // Event at 32 days ago ignored; 25d, 20d, 10d, 2d counted (4 events); only 10d and 2d in history_14d.
    seedSupplyEvent($area, $now->subDays(32), 'old32');
    seedSupplyEvent($area, $now->subDays(25), 'ev25');
    seedSupplyEvent($area, $now->subDays(20), 'ev20');
    seedSupplyEvent($area, $now->subDays(10), 'ev10');
    seedSupplyEvent($area, $now->subDays(2), 'ev2');

    $this->getJson(route('api.areas.show', $area))
        ->assertOk()
        ->assertJsonPath('data.estimate.event_count', 4)
        ->assertJsonCount(2, 'data.history_14d');
});
