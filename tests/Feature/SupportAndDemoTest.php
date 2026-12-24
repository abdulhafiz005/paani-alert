<?php

use App\Enums\TankerGroupStatus;
use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use App\Models\TankerGroup;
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

test('demo data seeder populates all four live statuses, estimate cases, and is idempotent', function () {
    $this->seed(DemoDataSeeder::class);

    $response = $this->getJson(route('api.areas.index', ['include_demo' => 1]))->assertOk();
    $areas = collect($response->json('data'))->keyBy('name');

    $signals = $areas->pluck('summary.signal')->unique()->values()->all();
    expect($signals)->toEqualCanonicalizing(['flowing', 'dry', 'mixed', 'not_enough_reports']);

    expect($areas['Clifton']['estimate'])->toMatchArray([
        'status' => 'estimated',
        'confidence' => 'high',
        'uses_demo_data' => true,
        'is_overdue' => false,
    ]);
    expect($areas['Saddar']['estimate'])->toMatchArray([
        'status' => 'estimated',
        'confidence' => 'low',
        'uses_demo_data' => true,
        'is_overdue' => false,
    ]);
    expect($areas['Korangi']['estimate'])->toMatchArray([
        'status' => 'overdue',
        'is_overdue' => true,
        'uses_demo_data' => true,
    ]);
    expect($areas['Nazimabad']['estimate'])->toMatchArray([
        'status' => 'insufficient_events',
    ]);

    expect(SupplyReport::where('is_demo', false)->count())->toBe(0);

    $tankerGroups = TankerGroup::query()->withSum('members', 'shares')->get();
    expect($tankerGroups)->not->toBeEmpty()
        ->and($tankerGroups->every(fn (TankerGroup $group): bool => $group->is_demo))->toBeTrue()
        ->and($tankerGroups->pluck('status')->map->value->all())
        ->toEqualCanonicalizing(['forming', 'full', 'on_the_way', 'delivered']);

    foreach ($tankerGroups as $group) {
        expect((int) $group->members_sum_shares)->toBe($group->status === TankerGroupStatus::Forming ? 3 : $group->shares_needed);
    }

    $supplyCount = SupplyReport::count();
    $ticketCount = LeakTicket::count();
    $reportCount = LeakReport::count();

    $this->seed(DemoDataSeeder::class);

    $this->assertDatabaseCount('areas', 12);
    expect(SupplyReport::count())->toBe($supplyCount)
        ->and(LeakTicket::count())->toBe($ticketCount)
        ->and(LeakReport::count())->toBe($reportCount)
        ->and(TankerGroup::count())->toBe(4)
        ->and(Area::count())->toBe(12);
});
