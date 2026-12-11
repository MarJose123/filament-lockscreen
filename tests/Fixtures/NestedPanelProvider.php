<?php

namespace lockscreen\FilamentLockscreen\Tests\Fixtures;

/**
 * A third panel whose path has more than one segment (->path('app/admin')).
 */
class NestedPanelProvider extends TestPanelProvider
{
    protected string $panelId = 'nested';

    protected string $panelPath = 'app/admin';
}
