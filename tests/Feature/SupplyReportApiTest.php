<?php

use App\Enums\SupplyStatus;
use App\Models\Area;
use App\Models\SupplyReport;

test('creates a supply report without login and omits device_hash from response', function () {
    $area = Area::factory()->create();

    $response = $this->withHeader('X-Device-Id', 'device-alpha')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.area_id', $area->id)
        ->assertJsonPath('data.status', SupplyStatus::Came->value)
        ->assertJsonPath('data.is_demo', false)
        ->assertJsonMissingPath('data.device_hash');

    $report = SupplyReport::firstOrFail();

    expect($report->device_hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($report->device_hash)->not->toBe('device-alpha')
        ->and($report->is_demo)->toBeFalse();
});

test('rejects duplicate supply reports from the same device and area within cooldown window', function () {
    $area = Area::factory()->create();

    $this->withHeader('X-Device-Id', 'device-repeat')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::Came->value,
        ])
        ->assertCreated();

    $second = $this->withHeader('X-Device-Id', 'device-repeat')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::None->value,
        ]);

    $second->assertUnprocessable()
        ->assertJsonValidationErrors('area_id');

    $this->assertDatabaseCount('supply_reports', 1);
});

test('allows supply reports for another area, another device, or after cooldown expires', function () {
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

    $this->travel(16)->minutes();

    $this->withHeader('X-Device-Id', 'device-one')
        ->postJson(route('api.supply-reports.store'), [
            'area_id' => $area->id,
            'status' => SupplyStatus::None->value,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('supply_reports', 4);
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
