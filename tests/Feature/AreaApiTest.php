<?php

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;

test('lists areas with 24-hour supply summaries and excludes older reports', function () {
    $flowingArea = Area::factory()->create(['name' => 'Clifton']);
    $dryArea = Area::factory()->create(['name' => 'Korangi']);
    $mixedArea = Area::factory()->create(['name' => 'Saddar']);
    $emptyArea = Area::factory()->create(['name' => 'Lyari']);

    SupplyReport::factory()->count(3)->for($flowingArea)->came()->create(['reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($flowingArea)->none()->create(['reported_at' => now()->subHours(2)]);
    SupplyReport::factory()->for($flowingArea)->none()->create(['reported_at' => now()->subHours(30)]);

    SupplyReport::factory()->count(3)->for($dryArea)->none()->create(['reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($dryArea)->came()->create(['reported_at' => now()->subHours(4)]);

    SupplyReport::factory()->for($mixedArea)->came()->create(['reported_at' => now()->subHours(3)]);
    SupplyReport::factory()->for($mixedArea)->none()->create(['reported_at' => now()->subMinute()]);

    $response = $this->getJson(route('api.areas.index'));

    $response->assertOk()
        ->assertJsonCount(4, 'data');

    $areas = collect($response->json('data'))->keyBy('name');

    expect($areas[$flowingArea->name]['summary'])->toMatchArray([
        'came_count' => 3,
        'none_count' => 1,
        'total_count' => 4,
        'signal' => 'flowing',
        'latest_status' => SupplyStatus::Came->value,
    ]);
    expect($areas[$dryArea->name]['summary'])->toMatchArray([
        'came_count' => 1,
        'none_count' => 3,
        'total_count' => 4,
        'signal' => 'dry',
        'latest_status' => SupplyStatus::None->value,
    ]);
    expect($areas[$mixedArea->name]['summary'])->toMatchArray([
        'came_count' => 1,
        'none_count' => 1,
        'total_count' => 2,
        'signal' => 'mixed',
        'latest_status' => SupplyStatus::None->value,
    ]);
    expect($areas[$emptyArea->name]['summary'])->toMatchArray([
        'came_count' => 0,
        'none_count' => 0,
        'total_count' => 0,
        'signal' => 'no_data',
        'latest_status' => null,
        'latest_reported_at' => null,
    ]);
});

test('excludes demo reports when include_demo is false', function () {
    $area = Area::factory()->create(['name' => 'PECHS']);
    SupplyReport::factory()->for($area)->demo()->came()->create(['reported_at' => now()->subHour()]);
    SupplyReport::factory()->for($area)->none()->create(['reported_at' => now()->subMinutes(30)]);

    $withDemo = $this->getJson(route('api.areas.index', ['include_demo' => 1]));
    $withoutDemo = $this->getJson(route('api.areas.index', ['include_demo' => 0]));

    $withDemo->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 2)
        ->assertJsonPath('data.0.summary.signal', 'mixed');

    $withoutDemo->assertOk()
        ->assertJsonPath('data.0.summary.total_count', 1)
        ->assertJsonPath('data.0.summary.none_count', 1)
        ->assertJsonPath('data.0.summary.signal', 'dry');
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
