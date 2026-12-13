<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use lockscreen\FilamentLockscreen\Http\Livewire\LockerScreen;
use lockscreen\FilamentLockscreen\Tests\Fixtures\User;

function lockScopingUser(string $email): User
{
    return User::query()->create([
        'name' => 'Lock Scoping User',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);
}

it('does not unlock another guard\'s panel when one panel is unlocked', function (): void {
    config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);

    $userA = lockScopingUser('a@example.com');
    $userB = lockScopingUser('b@example.com');

    Filament::getPanel('staff')->authGuard('admin');

    $this->actingAs($userA, 'web');
    $this->actingAs($userB, 'admin');

    // A locks the admin panel.
    $this->post('/admin/lock-session')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('lockscreen_state:web:'.$userA->getAuthIdentifier()))->toBeTrue()
        ->and(session('lockscreen'))->toBeTrue();

    // B unlocks the staff panel with B's own password.
    Filament::setCurrentPanel(Filament::getPanel('staff'));

    Livewire::test(LockerScreen::class)
        ->set('data.password', 'password')
        ->call('authenticate');

    expect(session('lockscreen'))->toBeFalse()
        ->and(session('lockscreen_state:admin:'.$userB->getAuthIdentifier()))->toBeFalse();

    // B's unlock must not have cleared A's lock.
    $this->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('lockscreen_state:web:'.$userA->getAuthIdentifier()))->toBeTrue();

    // B's own panel is usable.
    $this->get('/staff/secret')->assertOk();
});

it('allows logging out while locked', function (): void {
    $this->actingAs(lockScopingUser('logout@example.com'))
        ->withSession(['lockscreen' => true]);

    $this->post('/admin/logout')
        ->assertRedirect('/admin/login');

    expect(auth()->check())->toBeFalse();
});

it('ignores an external referer when remembering the intended url', function (): void {
    $this->actingAs(lockScopingUser('external-referer@example.com'))
        ->withSession(['lockscreen' => true])
        ->withHeaders(['Referer' => 'https://evil.example/phish'])
        ->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('url.intended'))->toBe('/admin');
});

it('keeps a same-origin referer as the intended url', function (): void {
    $referer = url('/admin/secret');

    $this->actingAs(lockScopingUser('same-origin-referer@example.com'))
        ->withSession(['lockscreen' => true])
        ->withHeaders(['Referer' => $referer])
        ->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('url.intended'))->toBe($referer);
});

it('falls back to the panel path when no referer is sent', function (): void {
    $this->actingAs(lockScopingUser('no-referer@example.com'))
        ->withSession(['lockscreen' => true])
        ->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('url.intended'))->toBe('/admin');
});

it('ignores an external referer when locking from the panel', function (): void {
    $this->actingAs(lockScopingUser('lock-referer@example.com'))
        ->withHeaders(['Referer' => 'https://evil.example/phish'])
        ->post('/admin/lock-session')
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('url.intended'))->toBe('/admin');
});

it('uses the configured decay for the unlock rate limit', function (): void {
    $this->actingAs(lockScopingUser('rate-limit@example.com'))
        ->withSession(['lockscreen' => true]);

    Filament::getPanel('admin')->getPlugin('filament-lockscreen')->enableRateLimit(5, 5);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(LockerScreen::class)
        ->set('data.password', 'wrong-password')
        ->call('authenticate');

    $key = 'livewire-rate-limiter:'.sha1(LockerScreen::class.'|authenticate|'.request()->ip());

    expect(RateLimiter::availableIn($key))->toBeGreaterThan(120);
});

it('ignores an external referer when a guest tries to lock', function (): void {
    $this->withHeaders(['Referer' => 'https://evil.example/phish'])
        ->post('/admin/lock-session')
        ->assertRedirect(filament()->getPanel('admin')->getLoginUrl());

    expect(session('url.intended'))->toBe('/admin');
});
