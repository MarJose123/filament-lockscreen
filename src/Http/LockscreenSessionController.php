<?php

namespace lockscreen\FilamentLockscreen\Http;

use Exception;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use lockscreen\FilamentLockscreen\Support\LockState;
use lockscreen\FilamentLockscreen\Support\SafeIntendedUrl;

class LockscreenSessionController
{
    /**
     * @throws Exception
     */
    public function lockSession(): RedirectResponse
    {
        $currentPanel = filament()->getCurrentPanel();
        /**
         * Check if the request is still authenticated or not before rendering the page,
         * if not authenticated, then redirect to the login page of the current panel, or default panel if the current panel could not be detected.
         */
        if (! Filament::auth()->check()) {
            $intended = SafeIntendedUrl::from(request());

            if (filament()->getCurrentPanel()) {
                return redirect()->setIntendedUrl($intended)
                    ->to(filament()->getCurrentPanel()->getLoginUrl());
            }

            return redirect()->setIntendedUrl($intended)
                ->to(filament()->getDefaultPanel()->getLoginUrl());
        }

        LockState::lock();
        redirect()->setIntendedUrl(SafeIntendedUrl::from(request()));

        return to_route("lockscreen.{$currentPanel->getId()}.page");
    }
}
