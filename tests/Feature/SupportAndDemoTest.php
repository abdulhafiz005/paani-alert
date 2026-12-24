<?php

use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use App\Support\DeviceHash;
use App\Support\GeoDistance;
use Database\Seeders\DemoDataSeeder;

test('device hash is deterministic, 64-char hex, and omits raw input', function () {
    $first = DeviceHash::make('phone-abc-123');
    $second = DeviceHash::make('phone-abc-123');
    $other = DeviceHash::make('phone-xyz-999');

    expect($first)->toBe($second)
        ->and($first)->not->toBe($other)
        ->and($first)->toMatch('/^[a-f0-9]{64}$/')
        ->and($first)->not->toContain('phone-abc-123');
});

test('geo distance accurately measures nearby and distant Karachi coordinates', function () {
    $samePoint = GeoDistance::metersBetween(24.8607, 67.0104, 24.8607, 67.0104);
    $nearby = GeoDistance::metersBetween(24.8607, 67.0104, 24.8611, 67.0104);
    $far = GeoDistance::metersBetween(24.8138, 67.0300, 24.9180, 67.0971);

    expect($samePoint)->toBe(0.0)
        ->and($nearby)->toBeGreaterThan(40.0)->toBeLessThan(50.0)
        ->and($far)->toBeGreaterThan(12000.0)->toBeLessThan(15000.0);
});

test('demo data seeder populates areas, demo supply reports, and leak tickets idempotently', function () {
    $this->seed(DemoDataSeeder::class);
    $supplyCount = SupplyReport::count();
    $ticketCount = LeakTicket::count();
    $reportCount = LeakReport::count();

    $this->seed(DemoDataSeeder::class);

    $this->assertDatabaseCount('areas', 12);
    expect(SupplyReport::count())->toBe($supplyCount)
        ->and(SupplyReport::where('is_demo', false)->count())->toBe(0)
        ->and(LeakTicket::count())->toBe($ticketCount)
        ->and(LeakReport::count())->toBe($reportCount)
        ->and(Area::count())->toBe(12);
});
