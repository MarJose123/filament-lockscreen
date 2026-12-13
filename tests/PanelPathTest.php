<?php

use Livewire\Mechanisms\HandleRequests\HandleRequests;
use lockscreen\FilamentLockscreen\Tests\Fixtures\SecretPage;
use lockscreen\FilamentLockscreen\Tests\Fixtures\User;

/**
 * The lock must hold on every page of a panel, whatever the panel's path:
 * 'admin' (TestPanelProvider), 'staff' (StaffPanelProvider), '' (RootPanelProvider) and
 * 'app/admin' (NestedPanelProvider).
 */
beforeEach(function (): void {
    SecretPage::$revealed = 0;

    $this->actingAs(User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
    ]));
});

/**
 * Render the secret page at $uri and return its Livewire snapshot, as an open browser tab holds it.
 */
function secretPageSnapshotAt(string $uri): string
{
    $html = test()->get($uri)->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $snapshot) {
        $snapshot = html_entity_decode($snapshot, ENT_QUOTES);

        if (array_key_exists('isSecretPage', json_decode($snapshot, true)['data'] ?? [])) {
            return $snapshot;
        }
    }

    throw new RuntimeException("No snapshot of the secret page found at {$uri}.");
}

function callRevealOn(string $snapshot)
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

dataset('panels', [
    'path admin' => ['admin', '/admin/secret'],
    'path staff' => ['staff', '/staff/secret'],
    'root path' => ['root', '/secret'],
    'nested path' => ['nested', '/app/admin/secret'],
]);

it('redirects a page visit to the lockscreen while locked', function (string $panelId, string $uri): void {
    $this->withSession(['lockscreen' => true])
        ->get($uri)
        ->assertRedirect(route("lockscreen.{$panelId}.page"));
})->with('panels');

it('blocks Livewire actions of an already open page while locked', function (string $panelId, string $uri): void {
    $snapshot = secretPageSnapshotAt($uri);

    $this->withSession(['lockscreen' => true]);

    callRevealOn($snapshot)->assertRedirect(route("lockscreen.{$panelId}.page"));

    expect(SecretPage::$revealed)->toBe(0);
})->with('panels');

it('serves pages and Livewire actions while unlocked', function (string $panelId, string $uri): void {
    callRevealOn(secretPageSnapshotAt($uri))->assertOk();

    expect(SecretPage::$revealed)->toBe(1);
})->with('panels');

it('still serves the lockscreen page itself while locked', function (string $panelId): void {
    $this->withSession(['lockscreen' => true])
        ->get(route("lockscreen.{$panelId}.page"))
        ->assertOk();
})->with([['admin'], ['staff'], ['root'], ['nested']]);
