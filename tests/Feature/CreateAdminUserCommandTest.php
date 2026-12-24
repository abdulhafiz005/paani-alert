<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

test('creates an admin from a prompted password that can sign in', function () {
    $this->artisan('paani:create-admin', ['email' => 'Ops@Example.com', '--name' => 'Ops Lead'])
        ->expectsQuestion('Password', 'a-long-secret-pass')
        ->expectsQuestion('Confirm password', 'a-long-secret-pass')
        ->expectsOutput('Admin ops@example.com created.')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'ops@example.com')->firstOrFail();
    expect($admin->is_admin)->toBeTrue()
        ->and($admin->name)->toBe('Ops Lead')
        ->and($admin->password)->not->toBe('a-long-secret-pass')
        ->and(Hash::check('a-long-secret-pass', $admin->password))->toBeTrue();

    $this->post(route('login.store'), ['email' => 'ops@example.com', 'password' => 'a-long-secret-pass'])
        ->assertRedirect(route('admin.leaks.index'));
    $this->assertAuthenticatedAs($admin);
});

test('rejects mismatched or too-short passwords without creating a user', function (string $password, string $confirmation) {
    $this->artisan('paani:create-admin', ['email' => 'ops@example.com'])
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Confirm password', $confirmation)
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
})->with([
    'mismatch' => ['a-long-secret-pass', 'a-different-pass'],
    'too short' => ['short', 'short'],
]);

test('refuses duplicate emails and invalid emails', function () {
    User::factory()->create(['email' => 'ops@example.com']);

    $this->artisan('paani:create-admin', ['email' => 'ops@example.com', '--generate-password' => true])
        ->expectsOutput('The email has already been taken.')
        ->assertFailed();

    $this->artisan('paani:create-admin', ['email' => 'not-an-email', '--generate-password' => true])
        ->assertFailed();

    $this->assertDatabaseCount('users', 1);
    expect(User::query()->firstOrFail()->is_admin)->toBeFalse();
});

test('can generate a random password and print it once', function () {
    $exitCode = Artisan::call('paani:create-admin', ['email' => 'ops@example.com', '--generate-password' => true]);
    $lines = array_values(array_filter(array_map('trim', explode("\n", Artisan::output()))));
    $password = end($lines);

    expect($exitCode)->toBe(0)
        ->and($password)->toHaveLength(24);

    $admin = User::query()->where('email', 'ops@example.com')->firstOrFail();
    expect($admin->is_admin)->toBeTrue()
        ->and(Hash::check($password, $admin->password))->toBeTrue();
});

test('fails without a terminal unless a password is generated', function () {
    $this->artisan('paani:create-admin', ['email' => 'ops@example.com', '--no-interaction' => true])
        ->expectsOutput('A password prompt needs an interactive terminal. Use --generate-password instead.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
});
