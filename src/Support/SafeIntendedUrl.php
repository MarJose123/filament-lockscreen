<?php

namespace lockscreen\FilamentLockscreen\Support;

use Filament\Facades\Filament;
use Illuminate\Http\Request;

final class SafeIntendedUrl
{
    /**
     * The URL to return to after unlocking.
     *
     * Only a same-origin referer is trusted. Otherwise a link from an external site could be
     * stored as url.intended and turn the redirect after unlocking into an open redirect.
     */
    public static function from(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $origin = $request->getSchemeAndHttpHost();

        if ($referer !== '' && ($referer === $origin || str_starts_with($referer, $origin.'/'))) {
            return $referer;
        }

        $path = Filament::getCurrentPanel()?->getPath()
            ?? Filament::getDefaultPanel()->getPath();

        return '/'.ltrim($path, '/');
    }
}
