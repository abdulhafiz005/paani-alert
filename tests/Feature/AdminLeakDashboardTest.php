<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakReport;
use App\Models\LeakTicket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Create a leak ticket first seen $daysAgo days ago with one report per [device, ip] pair.
 *
 * @param  list<array{0: string, 1: string}>  $reporters
 */
function leakTicketWithReporters(CarbonImmutable $now, float $daysAgo, array $reporters, LeakTicketStatus $status = LeakTicketStatus::Open): LeakTicket
{
    $ticket = LeakTicket::factory()->create([
        'status' => $status,
        'report_count' => count($reporters),
        'first_seen_at' => $now->subMinutes((int) round($daysAgo * 24 * 60)),
    ]);

    foreach ($reporters as [$device, $ip]) {
        LeakReport::factory()->for($ticket)->create([
            'device_hash' => hash('sha256', "device:{$device}"),
            'ip_hash' => hash('sha256', "ip:{$ip}"),
        ]);
    }

    return $ticket;
}

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->admin = User::factory()->admin()->create(['name' => 'Ayesha Admin']);
});

test('ranks active tickets by distinct devices plus days open and shows each breakdown', function () {
    // Default weights: 2 per device + 1 per whole day open.
    $manyDevices = leakTicketWithReporters($this->now, 0.5, [['a1', 'n1'], ['a2', 'n2'], ['a3', 'n3']]); // 6 + 0 = 6
    $oldest = leakTicketWithReporters($this->now, 5.9, [['b1', 'n1']], LeakTicketStatus::InProgress); // 2 + 5 = 7
    $middle = leakTicketWithReporters($this->now, 1.2, [['c1', 'n1'], ['c2', 'n2']]); // 4 + 1 = 5
    $resolved = leakTicketWithReporters($this->now, 9, [['d1', 'n1'], ['d2', 'n2'], ['d3', 'n3']], LeakTicketStatus::Resolved);

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/leaks')
            ->has('tickets', 3)
            ->where('tickets.0.id', $oldest->id)
            ->where('tickets.0.rank', 1)
            ->where('tickets.0.priority', [
                'score' => 7,
                'distinct_devices' => 1,
                'device_weight' => 2,
                'device_points' => 2,
                'days_open' => 5,
                'day_weight' => 1,
                'day_points' => 5,
            ])
            ->where('tickets.1.id', $manyDevices->id)
            ->where('tickets.1.priority.score', 6)
            ->where('tickets.2.id', $middle->id)
            ->where('tickets.2.priority.score', 5)
            ->has('recentlyResolved', 1)
            ->where('recentlyResolved.0.id', $resolved->id)
            ->where('weights', ['device_weight' => 2, 'day_weight' => 1, 'max_devices_per_ip' => 2]));
});

test('uses priority weights from config', function () {
    config([
        'paani.leak_priority.device_weight' => 5,
        'paani.leak_priority.day_weight' => 0.5,
    ]);

    $manyDevices = leakTicketWithReporters($this->now, 0.5, [['a1', 'n1'], ['a2', 'n2'], ['a3', 'n3']]); // 15 + 0
    $oldest = leakTicketWithReporters($this->now, 5.9, [['b1', 'n1']]); // 5 + 2.5

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.id', $manyDevices->id)
            ->where('tickets.0.priority.score', 15)
            ->where('tickets.1.id', $oldest->id)
            ->where('tickets.1.priority.day_points', 2.5)
            ->where('tickets.1.priority.score', 7.5));
});

test('repeated reports from one device count as a single device', function () {
    $onePhone = leakTicketWithReporters($this->now, 1, array_fill(0, 5, ['same-phone', 'n1']));
    $twoPhones = leakTicketWithReporters($this->now, 1, [['p1', 'n1'], ['p2', 'n2']]);

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.id', $twoPhones->id)
            ->where('tickets.0.priority.distinct_devices', 2)
            ->where('tickets.1.id', $onePhone->id)
            ->where('tickets.1.report_count', 5)
            ->where('tickets.1.priority.distinct_devices', 1)
            ->where('tickets.1.priority.score', 3));
});

