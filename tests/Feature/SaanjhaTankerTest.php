<?php

use App\Enums\TankerGroupStatus;
use App\Models\Area;
use App\Models\TankerGroup;
use App\Models\TankerGroupMember;
use App\Models\User;
use App\Support\TankerToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Fill a group with members holding the given shares, returning the members.
 *
 * @param  list<int>  $shares
 * @return list<TankerGroupMember>
 */
function tankerMembers(TankerGroup $group, array $shares): array
{
    return array_map(
        fn (int $count): TankerGroupMember => TankerGroupMember::factory()->for($group)->create(['shares' => $count]),
        $shares,
    );
}

function joinPayload(array $overrides = []): array
{
    return [
        'name' => 'Bilal',
        'phone' => '0300-1234567',
        'shares' => 1,
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    $this->area = Area::factory()->create(['name' => 'Gulshan', 'name_ur' => 'گلشن']);
});

describe('starting and joining', function () {
    test('a resident starts a group and lands on their private member page', function () {
        $response = $this->withHeader('X-Device-Id', 'creator-phone')
            ->post(route('tanker.groups.store', $this->area), [
                'lane_landmark' => 'Street 7, behind Bilal Masjid',
                'shares_needed' => 4,
                'total_price_pkr' => 6500,
                'name' => 'Sana',
                'phone' => '0321 7654321',
                'shares' => 2,
            ]);

        $group = TankerGroup::query()->sole();
        $member = $group->members()->sole();

        expect($group->status)->toBe(TankerGroupStatus::Forming)
            ->and($group->costPerShare())->toBe(1625)
            ->and($member->phone)->toBe('+923217654321')
            ->and($member->shares)->toBe(2);

        $location = $response->assertRedirect()->headers->get('Location');
        $token = Str::afterLast((string) $location, '/');

        expect($token)->toHaveLength(TankerToken::LENGTH)
            ->and($member->token_hash)->toBe(TankerToken::hash($token));

        $rawMember = DB::table('tanker_group_members')->first();
        expect($rawMember->phone)->not->toContain('7654321')
            ->and($rawMember->token_hash)->not->toBe($token);
    });

    test('the creator must leave at least one share for neighbours', function () {
        $this->post(route('tanker.groups.store', $this->area), [
            'lane_landmark' => 'Street 7',
            'shares_needed' => 3,
            'total_price_pkr' => 6000,
            'name' => 'Sana',
            'phone' => '03217654321',
            'shares' => 3,
        ])->assertSessionHasErrors('shares');

        expect(TankerGroup::query()->count())->toBe(0);
    });

    test('joining adds a member and marks the group full on the last share', function () {
        $group = TankerGroup::factory()->for($this->area)->create(['shares_needed' => 4]);
        tankerMembers($group, [2]);

        $this->withHeader('X-Device-Id', 'neighbour-1')
            ->post(route('tanker.members.store', $group), joinPayload(['shares' => 1]))
            ->assertRedirect();
        expect($group->refresh()->status)->toBe(TankerGroupStatus::Forming);

        $this->withHeader('X-Device-Id', 'neighbour-2')
            ->post(route('tanker.members.store', $group), joinPayload(['phone' => '+92 333 1112223', 'shares' => 1]))
            ->assertRedirect();

        expect($group->refresh()->status)->toBe(TankerGroupStatus::Full)
            ->and((int) $group->members()->sum('shares'))->toBe(4)
            ->and($group->members()->count())->toBe(3);
    });

    test('rejects taking more shares than remain', function () {
        $group = TankerGroup::factory()->for($this->area)->create(['shares_needed' => 4]);
        tankerMembers($group, [3]);

        $this->withHeader('X-Device-Id', 'greedy')
            ->post(route('tanker.members.store', $group), joinPayload(['shares' => 2]))
            ->assertSessionHasErrors(['shares' => 'Only 1 share is left in this group.']);

        expect($group->members()->count())->toBe(1)
            ->and($group->refresh()->status)->toBe(TankerGroupStatus::Forming);
    });

    test('rejects joining a group that is already full', function () {
        $group = TankerGroup::factory()->for($this->area)->full()->create(['shares_needed' => 2]);
        tankerMembers($group, [1, 1]);

        $this->withHeader('X-Device-Id', 'late')
            ->post(route('tanker.members.store', $group), joinPayload())
            ->assertSessionHasErrors(['shares' => 'This group is already full.']);

        expect($group->members()->count())->toBe(2);
    });

    test('one phone cannot join the same group twice', function () {
        $group = TankerGroup::factory()->for($this->area)->create(['shares_needed' => 5]);

        $this->withHeader('X-Device-Id', 'same-phone')
            ->post(route('tanker.members.store', $group), joinPayload())
            ->assertRedirect();

        $this->withHeader('X-Device-Id', 'same-phone')
            ->post(route('tanker.members.store', $group), joinPayload())
            ->assertSessionHasErrors('form');

        expect($group->members()->count())->toBe(1);
    });

    test('validates phone numbers', function () {
        $group = TankerGroup::factory()->for($this->area)->create();

        $this->post(route('tanker.members.store', $group), joinPayload(['phone' => '12345']))
            ->assertSessionHasErrors('phone');
    });

    test('rate limits starting groups per device', function () {
        config(['paani.tanker.rate_limits.create_per_device_per_hour' => 2]);

        $payload = [
            'lane_landmark' => 'Street 9',
            'shares_needed' => 3,
            'total_price_pkr' => 6000,
            'name' => 'Sana',
            'phone' => '03217654321',
            'shares' => 1,
        ];

        foreach (range(1, 2) as $attempt) {
            $this->withHeader('X-Device-Id', 'spammer')
                ->post(route('tanker.groups.store', $this->area), $payload)
                ->assertSessionHasNoErrors();
        }

        $this->withHeader('X-Device-Id', 'spammer')
            ->post(route('tanker.groups.store', $this->area), $payload)
            ->assertSessionHasErrors('form');

        expect(TankerGroup::query()->count())->toBe(2);

        $this->travel(61)->minutes();

        $this->withHeader('X-Device-Id', 'spammer')
            ->post(route('tanker.groups.store', $this->area), $payload)
            ->assertSessionHasNoErrors();
    });

    test('rate limits joining per network across devices', function () {
        config(['paani.tanker.rate_limits.join_per_ip_per_hour' => 2]);
        $group = TankerGroup::factory()->for($this->area)->create(['shares_needed' => 10]);

        foreach (['a', 'b'] as $device) {
            $this->withHeader('X-Device-Id', "rotating-{$device}")
                ->post(route('tanker.members.store', $group), joinPayload())
                ->assertSessionHasNoErrors();
        }

        $this->withHeader('X-Device-Id', 'rotating-c')
            ->post(route('tanker.members.store', $group), joinPayload())
            ->assertSessionHasErrors('form');

        expect($group->members()->count())->toBe(2);
    });
});

