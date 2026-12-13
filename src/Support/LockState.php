<?php

namespace lockscreen\FilamentLockscreen\Support;

use Filament\Facades\Filament;
use Illuminate\Contracts\Session\Session;

/**
 * The locked/unlocked state and the idle timestamp, scoped to the panel's auth guard and user.
 *
 * The plugin used to keep a single "lockscreen" flag for the whole session. Panels (or guards)
 * sharing one browser session therefore shared one flag: unlocking a panel with one user's
 * password also cleared the lock of another user's panel. Scoping the state by guard and user
 * keeps an unlock from clearing a lock that belongs to someone else.
 */
final class LockState
{
    /**
     * The identity the state belongs to: the current panel's guard and authenticated user.
     *
     * The separator is not a dot on purpose: the session store treats dotted keys as nested
     * arrays, which would make the scoped key collide with the legacy "lockscreen" flag.
     */
    public static function context(): string
    {
        $panel = Filament::getCurrentPanel();
        $guard = $panel?->getAuthGuard() ?? config('auth.defaults.guard', 'web');
        $id = $panel ? $panel->auth()->id() : auth()->guard($guard)->id();

        return $guard.':'.($id ?? 'guest');
    }

    public static function lockKey(): string
    {
        return 'lockscreen_state:'.self::context();
    }

    public static function activityKey(): string
    {
        return 'lockscreen_activity:'.self::context();
    }

    public static function isLocked(?Session $session = null): bool
    {
        $session ??= app('session.store');

        if ((bool) $session->get(self::lockKey()) === true) {
            return true;
        }

        // Sessions locked before the lock key was scoped only carry the old session-wide flag.
        // Keep them locked rather than letting an upgrade silently unlock an unattended session.
        return (bool) $session->get('lockscreen') === true;
    }

    public static function lock(?Session $session = null): void
    {
        $session ??= app('session.store');

        $session->put(self::lockKey(), true);
        // Kept in sync for code and tests that still read the old key. It is not what clears a
        // lock: only the scoped key of the identity that unlocks is cleared.
        $session->put('lockscreen', true);

        self::touch($session);
    }

    public static function unlock(?Session $session = null): void
    {
        $session ??= app('session.store');

        $session->put(self::lockKey(), false);
        $session->put('lockscreen', false);

        self::touch($session);
    }

    public static function lastActivity(?Session $session = null): ?int
    {
        $session ??= app('session.store');

        $value = $session->get(self::activityKey()) ?? $session->get('session_last_activity');

        return is_numeric($value) ? (int) $value : null;
    }

    public static function touch(?Session $session = null): void
    {
        $session ??= app('session.store');

        $now = time();

        $session->put(self::activityKey(), $now);
        $session->put('session_last_activity', $now);
    }
}
