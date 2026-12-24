<?php

use Illuminate\Support\Facades\Schema;

test('all data layer tables have the expected columns', function (string $table, array $columns) {
    expect(Schema::hasTable($table))->toBeTrue()
        ->and(Schema::hasColumns($table, $columns))->toBeTrue();
})->with([
    'areas' => ['areas', ['id', 'name', 'name_ur', 'lat', 'lng', 'created_at', 'updated_at']],
    'supply_reports' => ['supply_reports', ['id', 'area_id', 'status', 'reported_at', 'device_hash', 'ip_hash', 'is_demo', 'created_at', 'updated_at']],
    'leak_tickets' => ['leak_tickets', ['id', 'lat', 'lng', 'status', 'report_count', 'first_seen_at', 'created_at', 'updated_at']],
    'leak_reports' => ['leak_reports', ['id', 'leak_ticket_id', 'photo_path', 'note', 'lat', 'lng', 'device_hash', 'created_at', 'updated_at']],
]);

test('tables define the expected unique and composite indexes', function () {
    $areaIndexes = collect(Schema::getIndexes('areas'));
    $supplyIndexes = collect(Schema::getIndexes('supply_reports'))->pluck('columns')->all();
    $ticketIndexes = collect(Schema::getIndexes('leak_tickets'))->pluck('columns')->all();
    $reportIndexes = collect(Schema::getIndexes('leak_reports'))->pluck('columns')->all();

    expect($areaIndexes->firstWhere('columns', ['name'])['unique'] ?? false)->toBeTrue()
        ->and($supplyIndexes)->toContain(['area_id', 'reported_at'])
        ->and($supplyIndexes)->toContain(['area_id', 'device_hash', 'reported_at'])
        ->and($supplyIndexes)->toContain(['area_id', 'ip_hash', 'reported_at'])
        ->and($supplyIndexes)->toContain(['is_demo', 'reported_at'])
        ->and($ticketIndexes)->toContain(['status', 'first_seen_at'])
        ->and($ticketIndexes)->toContain(['lat', 'lng'])
        ->and($reportIndexes)->toContain(['leak_ticket_id', 'created_at'])
        ->and($reportIndexes)->toContain(['device_hash', 'created_at']);
});

test('tables define cascading foreign key constraints', function () {
    $supplyForeignKeys = Schema::getForeignKeys('supply_reports');
    $reportForeignKeys = Schema::getForeignKeys('leak_reports');

    expect($supplyForeignKeys)->toHaveCount(1)
        ->and($supplyForeignKeys[0]['columns'])->toBe(['area_id'])
        ->and($supplyForeignKeys[0]['foreign_table'])->toBe('areas')
        ->and(strtolower($supplyForeignKeys[0]['on_delete']))->toBe('cascade')
        ->and($reportForeignKeys)->toHaveCount(1)
        ->and($reportForeignKeys[0]['columns'])->toBe(['leak_ticket_id'])
        ->and($reportForeignKeys[0]['foreign_table'])->toBe('leak_tickets')
        ->and(strtolower($reportForeignKeys[0]['on_delete']))->toBe('cascade');
});
