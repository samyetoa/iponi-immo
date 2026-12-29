import { router } from '@inertiajs/vue3';

/**
 * Most screens work on data already loaded in the browser, so a user can keep clicking long after the server
 * session has expired. The server session only lasts `sessionLifetime` minutes after the last request, so
 * this watcher remembers when the server was last reached and sends the user to the login page once that
 * time has passed. It never pings the server itself: that would keep the session alive forever.
 */
let lifetimeMs: number | null = null;
let lastContact = Date.now();
let redirecting = false;

/** Call after any request that reached the server outside Inertia visits (they are tracked already). */
export function touchSession(): void {
    lastContact = Date.now();
}

/** Leave for the login page, once. A still-valid session just bounces back to the dashboard. */
export function goToLogin(): void {
    if (redirecting) {
        return;
    }

    redirecting = true;
    window.location.assign('/login');
}

function readLifetime(props: Record<string, unknown>): void {
    const signedIn = Boolean((props.auth as { user?: unknown } | undefined)?.user);
    const minutes = Number(props.sessionLifetime);
    lifetimeMs = signedIn && minutes > 0 ? minutes * 60_000 : null;
}

function check(): void {
    if (lifetimeMs !== null && Date.now() - lastContact >= lifetimeMs) {
        goToLogin();
    }
}

export function initializeSessionExpiry(): void {
    // Server-side rendering has no browser (no window, no timers to watch): nothing to do there.
    if (typeof window === 'undefined') return;

    router.on('navigate', (event) => {
        readLifetime(event.detail.page.props as Record<string, unknown>);
        if (event.detail.type === 'initial') {
            touchSession();
        }
    });
    router.on('success', (event) => {
        readLifetime(event.detail.page.props as Record<string, unknown>);
        touchSession();
    });
    router.on('error', () => touchSession());

    // A request made after expiry (or with a stale form token) is answered 419 / 401: go and sign in again.
    router.on('httpException', (event) => {
        if ([401, 419].includes(event.detail.response.status)) {
            goToLogin();
            return false;
        }
    });

    // Timers sleep with the tab or the laptop, so check again as soon as the user comes back.
    window.setInterval(check, 30_000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            check();
        }
    });
    window.addEventListener('focus', check);
}
