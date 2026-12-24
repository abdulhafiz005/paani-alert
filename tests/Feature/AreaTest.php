<?php

use App\Models\Area;
use App\Models\SupplyReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('an area has many supply reports scoped to itself', function () {
    $area = Area::factory()->create();
    $otherArea = Area::factory()->create();

    $reports = SupplyReport::factory()->count(2)->for($area)->create();
    SupplyReport::factory()->for($otherArea)->create();

    $areaReports = $area->supplyReports;

    expect($areaReports)->toHaveCount(2)
        ->and($areaReports->pluck('id')->all())->toEqualCanonicalizing($reports->pluck('id')->all());
});

test('lat and lng are cast to floats with precision preserved', function () {
    $area = Area::factory()->create([
        'lat' => 24.8607123,
        'lng' => 67.0104456,
    ])->fresh();

    expect($area->lat)->toBeFloat()->toBe(24.8607123)
        ->and($area->lng)->toBeFloat()->toBe(67.0104456);
});

test('duplicate area names are rejected by the unique constraint', function () {
    Area::factory()->create(['name' => 'Clifton']);

    expect(fn () => Area::factory()->create(['name' => 'Clifton']))
        ->toThrow(QueryException::class);

    $this->assertDatabaseCount('areas', 1);
});

test('duplicate area names are rejected on direct database inserts', function () {
    DB::table('areas')->insert([
        'name' => 'Saddar',
        'name_ur' => 'صدر',
        'lat' => 24.8607,
        'lng' => 67.0104,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('areas')->insert([
        'name' => 'Saddar',
        'name_ur' => 'صدر',
        'lat' => 24.8607,
        'lng' => 67.0104,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('deleting an area cascades to its supply reports without affecting other areas', function () {
    $area = Area::factory()->create();
    $otherArea = Area::factory()->create();

    $areaReports = SupplyReport::factory()->count(2)->for($area)->create();
    $otherReport = SupplyReport::factory()->for($otherArea)->create();

    $area->delete();

    $this->assertModelMissing($area);
    foreach ($areaReports as $report) {
        $this->assertModelMissing($report);
    }
    $this->assertModelExists($otherArea);
    $this->assertModelExists($otherReport);
});
