<?php

namespace lockscreen\FilamentLockscreen\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use lockscreen\FilamentLockscreen\Lockscreen;

/**
 * The default panel ("admin"), set up as the README describes.
 */
class TestPanelProvider extends PanelProvider
{
    protected string $panelId = 'admin';

    protected string $panelPath = 'admin';

    public function panel(Panel $panel): Panel
    {
        return $this->configurePanel($panel, 'admin')->default();
    }

    protected function configurePanel(Panel $panel, string $id): Panel
    {
        return $panel
            ->default($this->panelId === 'admin')
            ->id($this->panelId)
            ->path($this->panelPath)
            ->login()
            ->pages([SecretPage::class])
            ->plugins([Lockscreen::make()->enablePlugin()])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
