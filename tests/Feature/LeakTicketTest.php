<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('a leak ticket has many leak reports scoped to itself', function () {
    $ticket = LeakTicket::factory()->create();
    $otherTicket = LeakTicket::factory()->create();

    $reports = LeakReport::factory()->count(2)->for($ticket)->create();
    LeakReport::factory()->for($otherTicket)->create();

    $ticketReports = $ticket->leakReports;

    expect($ticketReports)->toHaveCount(2)
        ->and($ticketReports->pluck('id')->all())->toEqualCanonicalizing($reports->pluck('id')->all());
});

test('status is cast to LeakTicketStatus enum and persisted as its string value', function (LeakTicketStatus $status) {
    $ticket = LeakTicket::factory()->create([
        'status' => $status,
    ])->fresh();

    $rawStatus = DB::table('leak_tickets')->where('id', $ticket->id)->value('status');

    expect($ticket->status)->toBe($status)
        ->and($rawStatus)->toBe($status->value);
})->with([
    'open' => LeakTicketStatus::Open,
    'in progress' => LeakTicketStatus::InProgress,
    'resolved' => LeakTicketStatus::Resolved,
]);

test('status defaults to open and report_count defaults to 1 at the database level', function () {
    $id = DB::table('leak_tickets')->insertGetId([
        'lat' => 24.8607,
        'lng' => 67.0104,
        'first_seen_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ticket = LeakTicket::findOrFail($id);

    expect($ticket->status)->toBe(LeakTicketStatus::Open)
        ->and($ticket->report_count)->toBeInt()->toBe(1);
});

test('coordinates, report_count, and first_seen_at are cast properly', function () {
    $firstSeen = '2026-12-20 08:15:00';
    $ticket = LeakTicket::factory()->create([
        'lat' => 24.9180123,
        'lng' => 67.0971456,
        'report_count' => '4',
        'first_seen_at' => $firstSeen,
    ])->fresh();

    expect($ticket->lat)->toBeFloat()->toBe(24.9180123)
        ->and($ticket->lng)->toBeFloat()->toBe(67.0971456)
        ->and($ticket->report_count)->toBeInt()->toBe(4)
        ->and($ticket->first_seen_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($ticket->first_seen_at->toDateTimeString())->toBe($firstSeen);
});

test('factory states produce in-progress and resolved leak tickets', function () {
    $inProgressTicket = LeakTicket::factory()->inProgress()->create();
    $resolvedTicket = LeakTicket::factory()->resolved()->create();

    expect($inProgressTicket->status)->toBe(LeakTicketStatus::InProgress)
        ->and($resolvedTicket->status)->toBe(LeakTicketStatus::Resolved);
});

test('deleting a leak ticket cascades to its leak reports without affecting other tickets', function () {
    $ticket = LeakTicket::factory()->create();
    $otherTicket = LeakTicket::factory()->create();

    $ticketReports = LeakReport::factory()->count(2)->for($ticket)->create();
    $otherReport = LeakReport::factory()->for($otherTicket)->create();

    $ticket->delete();

    $this->assertModelMissing($ticket);
    foreach ($ticketReports as $report) {
        $this->assertModelMissing($report);
    }
    $this->assertModelExists($otherTicket);
    $this->assertModelExists($otherReport);
});