test('counts at most two devices per IP hash', function () {
    $sharedNetwork = leakTicketWithReporters($this->now, 0, [['s1', 'shared'], ['s2', 'shared'], ['s3', 'shared'], ['s4', 'shared'], ['s5', 'other']]);

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.id', $sharedNetwork->id)
            ->where('tickets.0.priority.distinct_devices', 3));
});

test('breaks score ties in favour of the older ticket', function () {
    $newer = leakTicketWithReporters($this->now, 1.1, [['n1', 'x1']]);
    $older = leakTicketWithReporters($this->now, 1.9, [['o1', 'x2']]);

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.id', $older->id)
            ->where('tickets.1.id', $newer->id));
});

test('never exposes device or IP hashes', function () {
    $ticket = leakTicketWithReporters($this->now, 1, [['secret-device', 'secret-network']]);
    $report = $ticket->leakReports()->firstOrFail();

    $content = $this->actingAs($this->admin)->get(route('admin.leaks.index'))->assertOk()->getContent();
    $publicContent = $this->getJson(route('api.leak-tickets.show', $ticket))->assertOk()->getContent();

    foreach ([$content, $publicContent, json_encode($report->toArray())] as $output) {
        expect($output)
            ->not->toContain($report->device_hash)
            ->not->toContain((string) $report->ip_hash);
    }
});

test('admins move tickets between statuses and each change records who and when', function () {
    $ticket = LeakTicket::factory()->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::InProgress->value])
        ->assertRedirect(route('admin.leaks.index'));

    $this->travel(2)->hours();
    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::Resolved->value]);

    $this->travel(1)->hours();
    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::Open->value]);

    expect($ticket->fresh()->status)->toBe(LeakTicketStatus::Open);

    $changes = $ticket->statusChanges()->orderBy('id')->get();
    expect($changes)->toHaveCount(3)
        ->and($changes->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($changes->map(fn ($change) => [$change->from_status, $change->to_status])->all())->toBe([
            [LeakTicketStatus::Open, LeakTicketStatus::InProgress],
            [LeakTicketStatus::InProgress, LeakTicketStatus::Resolved],
            [LeakTicketStatus::Resolved, LeakTicketStatus::Open],
        ])
        ->and($changes[0]->changed_at->equalTo($this->now))->toBeTrue()
        ->and($changes[2]->changed_at->equalTo($this->now->addHours(3)))->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.last_status_change', [
                'from_status' => 'resolved',
                'to_status' => 'open',
                'changed_at' => $this->now->addHours(3)->toIso8601String(),
                'changed_by' => 'Ayesha Admin',
            ]));
});

test('setting the current status records nothing and invalid statuses are rejected', function () {
    $ticket = LeakTicket::factory()->inProgress()->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::InProgress->value])
        ->assertRedirect(route('admin.leaks.index'));

    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => 'closed'])
        ->assertSessionHasErrors('status');

    $this->actingAs($this->admin)
        ->patch(route('admin.leaks.status.update', 999999), ['status' => LeakTicketStatus::Resolved->value])
        ->assertNotFound();

    expect($ticket->fresh()->status)->toBe(LeakTicketStatus::InProgress);
    $this->assertDatabaseCount('leak_ticket_status_changes', 0);
});

test('demo seeder adds labelled demo tickets with clearly different priorities', function () {
    $this->seed(DemoDataSeeder::class);

    $this->actingAs($this->admin)
        ->get(route('admin.leaks.index'))
        ->assertInertia(function (Assert $page) {
            $page->has('tickets', 4)->has('recentlyResolved', 1)->where('recentlyResolved.0.is_demo', true);

            $tickets = $page->toArray()['props']['tickets'];
            expect(array_column(array_column($tickets, 'priority'), 'score'))->toBe([18, 12, 8, 6])
                ->and(array_unique(array_column($tickets, 'is_demo')))->toBe([true]);
        });
});
