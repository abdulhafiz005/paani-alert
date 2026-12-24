<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Support\DeviceHash;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Build a minimal JPEG containing an EXIF APP1 segment with Orientation and GPS tags.
 */
function createJpegWithExifGpsAndOrientation(int $width, int $height, int $orientation): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    $blue = imagecolorallocate($image, 12, 120, 210);
    imagefill($image, 0, 0, $blue !== false ? $blue : 0);

    ob_start();
    imagejpeg($image, null, 90);
    $rawJpeg = (string) ob_get_clean();
    imagedestroy($image);

    // Build little-endian TIFF header + IFD0 (Orientation + GPS IFD pointer) + GPS IFD (lat/lng).
    $tiffHeader = 'II'.pack('v', 42).pack('V', 8);

    // IFD0 has 3 entries: Make (0x010F), Orientation (0x0112), GPSInfoIFDPointer (0x8825)
    $makeValue = "SECRET-CAMERA-MODEL\0";
    $ifd0Count = 3;
    $ifd0Offset = 8;
    $ifd0Size = 2 + ($ifd0Count * 12) + 4;
    $makeOffset = $ifd0Offset + $ifd0Size;
    $gpsIfdOffset = $makeOffset + strlen($makeValue);

    $ifd0 = pack('v', $ifd0Count)
        .pack('vvVV', 0x010F, 2, strlen($makeValue), $makeOffset)
        .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
        .pack('vvVV', 0x8825, 4, 1, $gpsIfdOffset)
        .pack('V', 0);

    // GPS IFD has 4 entries: GPSLatitudeRef, GPSLatitude, GPSLongitudeRef, GPSLongitude
    $gpsCount = 4;
    $gpsSize = 2 + ($gpsCount * 12) + 4;
    $gpsLatOffset = $gpsIfdOffset + $gpsSize;
    $gpsLngOffset = $gpsLatOffset + 24;

    $gpsIfd = pack('v', $gpsCount)
        .pack('vvVa4', 0x0001, 2, 2, "N\0\0\0")
        .pack('vvVV', 0x0002, 5, 3, $gpsLatOffset)
        .pack('vvVa4', 0x0003, 2, 2, "E\0\0\0")
        .pack('vvVV', 0x0004, 5, 3, $gpsLngOffset)
        .pack('V', 0);

    $gpsLatData = pack('VVVVVV', 24, 1, 51, 1, 38, 1);
    $gpsLngData = pack('VVVVVV', 67, 1, 1, 1, 48, 1);

    $exifPayload = "Exif\0\0".$tiffHeader.$ifd0.$makeValue.$gpsIfd.$gpsLatData.$gpsLngData;
    $app1Segment = "\xFF\xE1".pack('n', strlen($exifPayload) + 2).$exifPayload;

    // Insert APP1 segment right after the JPEG SOI marker (FF D8).
    $jpegWithExif = substr($rawJpeg, 0, 2).$app1Segment.substr($rawJpeg, 2);

    $tmpPath = tempnam(sys_get_temp_dir(), 'paani_exif_');
    if ($tmpPath === false) {
        throw new RuntimeException('Could not allocate temporary file.');
    }

    file_put_contents($tmpPath, $jpegWithExif);

    return new UploadedFile($tmpPath, 'leak-gps.jpg', 'image/jpeg', null, true);
}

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

test('strips EXIF and GPS metadata from uploaded leak photos while preserving orientation', function () {
    Storage::fake('public');

    $photoWithGps = createJpegWithExifGpsAndOrientation(40, 20, 6);
    $inputExif = @exif_read_data($photoWithGps->getRealPath());

    expect($inputExif)->toBeArray()
        ->and($inputExif['Orientation'] ?? null)->toBe(6)
        ->and($inputExif['GPSLatitude'] ?? null)->not->toBeNull();

    $response = $this->postJson(route('api.leak-reports.store'), [
        'photo' => $photoWithGps,
        'note' => 'Photo taken from phone with GPS enabled.',
        'lat' => 24.8607,
        'lng' => 67.0104,
    ]);

    $response->assertCreated();

    $report = LeakReport::firstOrFail();
    $storedPath = Storage::disk('public')->path($report->photo_path);
    $storedBytes = Storage::disk('public')->get($report->photo_path);
    $storedExif = @exif_read_data($storedPath);
    $dimensions = getimagesize($storedPath);

    expect($storedBytes)->not->toContain('SECRET-CAMERA-MODEL')
        ->and($storedExif === false || ! isset($storedExif['GPSLatitude']))->toBeTrue()
        ->and($storedExif === false || ! isset($storedExif['GPSLongitude']))->toBeTrue()
        ->and($storedExif === false || ! isset($storedExif['Orientation']))->toBeTrue()
        ->and($dimensions)->toBeArray()
        ->and($dimensions[0])->toBe(20)
        ->and($dimensions[1])->toBe(40);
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

test('rotating X-Device-Id cannot bypass the configurable IP-only leak rate limit', function () {
    Storage::fake('public');
    config()->set('paani.rate_limits.leak_per_ip_per_minute', 2);

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Device-Id', "leak-spoof-{$attempt}")
            ->postJson(route('api.leak-reports.store'), [
                'photo' => UploadedFile::fake()->image("leak-{$attempt}.jpg"),
                'lat' => 24.8607,
                'lng' => 67.0104,
            ])
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->withHeader('X-Device-Id', 'leak-spoof-3')
        ->postJson(route('api.leak-reports.store'), [
            'photo' => UploadedFile::fake()->image('leak-3.jpg'),
            'lat' => 24.8607,
            'lng' => 67.0104,
        ])
        ->assertTooManyRequests();
});

test('stores an HMAC hash of the reporter IP on leak reports and never returns it', function () {
    Storage::fake('public');

    $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
        ->withHeader('X-Device-Id', 'leak-ip-device')
        ->postJson(route('api.leak-reports.store'), [
            'photo' => UploadedFile::fake()->image('pipe-leak.jpg', 640, 480),
            'lat' => 24.8607,
            'lng' => 67.0104,
        ])
        ->assertCreated()
        ->assertJsonMissingPath('data.report.ip_hash');

    $report = LeakReport::firstOrFail();

    expect($report->ip_hash)->toBe(DeviceHash::makeIp('203.0.113.77'))
        ->and($report->ip_hash)->not->toContain('203.0.113.77')
        ->and($response->getContent())->not->toContain($report->ip_hash);
});

test('explains size limits when a photo is too large for the app or for PHP', function () {
    Storage::fake('public');

    $tooLargeForApp = UploadedFile::fake()->image('huge.jpg')->size(6000);

    $this->postJson(route('api.leak-reports.store'), ['photo' => $tooLargeForApp, 'lat' => 24.8607, 'lng' => 67.0104])
        ->assertUnprocessable()
        ->assertJsonPath('errors.photo.0', 'The photo must be 5 MB or smaller.');

    $path = tempnam(sys_get_temp_dir(), 'paani_ini_size_');
    file_put_contents($path, 'partial');
    $rejectedByPhp = new UploadedFile($path, 'huge.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->postJson(route('api.leak-reports.store'), ['photo' => $rejectedByPhp, 'lat' => 24.8607, 'lng' => 67.0104])
        ->assertUnprocessable()
        ->assertJsonPath('errors.photo.0', 'The photo could not be uploaded. It may be too large; please choose a photo under 5 MB.');

    $this->assertDatabaseCount('leak_reports', 0);
});
