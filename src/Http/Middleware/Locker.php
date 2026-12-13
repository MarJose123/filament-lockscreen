<?php

namespace lockscreen\FilamentLockscreen\Http\Middleware;

use Closure;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\LivewireManager;
use lockscreen\FilamentLockscreen\Lockscreen;
use lockscreen\FilamentLockscreen\Support\LockState;
use lockscreen\FilamentLockscreen\Support\SafeIntendedUrl;

class Locker
{
    /**
     * @return RedirectResponse|mixed
     *
     * @throws Exception
     */
    public function handle(Request $request, Closure $next): mixed
    {
        /**
         *  Livewire requests (component updates) run this middleware through Livewire's persistent
         *  middleware, with the method and path of the page the component lives on. They must respect
         *  the lock too: otherwise every action on a page that is still open (another tab, the back
         *  button) keeps working while the screen is locked, and any request can skip the lock just
         *  by sending the "X-Livewire" header. The idle timeout applies to them as well, else a page
         *  left open keeps working long after it should have locked. A component action or update
         *  counts as user activity; a poll does not, so polling cannot keep an idle
         *  session open.
         */
        // Logging out must always be possible, including from the lock screen's "switch account"
        // action. It only ends the session, so it cannot be used to bypass the lock.
        if ($request->routeIs('filament.*.auth.logout')) {
            return $next($request);
        }

        if ($this->isLivewireRequest()) {
            if ($this->isLocked($request) && $this->isSegmentMatched($request)) {
                return to_route("lockscreen.{$this->panelId()}.page");
            }

            if ($this->hasIdleTimedOut($request)) {
                LockState::lock($request->session());

                return to_route("lockscreen.{$this->panelId()}.page");
            }

            if (Lockscreen::get()->isEnableIdleTimeout() && $this->isUserInteraction()) {
                LockState::touch($request->session());
            }

            return $next($request);
        }

        /**
         *  Normal Lock session
         */
        if ($this->isLocked($request) && $this->isSegmentMatched($request)) {
            redirect()->setIntendedUrl(SafeIntendedUrl::from($request));

            return to_route("lockscreen.{$this->panelId()}.page", [], $request->isMethod('GET') ? 302 : 303);
        }

        /**
         *  Idle Lock session
         */
        $enableIdle = Lockscreen::get()->isEnableIdleTimeout();
        $idleTimeout = Lockscreen::get()->getIdleTimeout();

        if ($enableIdle) {
            $lastActivity = LockState::lastActivity($request->session());

            if ($lastActivity && (time() - $lastActivity) > $idleTimeout) {
                LockState::lock($request->session());

                return to_route("lockscreen.{$this->panelId()}.page", [], $request->isMethod('GET') ? 302 : 303);
            }

            LockState::touch($request->session());
        }

        return $next($request);
    }

    protected function isLocked(Request $request): bool
    {
        return LockState::isLocked($request->session());
    }

    protected function hasIdleTimedOut(Request $request): bool
    {
        $lastActivity = LockState::lastActivity($request->session());

        return Lockscreen::get()->isEnableIdleTimeout()
            && $lastActivity
            && (time() - $lastActivity) > Lockscreen::get()->getIdleTimeout();
    }

    /**
     * The panel whose lock screen the request is redirected to.
     */
    protected function panelId(): string
    {
        return filament()->getCurrentPanel()?->getId()
            ?? filament()->getDefaultPanel()->getId();
    }

    /**
     * Whether the current Livewire update carries something the user did (a property update or
     * a method call), as opposed to a poll that only re-renders the component.
     */
    protected function isUserInteraction(): bool
    {
        foreach ((array) request()->input('components', []) as $component) {
            if (filled($component['updates'] ?? null)) {
                return true;
            }

            foreach ((array) ($component['calls'] ?? []) as $call) {
                if (($call['method'] ?? null) !== '$refresh' && ($call['metadata']['type'] ?? null) !== 'poll') {
                    return true;
                }
            }
        }

        return false;
    }

    protected function isSegmentMatched($request): bool
    {
        // Keep the inner slashes: a panel path can have several segments (e.g. 'app/admin').
        $guardLockPath = Str::of((string) filament()->getCurrentPanel()?->getPath())->trim('/');
        // the panel is using the root path '/': every request of this panel belongs to it
        if ($guardLockPath->isEmpty()) {
            return true;
        }

        return $request->is([$guardLockPath, $guardLockPath->append('/*')]);
    }

    protected function isLivewireRequest(): bool
    {
        return class_exists(LivewireManager::class) && app(LivewireManager::class)->isLivewireRequest();
    }
}
