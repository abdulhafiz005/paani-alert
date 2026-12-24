<?php

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('a supply report belongs to an area', function () {
    $area = Area::factory()->create();
    $report = SupplyReport::factory()->for($area)->create();

    expect($report->area)->toBeInstanceOf(Area::class)
        ->and($report->area->is($area))->toBeTrue();
});

test('status is cast to SupplyStatus enum and persisted as its string value', function (SupplyStatus $status) {
    $report = SupplyReport::factory()->create([
        'status' => $status,
    ])->fresh();

    $rawStatus = DB::table('supply_reports')->where('id', $report->id)->value('status');

    expect($report->status)->toBe($status)
        ->and($rawStatus)->toBe($status->value);
})->with([
    'came' => SupplyStatus::Came,
    'none' => SupplyStatus::None,
]);

test('reported_at is cast to CarbonImmutable and is_demo is cast to boolean', function () {
    $timestamp = '2026-12-24 14:30:00';
    $report = SupplyReport::factory()->demo()->create([
        'reported_at' => $timestamp,
    ])->fresh();

    expect($report->reported_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($report->reported_at->toDateTimeString())->toBe($timestamp)
        ->and($report->is_demo)->toBeTrue();
});

test('is_demo defaults to false at the database level', function () {
    $area = Area::factory()->create();

    $id = DB::table('supply_reports')->insertGetId([
        'area_id' => $area->id,
        'status' => SupplyStatus::Came->value,
        'reported_at' => now(),
        'device_hash' => hash('sha256', 'device-1'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = SupplyReport::findOrFail($id);

    expect($report->is_demo)->toBeFalse();
});

test('factory states produce came, none, and demo supply reports', function () {
    $cameReport = SupplyReport::factory()->came()->create();
    $noneReport = SupplyReport::factory()->none()->create();
    $demoReport = SupplyReport::factory()->demo()->create();

    expect($cameReport->status)->toBe(SupplyStatus::Came)
        ->and($cameReport->is_demo)->toBeFalse()
        ->and($noneReport->status)->toBe(SupplyStatus::None)
        ->and($demoReport->is_demo)->toBeTrue();
});

test('foreign key constraint rejects supply reports referencing a missing area', function () {
    expect(fn () => DB::table('supply_reports')->insert([
        'area_id' => 99999,
        'status' => SupplyStatus::Came->value,
        'reported_at' => now(),
        'device_hash' => hash('sha256', 'device-missing-area'),
        'is_demo' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
