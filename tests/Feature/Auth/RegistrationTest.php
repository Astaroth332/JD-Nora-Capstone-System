<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

test('guests cannot view the registration page', function () {
    get(route('register'))
        ->assertRedirect(route('login'));
});

test('guests cannot register an account', function () {
    post(route('register.store'), [
        'fname' => 'Guest',
        'lname' => 'User',
        'email' => 'guest@example.com',
        'phone_number' => '09123456789',
        'birthday' => '1995-05-05',
        'address' => 'Morong, Rizal',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('login'));

    expect(User::where('email', 'guest@example.com')->exists())->toBeFalse();
    assertGuest();
});

test('staff members cannot view the registration page', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    actingAs($staff)
        ->get(route('register'))
        ->assertForbidden();
});

test('admins can view the registration page', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('register'))
        ->assertOk()
        ->assertSee('Create Staff Account');
});

test('admins can create a staff account and stay signed in as admin', function () {
    $admin = User::factory()->admin()->create();

    $response = actingAs($admin)->post(route('register.store'), [
        'fname' => 'John',
        'lname' => 'Doe',
        'email' => 'test@example.com',
        'phone_number' => '09123456789',
        'birthday' => '1995-05-05',
        'address' => 'Morong, Rizal',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('register'));

    $staff = User::where('email', 'test@example.com')->first();

    expect($staff)->not->toBeNull();
    expect($staff->role)->toBe('staff');
    assertAuthenticatedAs($admin);
});
