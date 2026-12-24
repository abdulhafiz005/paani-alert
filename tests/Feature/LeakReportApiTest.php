<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('creates a new leak ticket and stores the photo when no nearby active ticket exists', function () {
    Storage::fake('public');

    $photo = UploadedFile::fake()->image('pipe-leak.jpg', 640, 480);

    $response = $this->withHeader('X-Device-Id', 'leak-device-1')
        ->postJson(route('api.leak-reports.store'), [
            'photo' => $photo,
            'note' => 'Broken valve near bus stop.',
            'lat' => 24.8607,
            'lng' => 67.0104,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.clustered', false)
        ->assertJsonPath('data.ticket.status', LeakTicketStatus::Open->value)
        ->assertJsonPath('data.ticket.report_count', 1)
        ->assertJsonPath('data.report.note', 'Broken valve near bus stop.')
        ->assertJsonMissingPath('data.report.device_hash');

    $report = LeakReport::firstOrFail();
    Storage::disk('public')->assertExists($report->photo_path);
});

test('clusters a leak report into a nearby open or in-progress ticket within 100 metres', function (LeakTicketStatus $status) {
    Storage::fake('public');

    $existingTicket = LeakTicket::factory()->create([
        'lat' => 24.9180,
        'lng' => 67.0971,
        'status' => $status,
        'report_count' => 2,
    ]);

    $response = $this->postJson(route('api.leak-reports.store'), [
        'photo' => UploadedFile::fake()->image('second-angle.jpg', 640, 480),
        'note' => null,
        'lat' => 24.9184,
        'lng' => 67.0971,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.clustered', true)
        ->assertJsonPath('data.ticket.id', $existingTicket->id)
        ->assertJsonPath('data.ticket.report_count', 3)
        ->assertJsonPath('data.report.note', null);

    $this->assertDatabaseCount('leak_tickets', 1);
    $this->assertDatabaseCount('leak_reports', 1);
})->with([
    'open' => LeakTicketStatus::Open,
    'in progress' => LeakTicketStatus::InProgress,
]);

test('creates a new ticket when nearby ticket is resolved or beyond clustering radius', function () {
    Storage::fake('public');

    LeakTicket::factory()->resolved()->create([
        'lat' => 24.9180,
        'lng' => 67.0971,
    ]);
    LeakTicket::factory()->create([
        'lat' => 24.9220,
        'lng' => 67.0971,
    ]);

    $response = $this->postJson(route('api.leak-reports.store'), [
        'photo' => UploadedFile::fake()->image('fresh-leak.jpg', 640, 480),
        'lat' => 24.9180,
        'lng' => 67.0971,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.clustered', false)
        ->assertJsonPath('data.ticket.report_count', 1);

    $this->assertDatabaseCount('leak_tickets', 3);
});

test('validates photo, note length, and Karachi bounds for leak reports', function () {
    Storage::fake('public');

    $this->postJson(route('api.leak-reports.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photo', 'lat', 'lng']);

    $this->postJson(route('api.leak-reports.store'), [
        'photo' => UploadedFile::fake()->create('script.txt', 10, 'text/plain'),
        'note' => str_repeat('a', 501),
        'lat' => 31.5204,
        'lng' => 74.3587,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photo', 'note', 'lat', 'lng']);
});

test('rate limits excessive leak report submissions per device', function () {
    Storage::fake('public');

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->withHeader('X-Device-Id', 'leak-spammer')
            ->postJson(route('api.leak-reports.store'), [
                'photo' => UploadedFile::fake()->image("leak-{$attempt}.jpg"),
                'lat' => 24.8607,
                'lng' => 67.0104,
            ])
            ->assertCreated();
    }

    $this->withHeader('X-Device-Id', 'leak-spammer')
        ->postJson(route('api.leak-reports.store'), [
            'photo' => UploadedFile::fake()->image('leak-blocked.jpg'),
            'lat' => 24.8607,
            'lng' => 67.0104,
        ])
        ->assertTooManyRequests();
});
