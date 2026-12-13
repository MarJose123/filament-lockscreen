<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use lockscreen\FilamentLockscreen\Tests\Fixtures\SecretPage;
use lockscreen\FilamentLockscreen\Tests\Fixtures\User;

beforeEach(function (): void {
    SecretPage::$revealed = 0;
    SecretPage::$refreshed = 0;

    $this->actingAs(User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
    ]));
});

/**
 * Render the secret page and return its Livewire snapshot, as an open browser tab holds it.
 */
function secretPageSnapshot(): string
{
    $html = test()->get('/admin/secret')->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $snapshot) {
        $snapshot = html_entity_decode($snapshot, ENT_QUOTES);

        if (array_key_exists('isSecretPage', json_decode($snapshot, true)['data'] ?? [])) {
            return $snapshot;
        }
    }

    throw new RuntimeException('No snapshot of the secret page found.');
}

/**
 * Call reveal() on the secret page through the Livewire update endpoint, like the browser does.
 */
function callReveal(string $snapshot)
{
    return test()
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => new stdClass,
                'calls' => [['method' => 'reveal', 'params' => []]],
            ]],
        ]);
}

/**
 * Send a Livewire property update for the secret page, like the browser does.
 */
function updateSecretPage(string $snapshot)
{
    return test()
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => ['isSecretPage' => true],
                'calls' => [],
            ]],
        ]);
}

it('redirects a page visit to the lockscreen while locked', function (): void {
    $this->withSession(['lockscreen' => true])
        ->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));
});

it('blocks HEAD requests to protected pages while locked', function (): void {
    $this->withSession(['lockscreen' => true])
        ->head('/admin/secret')
        ->assertStatus(303)
        ->assertRedirect(route('lockscreen.admin.page'));
});

it('allows access to the lockscreen page while locked', function (): void {
    $this->withSession(['lockscreen' => true])
        ->get(route('lockscreen.admin.page'))
        ->assertOk();
});

it('allows the lock-session route while locked', function (): void {
    $this->withSession(['lockscreen' => true])
        ->post(route('lockscreen.admin.lock-session'))
        ->assertRedirect(route('lockscreen.admin.page'));
});

it('redirects protected write requests to the lockscreen while locked', function (): void {
    registerProtectedWriteRoute();

    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        $this->withSession(['lockscreen' => true])
            ->call($method, '/admin/protected-write')
            ->assertStatus(303)
            ->assertRedirect(route('lockscreen.admin.page'));
    }

    expect(session('protected_write_reached'))->toBeNull();
});

it('does not let the X-Livewire header skip the lockscreen', function (): void {
    $this->withSession(['lockscreen' => true])
        ->withHeaders(['X-Livewire' => '1'])
        ->get('/admin/secret')
        ->assertRedirect(route('lockscreen.admin.page'));
});

it('runs Livewire actions while unlocked', function (): void {
    callReveal(secretPageSnapshot())->assertOk();

    expect(SecretPage::$revealed)->toBe(1);
});

it('blocks Livewire actions of an already open page while locked', function (): void {
    $snapshot = secretPageSnapshot();

    $this->withSession(['lockscreen' => true]);

    callReveal($snapshot)->assertRedirect(route('lockscreen.admin.page'));

    expect(SecretPage::$revealed)->toBe(0);
});

it('blocks Livewire property updates of an already open page while locked', function (): void {
    $snapshot = secretPageSnapshot();

    $this->withSession(['lockscreen' => true]);

    updateSecretPage($snapshot)
        ->assertRedirect(route('lockscreen.admin.page'));
});

/**
 * Turn on the plugin's idle timeout for the test panel.
 */
function enableIdleTimeout(int $seconds): void
{
    Filament::getPanel('admin')->getPlugin('filament-lockscreen')->enableIdleTimeout($seconds);
}

function registerProtectedWriteRoute(): void
{
    $panel = Filament::getPanel('admin');

    Route::match(['POST', 'PUT', 'PATCH', 'DELETE'], '/admin/protected-write', function () {
        session()->put('protected_write_reached', true);

        return response()->noContent();
    })->middleware([
        ...$panel->getMiddleware(),
        ...$panel->getAuthMiddleware(),
    ]);
}

/**
 * Pretend the last user activity happened at $timestamp for the current panel identity.
 */
function withLastActivity(int $timestamp): void
{
    test()->withSession([
        'lockscreen_activity:'.Filament::getPanel('admin')->getAuthGuard().':'.auth()->id() => $timestamp,
        'session_last_activity' => $timestamp,
    ]);
}

