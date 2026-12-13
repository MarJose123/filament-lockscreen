<?php

namespace lockscreen\FilamentLockscreen\Tests\Fixtures;

use Filament\Panel;

/**
 * A second, non-default panel ("staff") with the plugin.
 */
class StaffPanelProvider extends TestPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->configurePanel($panel, 'staff');
    }
}
