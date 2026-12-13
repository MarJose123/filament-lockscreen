<?php

use Livewire\Livewire;
use lockscreen\FilamentLockscreen\Http\Livewire\LockerScreen;
use lockscreen\FilamentLockscreen\Tests\Fixtures\User;

function createUser(): User
{
    return User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
    ]);
}

it('shows the lockscreen while the session is locked', function (): void {
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => true])
        ->get('/admin/screen/lock')
        ->assertOk();
});

it('keeps the session locked after an incorrect unlock password', function (): void {
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => true])
        ->get('/admin/screen/lock')
        ->assertOk();

    Livewire::test(LockerScreen::class)
        ->set('data.password', 'incorrect')
        ->call('authenticate')
        ->assertHasErrors(['data.password']);

    expect(session('lockscreen'))->toBeTrue();
});

it('unlocks the session only after a correct password', function (): void {
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => true])
        ->get('/admin/screen/lock')
        ->assertOk();

    Livewire::test(LockerScreen::class)
        ->set('data.password', 'password')
        ->call('authenticate');

    expect(session('lockscreen'))->toBeFalse();
});

it('redirects a guest to the login page of the default panel', function (): void {
    $this->get('/admin/screen/lock')
        ->assertRedirect(filament()->getPanel('admin')->getLoginUrl());
});

it('redirects a guest to the login page of the panel they are on', function (): void {
    $this->get('/staff/screen/lock')
        ->assertRedirect(filament()->getPanel('staff')->getLoginUrl());
});

it('sends a guest to this panel\'s login and keeps the intended URL for after login', function (): void {
    // An earlier visit to a guarded page of another panel left url.intended behind.
    $this->withSession(['url.intended' => url('/staff/secret')])
        ->get('/admin/screen/lock')
        ->assertRedirect(filament()->getPanel('admin')->getLoginUrl())
        ->assertSessionHas('url.intended', url('/staff/secret'));
});

it('redirects to the panel when the session was never locked', function (): void {
    $this->actingAs(createUser())
        ->get('/admin/screen/lock')
        ->assertRedirect('/admin');
});

it('redirects to the panel when the session has been unlocked', function (): void {
    // After a successful unlock, sessionRegenerate() stores lockscreen = false.
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => false])
        ->get('/admin/screen/lock')
        ->assertRedirect('/admin');
});

it('keeps an unlocked user on the panel they are on', function (): void {
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => false])
        ->get('/staff/screen/lock')
        ->assertRedirect('/staff');
});

it('sends an unlocked user to the intended URL when there is one', function (): void {
    $this->actingAs(createUser())
        ->withSession(['lockscreen' => false, 'url.intended' => url('/admin/secret')])
        ->get('/staff/screen/lock')
        ->assertRedirect(url('/admin/secret'));
});
