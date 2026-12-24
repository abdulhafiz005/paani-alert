<?php

use App\Enums\LeakTicketStatus;
use App\Models\Area;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\SupplyReport;
use Inertia\Testing\AssertableInertia as Assert;

test('home page renders supply index with 3-hour rules and demo badge flags', function () {
    $area = Area::factory()->create(['name' => 'Clifton']);
    SupplyReport::factory()->for($area)->demo()->came()->create(['reported_at' => now()->subHour()]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('supply/index')
            ->has('areas', 1)
            ->where('areas.0.name', 'Clifton')
            ->where('areas.0.summary.came_count', 1)
            ->where('areas.0.summary.distinct_device_count', 1)
            ->where('areas.0.summary.has_demo_reports', true)
            ->where('areas.0.summary.signal', 'not_enough_reports')
            ->where('includeDemo', true)
            ->where('windowHours', 3)
            ->where('cooldownMinutes', 60)
            ->where('minDistinctDevices', 3)
        );
});

test('home page respects include_demo=0 query parameter and clears demo flag', function () {
    $area = Area::factory()->create(['name' => 'PECHS']);
    SupplyReport::factory()->for($area)->demo()->came()->create(['reported_at' => now()->subHour()]);

    $this->get(route('home', ['include_demo' => 0]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('supply/index')
            ->where('includeDemo', false)
            ->where('areas.0.summary.total_count', 0)
            ->where('areas.0.summary.has_demo_reports', false)
            ->where('areas.0.summary.signal', 'not_enough_reports')
        );
});

test('leaks index renders tickets and filters by status', function () {
    LeakTicket::factory()->create();
    $resolved = LeakTicket::factory()->resolved()->create();

    $this->get(route('leaks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leaks/index')
            ->has('tickets', 2)
            ->where('activeStatus', null)
        );

    $this->get(route('leaks.index', ['status' => LeakTicketStatus::Resolved->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leaks/index')
            ->has('tickets', 1)
            ->where('tickets.0.id', $resolved->id)
            ->where('activeStatus', LeakTicketStatus::Resolved->value)
        );
});

test('leak report page renders with Karachi default coordinates', function () {
    $this->get(route('leaks.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leaks/report')
            ->where('defaultCenter.lat', 24.8607)
            ->where('defaultCenter.lng', 67.0104)
            ->where('clusterRadiusMeters', 100)
        );
});

test('leak ticket detail page renders ticket with reports', function () {
    $ticket = LeakTicket::factory()->create(['report_count' => 2]);
    LeakReport::factory()->count(2)->for($ticket)->create();

    $this->get(route('leaks.show', $ticket))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leaks/show')
            ->where('ticket.id', $ticket->id)
            ->has('ticket.reports', 2)
        );
});