it('locks idle sessions before protected write requests', function (): void {
    enableIdleTimeout(60);
    registerProtectedWriteRoute();

    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        withLastActivity(time() - 3600);

        $this->call($method, '/admin/protected-write')
            ->assertStatus(303)
            ->assertRedirect(route('lockscreen.admin.page'));
    }

    expect(session('lockscreen'))->toBeTrue()
        ->and(session('protected_write_reached'))->toBeNull();
});

it('blocks a method-spoofed protected write while locked', function (): void {
    registerProtectedWriteRoute();

    $this->withSession(['lockscreen' => true])
        ->post('/admin/protected-write', ['_method' => 'DELETE'])
        ->assertStatus(303)
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('protected_write_reached'))->toBeNull();
});

it('blocks a header-spoofed DELETE request while locked', function (): void {
    $panel = Filament::getPanel('admin');

    Route::delete('/admin/protected-delete', function () {
        session()->put('protected_delete_reached', true);

        return response()->noContent();
    })->middleware([
        ...$panel->getMiddleware(),
        ...$panel->getAuthMiddleware(),
    ]);

    $this->withSession(['lockscreen' => true])
        ->post('/admin/protected-delete', [], ['X-HTTP-METHOD-OVERRIDE' => 'DELETE'])
        ->assertStatus(303)
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('protected_delete_reached'))->toBeNull();
});

it('counts active protected write requests as activity', function (): void {
    enableIdleTimeout(60);
    registerProtectedWriteRoute();
    $lastActivity = time() - 30;

    withLastActivity($lastActivity);

    $this->post('/admin/protected-write')
        ->assertNoContent();

    expect(session('protected_write_reached'))->toBeTrue()
        ->and(session('session_last_activity'))->toBeGreaterThan($lastActivity);
});

/**
 * Send a Livewire poll ($refresh, no updates) for the secret page, like wire:poll does.
 */
function pollSecretPage(string $snapshot)
{
    return test()
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => new stdClass,
                'calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => 'poll']]],
            ]],
        ]);
}

/**
 * Send a Livewire method poll for the secret page, like wire:poll="refreshData" does.
 */
function pollSecretPageWithMethod(string $snapshot)
{
    return test()
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => new stdClass,
                'calls' => [['method' => 'refreshData', 'params' => [], 'metadata' => ['type' => 'poll']]],
            ]],
        ]);
}

it('locks an idle session on a Livewire action of an already open page', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();

    withLastActivity(time() - 3600);

    callReveal($snapshot)->assertRedirect(route('lockscreen.admin.page'));

    expect(SecretPage::$revealed)->toBe(0)
        ->and(session('lockscreen'))->toBeTrue();
});

it('locks an idle session on a Livewire property update of an already open page', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();

    withLastActivity(time() - 3600);

    updateSecretPage($snapshot)
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('lockscreen'))->toBeTrue();
});

it('counts Livewire property updates of an active session as activity', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();

    withLastActivity(time() - 30);

    updateSecretPage($snapshot)->assertOk();

    expect(session('lockscreen'))->not->toBeTrue()
        ->and(session('session_last_activity'))->toBeGreaterThanOrEqual(time() - 5);
});

it('does not count a Livewire poll as activity', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();
    $lastActivity = time() - 30;

    withLastActivity($lastActivity);

    pollSecretPage($snapshot)->assertOk();

    expect(session('session_last_activity'))->toBe($lastActivity);
});

it('locks an idle session on a Livewire poll instead of refreshing it', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();

    withLastActivity(time() - 3600);

    pollSecretPage($snapshot)
        ->assertRedirect(route('lockscreen.admin.page'));

    expect(session('lockscreen'))->toBeTrue();
});

it('does not count a method-based Livewire poll as activity', function (): void {
    enableIdleTimeout(60);
    $snapshot = secretPageSnapshot();
    $lastActivity = time() - 30;

    withLastActivity($lastActivity);

    pollSecretPageWithMethod($snapshot)->assertOk();

    expect(SecretPage::$refreshed)->toBe(1)
        ->and(session('session_last_activity'))->toBe($lastActivity);
});

it('ignores session age for Livewire actions when the idle timeout is off', function (): void {
    $snapshot = secretPageSnapshot();

    withLastActivity(time() - 3600);

    callReveal($snapshot)->assertOk();

    expect(SecretPage::$revealed)->toBe(1);
});
