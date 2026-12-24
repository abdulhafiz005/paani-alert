<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;

test('lists leak tickets newest first and filters by status', function () {
    $olderOpen = LeakTicket::factory()->create(['first_seen_at' => now()->subDays(2)]);
    $newerOpen = LeakTicket::factory()->create(['first_seen_at' => now()->subHour()]);
    LeakTicket::factory()->resolved()->create(['first_seen_at' => now()->subMinutes(10)]);

    $allResponse = $this->getJson(route('api.leak-tickets.index'));
    $openResponse = $this->getJson(route('api.leak-tickets.index', ['status' => LeakTicketStatus::Open->value]));

    $allResponse->assertOk()->assertJsonCount(3, 'data');

    $openResponse->assertOk()->assertJsonCount(2, 'data');
    expect(collect($openResponse->json('data'))->pluck('id')->all())
        ->toBe([$newerOpen->id, $olderOpen->id]);
});

test('rejects invalid leak ticket status filters', function () {
    $this->getJson(route('api.leak-tickets.index', ['status' => 'invalid']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});

test('shows a single leak ticket with its reports and omits device_hash', function () {
    $ticket = LeakTicket::factory()->create(['report_count' => 2]);
    LeakReport::factory()->count(2)->for($ticket)->create();

    $response = $this->getJson(route('api.leak-tickets.show', $ticket));

    $response->assertOk()
        ->assertJsonPath('data.id', $ticket->id)
        ->assertJsonPath('data.report_count', 2)
        ->assertJsonCount(2, 'data.reports')
        ->assertJsonMissingPath('data.reports.0.device_hash');

    expect($response->json('data.reports.0.photo_url'))->toContain('/storage/leaks/');
});

test('returns 404 when requesting a missing leak ticket', function () {
    $this->getJson('/api/leak-tickets/99999')->assertNotFound();
});
