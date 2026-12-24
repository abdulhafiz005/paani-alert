<?php

use App\Models\Area;
use Database\Seeders\AreaSeeder;
use Database\Seeders\DatabaseSeeder;

test('area seeder inserts 12 Karachi areas with Urdu names and valid coordinates', function () {
    $this->seed(AreaSeeder::class);

    $areas = Area::all();

    expect($areas)->toHaveCount(12)
        ->and($areas->pluck('name')->unique())->toHaveCount(12);

    foreach ($areas as $area) {
        expect($area->name_ur)->not->toBeEmpty()
            ->and($area->lat)->toBeGreaterThanOrEqual(24.7)->toBeLessThanOrEqual(25.2)
            ->and($area->lng)->toBeGreaterThanOrEqual(66.8)->toBeLessThanOrEqual(67.4);
    }
});

test('running area seeder twice does not create duplicates', function () {
    $this->seed(AreaSeeder::class);
    $firstIds = Area::query()->orderBy('id')->pluck('id')->all();

    $this->seed(AreaSeeder::class);
    $secondIds = Area::query()->orderBy('id')->pluck('id')->all();

    $this->assertDatabaseCount('areas', 12);
    expect($secondIds)->toBe($firstIds);
});

test('running area seeder updates changed metadata for an existing area without duplicating', function () {
    $existing = Area::factory()->create([
        'name' => 'Clifton',
        'name_ur' => 'old value',
        'lat' => 24.0,
        'lng' => 67.0,
    ]);

    $this->seed(AreaSeeder::class);

    $refreshed = $existing->fresh();

    $this->assertDatabaseCount('areas', 12);
    expect($refreshed->name_ur)->toBe('کلفٹن')
        ->and($refreshed->lat)->toBe(24.8138)
        ->and($refreshed->lng)->toBe(67.03);
});

test('running database seeder twice completes cleanly with 12 areas', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('areas', 12);
});