describe('access control', function () {
    test('the public area page shows counts and cost but nothing private', function () {
        $group = TankerGroup::factory()->for($this->area)
            ->withDriver(Str::random(48), status: TankerGroupStatus::OnTheWay)
            ->create([
                'lane_landmark' => 'Secret Lane behind Green Bakery',
                'shares_needed' => 3,
                'total_price_pkr' => 7000,
                'tanker_lat' => 24.9123456,
                'tanker_lng' => 67.0876543,
                'tanker_location_at' => now(),
            ]);
        [$member] = tankerMembers($group, [2, 1]);

        $content = $this->get(route('tanker.area', $this->area))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tanker/area')
                ->has('groups', 1)
                ->where('groups.0', [
                    'id' => $group->id,
                    'status' => 'on_the_way',
                    'is_demo' => false,
                    'shares_needed' => 3,
                    'shares_taken' => 3,
                    'member_count' => 2,
                    'total_price_pkr' => 7000,
                    'cost_per_share' => 2334,
                    'created_at' => $group->created_at?->toIso8601String(),
                ]))
            ->getContent();

        foreach (['Secret Lane', $member->phone, substr($member->phone, -7), (string) $group->driver_phone, (string) $group->driver_name, '24.9123', '67.0876'] as $secret) {
            expect($content)->not->toContain($secret);
        }

        expect(json_encode($group->toArray()))->not->toContain('Secret Lane')
            ->and(json_encode($member->toArray()))->not->toContain(substr($member->phone, -7));
    });

    test('a member token opens only its own group, with the landmark and private headers', function () {
        $group = TankerGroup::factory()->for($this->area)->create(['lane_landmark' => 'Street 3, blue gate']);
        $other = TankerGroup::factory()->for($this->area)->create(['lane_landmark' => 'Other lane']);
        $token = Str::random(48);
        $viewer = TankerGroupMember::factory()->for($group)->withToken($token)->create(['phone' => '+923001112223', 'shares' => 2]);
        $neighbour = TankerGroupMember::factory()->for($group)->create(['phone' => '+923004445556']);
        TankerGroupMember::factory()->for($other)->creator()->create(['name' => 'Outsider', 'phone' => '+923009998887']);

        $response = $this->get(route('tanker.members.show', $token))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page
                ->component('tanker/member')
                ->where('group.id', $group->id)
                ->where('group.lane_landmark', 'Street 3, blue gate')
                ->has('group.members', 2)
                ->where('group.members.0.is_you', true)
                ->where('group.members.1.is_you', false)
                ->where('you.shares', 2)
                ->where('you.estimated_cost', 3000));

        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
        expect($response->getContent())->not->toContain('Other lane')->not->toContain('9998887')->not->toContain('Outsider')
            ->not->toContain($viewer->token_hash)->not->toContain($neighbour->device_hash);
    });

    test('members see only first names and shares of others, and only the creator\'s phone', function () {
        $group = TankerGroup::factory()->for($this->area)
            ->withDriver(Str::random(48))
            ->create(['shares_needed' => 6]);
        $creator = TankerGroupMember::factory()->for($group)->creator()->create([
            'name' => 'Sana Qureshi', 'phone' => '+923211111111', 'shares' => 2,
        ]);
        $token = Str::random(48);
        TankerGroupMember::factory()->for($group)->withToken($token)->create([
            'name' => 'Bilal Ahmed Khan', 'phone' => '+923222222222', 'shares' => 1,
        ]);
        TankerGroupMember::factory()->for($group)->create([
            'name' => '  Ayesha   Siddiqui ', 'phone' => '+923233333333', 'shares' => 3,
        ]);

        $content = $this->get(route('tanker.members.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('group.members', 3)
                ->where('group.members.0', [
                    'id' => $creator->id,
                    'name' => 'Sana',
                    'phone' => '+923211111111',
                    'shares' => 2,
                    'is_creator' => true,
                    'is_you' => false,
                ])
                ->where('group.members.1.name', 'Bilal Ahmed Khan')
                ->where('group.members.1.phone', '+923222222222')
                ->where('group.members.1.is_you', true)
                ->where('group.members.2', [
                    'id' => $group->members()->where('shares', 3)->value('id'),
                    'name' => 'Ayesha',
                    'phone' => null,
                    'shares' => 3,
                    'is_creator' => false,
                    'is_you' => false,
                ])
                ->where('group.driver.name', $group->driver_name)
                ->where('group.driver.phone', null))
            ->getContent();

        expect($content)
            ->toContain('3211111111')
            ->not->toContain('Qureshi')
            ->not->toContain('Siddiqui')
            ->not->toContain('3233333333')
            ->not->toContain(substr((string) $group->driver_phone, -9));
    });

    test('the creator sees the other members without their numbers', function () {
        $group = TankerGroup::factory()->for($this->area)->create(['shares_needed' => 4]);
        $token = Str::random(48);
        TankerGroupMember::factory()->for($group)->creator()->withToken($token)->create(['name' => 'Sana Qureshi', 'phone' => '+923211111111']);
        TankerGroupMember::factory()->for($group)->create(['name' => 'Bilal Khan', 'phone' => '+923222222222']);

        $content = $this->get(route('tanker.members.show', $token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('group.members.0.is_you', true)
                ->where('group.members.0.phone', '+923211111111')
                ->where('group.members.1.name', 'Bilal')
                ->where('group.members.1.phone', null))
            ->getContent();

        expect($content)->not->toContain('3222222222')->not->toContain('Khan');
    });

    test('starting a group marks the creator, and joiners are not creators', function () {
        $this->withHeader('X-Device-Id', 'creator-phone')->post(route('tanker.groups.store', $this->area), [
            'lane_landmark' => 'Street 7',
            'shares_needed' => 3,
            'total_price_pkr' => 6000,
            'name' => 'Sana',
            'phone' => '03211111111',
            'shares' => 1,
        ])->assertRedirect();
        $group = TankerGroup::query()->sole();

        $this->withHeader('X-Device-Id', 'joiner-phone')
            ->post(route('tanker.members.store', $group), joinPayload())
            ->assertRedirect();

        expect($group->members()->orderBy('id')->pluck('is_creator')->all())->toBe([true, false]);
    });

    test('admins see every member\'s full name and phone and the driver\'s phone', function () {
        $admin = User::factory()->admin()->create();
        $group = TankerGroup::factory()->for($this->area)->withDriver(Str::random(48))->create();
        TankerGroupMember::factory()->for($group)->creator()->create(['name' => 'Sana Qureshi', 'phone' => '+923211111111']);
        TankerGroupMember::factory()->for($group)->create(['name' => 'Bilal Khan', 'phone' => '+923222222222']);

        $this->actingAs($admin)->get(route('admin.tankers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('groups.0.members.0.name', 'Sana Qureshi')
                ->where('groups.0.members.0.phone', '+923211111111')
                ->where('groups.0.members.0.is_creator', true)
                ->where('groups.0.members.1.name', 'Bilal Khan')
                ->where('groups.0.members.1.phone', '+923222222222')
                ->where('groups.0.driver.phone', $group->driver_phone));
    });

    test('unknown or malformed member tokens are not found', function () {
        TankerGroupMember::factory()->withToken(Str::random(48))->create();

        $this->get(route('tanker.members.show', Str::random(48)))->assertNotFound();
        $this->get('/tanker/m/short-token')->assertNotFound();
    });

    test('guests and non-admins cannot open the tanker dashboard or assign drivers', function () {
        $group = TankerGroup::factory()->for($this->area)->full()->create();
        $resident = User::factory()->create();
        $driver = ['driver_name' => 'Akram', 'driver_phone' => '03001234567'];

        $this->get(route('admin.tankers.index'))->assertRedirect(route('login'));
        $this->post(route('admin.tankers.driver.store', $group), $driver)->assertRedirect(route('login'));

        $this->actingAs($resident)->get(route('admin.tankers.index'))->assertForbidden();
        $this->actingAs($resident)->post(route('admin.tankers.driver.store', $group), $driver)->assertForbidden();

        expect($group->refresh()->driver_token_hash)->toBeNull();
    });

    test('admins see private details and get a one-time expiring driver link for a full group', function () {
        $admin = User::factory()->admin()->create();
        $group = TankerGroup::factory()->for($this->area)->full()->create([
            'shares_needed' => 2,
            'lane_landmark' => 'Street 5',
        ]);
        tankerMembers($group, [1, 1]);

        $response = $this->actingAs($admin)
            ->post(route('admin.tankers.driver.store', $group), ['driver_name' => 'Akram', 'driver_phone' => '0300 1234567'])
            ->assertRedirect(route('admin.tankers.index'));

        /** @var array{group_id: int, url: string, expires_at: string} $link */
        $link = $response->getSession()?->get('tanker_driver_link');
        $token = Str::afterLast($link['url'], '/');
        $group->refresh();

        expect($group->status)->toBe(TankerGroupStatus::DriverAssigned)
            ->and($group->driver_phone)->toBe('+923001234567')
            ->and($group->driver_assigned_by)->toBe($admin->id)
            ->and($group->driver_token_hash)->toBe(TankerToken::hash($token))
            ->and($group->driver_link_expires_at?->toIso8601String())->toBe(now()->addHours(12)->toIso8601String())
            ->and($link['expires_at'])->toBe(now()->addHours(12)->toIso8601String());

        $this->actingAs($admin)->get(route('admin.tankers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/tankers')
                ->where('groups.0.lane_landmark', 'Street 5')
                ->where('groups.0.driver.phone', '+923001234567')
                ->has('groups.0.members', 2)
                ->where('driverLink.url', $link['url']));

        $this->actingAs($admin)->get(route('admin.tankers.index'))
            ->assertInertia(fn (Assert $page) => $page->where('driverLink', null));

        $this->get(route('tanker.driver.show', $token))->assertOk();
    });

    test('drivers cannot be assigned before the group is full', function () {
        $admin = User::factory()->admin()->create();
        $group = TankerGroup::factory()->for($this->area)->create();

        $this->actingAs($admin)
            ->post(route('admin.tankers.driver.store', $group), ['driver_name' => 'Akram', 'driver_phone' => '03001234567'])
            ->assertSessionHasErrors('driver_name');

        expect($group->refresh()->driver_token_hash)->toBeNull();
    });

    test('reassigning a driver revokes the previous link', function () {
        $admin = User::factory()->admin()->create();
        $oldToken = Str::random(48);
        $group = TankerGroup::factory()->for($this->area)->withDriver($oldToken)->create();

        $this->actingAs($admin)
            ->post(route('admin.tankers.driver.store', $group), ['driver_name' => 'Naveed', 'driver_phone' => '03001234567'])
            ->assertRedirect();

        $this->get(route('tanker.driver.show', $oldToken))->assertNotFound();
        $this->postJson(route('tanker.driver.start', $oldToken))->assertNotFound();
    });

    test('the driver page does not reveal member phones or the lane landmark', function () {
        $token = Str::random(48);
        $group = TankerGroup::factory()->for($this->area)->withDriver($token)->create(['lane_landmark' => 'Street 11, red door']);
        [$member] = tankerMembers($group, [2]);

        $content = $this->get(route('tanker.driver.show', $token))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page) => $page
                ->component('tanker/driver')
                ->where('trip.status', 'driver_assigned')
                ->where('trip.expired', false))
            ->getContent();

        expect($content)->not->toContain('Street 11')->not->toContain(substr($member->phone, -7));
    });
});

