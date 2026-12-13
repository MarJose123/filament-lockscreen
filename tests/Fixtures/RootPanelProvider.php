<?php

namespace lockscreen\FilamentLockscreen\Tests\Fixtures;

/**
 * A second panel mounted at the root path (->path('')), e.g. an admin-only app or subdomain.
 */
class RootPanelProvider extends TestPanelProvider
{
    protected string $panelId = 'root';

    protected string $panelPath = '';
}
