<?php

use App\Enums\LeakTicketStatus;
use App\Models\LeakTicket;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login from the dashboard and cannot change ticket status', function () {
    $ticket = LeakTicket::factory()->create();

    $this->get(route('admin.leaks.index'))
        ->assertRedirect(route('login'));

    $this->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::Resolved->value])
        ->assertRedirect(route('login'));

    $this->patchJson(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::Resolved->value])
        ->assertUnauthorized();

    expect($ticket->fresh()->status)->toBe(LeakTicketStatus::Open);
    $this->assertDatabaseCount('leak_ticket_status_changes', 0);
});

test('signed-in non-admins are forbidden from the dashboard and status changes', function () {
    $user = User::factory()->create();
    $ticket = LeakTicket::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.leaks.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->patch(route('admin.leaks.status.update', $ticket), ['status' => LeakTicketStatus::Resolved->value])
        ->assertForbidden();

    expect($ticket->fresh()->status)->toBe(LeakTicketStatus::Open);
    $this->assertDatabaseCount('leak_ticket_status_changes', 0);
});

test('public registration does not exist', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Mallory',
        'email' => 'mallory@example.com',
        'password' => 'password-123',
        'password_confirmation' => 'password-123',
    ])->assertNotFound();

    $this->assertDatabaseCount('users', 0);
});

test('is_admin cannot be mass assigned and defaults to false', function () {
    $user = User::query()->create([
        'name' => 'Mallory',
        'email' => 'mallory@example.com',
        'password' => 'password-123',
        'is_admin' => true,
    ]);

    expect($user->fresh()->is_admin)->toBeFalse();
});

test('admins can sign in, are sent to the dashboard, and can sign out', function () {
    $admin = User::factory()->admin()->create(['password' => 'correct-horse-battery']);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login'));

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'correct-horse-battery',
    ])->assertRedirect(route('admin.leaks.index'));

    $this->assertAuthenticatedAs($admin);

    $this->get(route('login'))->assertRedirect(route('admin.leaks.index'));

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();
});

test('non-admins cannot sign in even with the right password', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery']);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('wrong passwords are rejected and repeated failures are throttled', function () {
    $this->freezeTime();
    $admin = User::factory()->admin()->create(['password' => 'correct-horse-battery']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors(['email' => 'Too many login attempts. Please try again in 60 seconds.']);

    $this->assertGuest();
});

test('shared auth props expose only safe admin fields', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.leaks.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'is_admin' => true,
            ]));
});