describe('expired driver links', function () {
    test('an expired link shows the expired page and refuses every action', function () {
        $token = Str::random(48);
        $group = TankerGroup::factory()->for($this->area)->withDriver($token, hours: 12, status: TankerGroupStatus::OnTheWay)->create();

        $this->travel(12)->hours();
        $this->travel(1)->seconds();

        $this->get(route('tanker.driver.show', $token))
            ->assertStatus(410)
            ->assertInertia(fn (Assert $page) => $page
                ->component('tanker/driver')
                ->where('trip.expired', true));

        $this->postJson(route('tanker.driver.start', $token))->assertStatus(410);
        $this->postJson(route('tanker.driver.location', $token), ['lat' => 24.9, 'lng' => 67.05])->assertStatus(410);
        $this->postJson(route('tanker.driver.stop', $token))->assertStatus(410);
        $this->postJson(route('tanker.driver.deliver', $token))->assertStatus(410);

        expect($group->refresh()->tanker_lat)->toBeNull()
            ->and($group->status)->toBe(TankerGroupStatus::OnTheWay);
    });

    test('a link still works just before it expires', function () {
        $token = Str::random(48);
        TankerGroup::factory()->for($this->area)->withDriver($token, hours: 12)->create();

        $this->travel(12 * 60 - 1)->minutes();

        $this->postJson(route('tanker.driver.start', $token))->assertOk()->assertJsonPath('data.status', 'on_the_way');
    });
});

