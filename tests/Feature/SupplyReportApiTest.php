<?php

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;
use App\Support\DeviceHash;
use Illuminate\Http\Middleware\TrustProxies;

test('creates a supply report without login and omits device_hash from response', function () {
    $area = Area::factory()->create();

    $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
        ->withHeader('X-Device-Id', 'device-alpha')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.area_id', $area->id)
        ->assertJsonPath('data.status', SupplyStatus::Came->value)
        ->assertJsonPath('data.is_demo', false)
        ->assertJsonMissingPath('data.device_hash')
        ->assertJsonMissingPath('data.ip_hash');

    $report = SupplyReport::firstOrFail();

    expect($report->device_hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($report->device_hash)->not->toBe('device-alpha')
        ->and($report->ip_hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($report->ip_hash)->not->toContain('198.51.100.5')
        ->and($report->ip_hash)->not->toBe($report->device_hash)
        ->and($report->toArray())->not->toHaveKeys(['device_hash', 'ip_hash'])
        ->and($report->is_demo)->toBeFalse();
});

test('enforces a one-hour cooldown per device and area', function () {
    $area = Area::factory()->create();

    $this->withHeader('X-Device-Id', 'device-repeat')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();

    $this->travel(59)->minutes();

    $this->withHeader('X-Device-Id', 'device-repeat')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::None->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('area_id');

    $this->assertDatabaseCount('supply_reports', 1);

    $this->travel(2)->minutes();

    $this->withHeader('X-Device-Id', 'device-repeat')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::None->value,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('supply_reports', 2);
});

test('allows supply reports for another area or another device within the cooldown window', function () {
    $area = Area::factory()->create();
    $otherArea = Area::factory()->create();

    $this->withHeader('X-Device-Id', 'device-one')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();

    $this->withHeader('X-Device-Id', 'device-one')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $otherArea->id,
            'status' => SupplyStatus::None->value,
        ])
        ->assertCreated();

    $this->withHeader('X-Device-Id', 'device-two')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::None->value,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('supply_reports', 3);
});

test('validates required fields and invalid values when creating a supply report', function () {
    $this->postJson(route('api.supply-reports.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['area_id', 'status']);

    $this->postJson(route('api.supply-reports.store'), [
        'area_id' => 99999,
        'status' => 'maybe',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['area_id', 'status']);
});

test('rate limits excessive supply report requests per device', function () {
    $area = Area::factory()->create();

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->withHeader('X-Device-Id', 'device-spammer')
            ->postJson(route('api.supply-reports.store'), [
                'area_id' => $area->id,
                'status' => SupplyStatus::Came->value,
            ]);
    }

    $this->withHeader('X-Device-Id', 'device-spammer')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertTooManyRequests();
});

test('rotating X-Device-Id cannot bypass the configurable IP-only supply rate limit', function () {
    config()->set('paani.rate_limits.supply_per_ip_per_minute', 3);
    $area = Area::factory()->create();

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->withHeader('X-Device-Id', "spoofed-device-{$attempt}")
            ->postJson(route('api.supply-reports.store'), [
                'area_id' => $area->id,
                'status' => SupplyStatus::Came->value,
            ])
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
        ->withHeader('X-Device-Id', 'spoofed-device-4')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertTooManyRequests();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
        ->withHeader('X-Device-Id', 'other-network-device')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();
});

test('uses forwarded client IP behind trusted proxies when computing ip_hash', function () {
    TrustProxies::at('*');
    $area = Area::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders([
            'X-Forwarded-For' => '198.51.100.11',
            'X-Device-Id' => 'proxy-device-1',
        ])
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders([
            'X-Forwarded-For' => '203.0.113.22',
            'X-Device-Id' => 'proxy-device-2',
        ])
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();

    $reports = SupplyReport::query()->orderBy('id')->get();

    expect($reports)->toHaveCount(2)
        ->and($reports[0]->ip_hash)->toBe(DeviceHash::makeIp('198.51.100.11'))
        ->and($reports[1]->ip_hash)->toBe(DeviceHash::makeIp('203.0.113.22'))
        ->and($reports[0]->ip_hash)->not->toBe($reports[1]->ip_hash);

    TrustProxies::at([]);
});
