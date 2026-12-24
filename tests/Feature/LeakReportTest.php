<?php

use App\Models\LeakReport;
use App\Models\LeakTicket;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('a leak report belongs to a leak ticket', function () {
    $ticket = LeakTicket::factory()->create();
    $report = LeakReport::factory()->for($ticket)->create();

    expect($report->leakTicket)->toBeInstanceOf(LeakTicket::class)
        ->and($report->leakTicket->is($ticket))->toBeTrue();
});

test('note is nullable and persists text when provided', function () {
    $reportWithoutNote = LeakReport::factory()->withoutNote()->create()->fresh();
    $reportWithNote = LeakReport::factory()->create([
        'note' => 'Main line burst near the corner shop.',
    ])->fresh();

    expect($reportWithoutNote->note)->toBeNull()
        ->and($reportWithNote->note)->toBe('Main line burst near the corner shop.');
});

test('lat and lng are cast to floats with precision preserved', function () {
    $report = LeakReport::factory()->create([
        'lat' => 24.8138111,
        'lng' => 67.0300222,
    ])->fresh();

    expect($report->lat)->toBeFloat()->toBe(24.8138111)
        ->and($report->lng)->toBeFloat()->toBe(67.0300222);
});

test('foreign key constraint rejects leak reports referencing a missing ticket', function () {
    expect(fn () => DB::table('leak_reports')->insert([
        'leak_ticket_id' => 99999,
        'photo_path' => 'leaks/orphan.jpg',
        'note' => null,
        'lat' => 24.8138,
        'lng' => 67.0300,
        'device_hash' => hash('sha256', 'device-missing-ticket'),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