describe('location updates', function () {
    beforeEach(function () {
        $this->driverToken = Str::random(48);
        $this->memberToken = Str::random(48);
        $this->group = TankerGroup::factory()->for($this->area)->withDriver($this->driverToken)->create();
        TankerGroupMember::factory()->for($this->group)->withToken($this->memberToken)->create();
    });

    test('location is refused until the driver taps Start', function () {
        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.91, 'lng' => 67.08])
            ->assertStatus(409);

        expect($this->group->refresh()->tanker_lat)->toBeNull();
    });

    test('after Start members see the tanker position, and Stop clears it', function () {
        $this->postJson(route('tanker.driver.start', $this->driverToken))
            ->assertOk()
            ->assertJsonPath('data.status', 'on_the_way');

        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.9101234, 'lng' => 67.0801234])
            ->assertOk()
            ->assertJsonPath('data.last_location_at', now()->toIso8601String());

        $this->get(route('tanker.members.show', $this->memberToken))
            ->assertInertia(fn (Assert $page) => $page
                ->where('group.status', 'on_the_way')
                ->where('group.tanker.lat', 24.910123)
                ->where('group.tanker.lng', 67.080123)
                ->where('group.driver.name', $this->group->driver_name));

        $this->postJson(route('tanker.driver.stop', $this->driverToken))
            ->assertOk()
            ->assertJsonPath('data.status', 'driver_assigned');

        $this->group->refresh();
        expect($this->group->tanker_lat)->toBeNull()->and($this->group->tanker_location_at)->toBeNull();

        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.92, 'lng' => 67.09])
            ->assertStatus(409);

        $this->get(route('tanker.members.show', $this->memberToken))
            ->assertInertia(fn (Assert $page) => $page->where('group.tanker', null));
    });

    test('Delivered ends the trip, clears the position and refuses further updates', function () {
        $this->postJson(route('tanker.driver.start', $this->driverToken))->assertOk();
        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.91, 'lng' => 67.08])->assertOk();

        $this->postJson(route('tanker.driver.deliver', $this->driverToken))
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $this->group->refresh();
        expect($this->group->status)->toBe(TankerGroupStatus::Delivered)
            ->and($this->group->delivered_at)->not->toBeNull()
            ->and($this->group->tanker_lat)->toBeNull();

        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.91, 'lng' => 67.08])->assertStatus(409);
        $this->postJson(route('tanker.driver.start', $this->driverToken))->assertStatus(409);

        $this->get(route('tanker.members.show', $this->memberToken))
            ->assertInertia(fn (Assert $page) => $page
                ->where('group.status', 'delivered')
                ->where('group.tanker', null));
    });

    test('rejects coordinates outside Karachi', function () {
        $this->postJson(route('tanker.driver.start', $this->driverToken))->assertOk();

        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 31.52, 'lng' => 74.35])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'lng']);
    });

    test('rate limits location updates per driver link', function () {
        config(['paani.tanker.rate_limits.location_per_minute' => 3]);
        $this->postJson(route('tanker.driver.start', $this->driverToken))->assertOk();

        foreach (range(1, 3) as $attempt) {
            $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.91, 'lng' => 67.08])->assertOk();
        }

        $this->postJson(route('tanker.driver.location', $this->driverToken), ['lat' => 24.91, 'lng' => 67.08])
            ->assertTooManyRequests();
    });
});
