<?php

use Filament\Facades\Filament;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use lockscreen\FilamentLockscreen\Tests\Fixtures\SecretPage;
use lockscreen\FilamentLockscreen\Tests\Fixtures\User;

it('counts a user-triggered Livewire method as idle-timeout activity', function (): void {
    SecretPage::$revealed = 0;

    $this->actingAs(User::query()->create([
        'name' => 'Review User',
        'email' => 'review@example.com',
        'password' => bcrypt('password'),
    ]));

    Filament::getPanel('admin')->getPlugin('filament-lockscreen')->enableIdleTimeout(60);

    $html = $this->get('/admin/secret')->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    $snapshot = null;

    foreach ($matches[1] as $candidate) {
        $candidate = html_entity_decode($candidate, ENT_QUOTES);

        if (array_key_exists('isSecretPage', json_decode($candidate, true)['data'] ?? [])) {
            $snapshot = $candidate;
            break;
        }
    }

    expect($snapshot)->not->toBeNull();

    $this->withSession(['session_last_activity' => time() - 30]);

    test()
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => new stdClass,
                'calls' => [['method' => 'reveal', 'params' => []]],
            ]],
        ])
        ->assertOk();

    expect(SecretPage::$revealed)->toBe(1)
        ->and(session('session_last_activity'))->toBeGreaterThanOrEqual(time() - 5);
});