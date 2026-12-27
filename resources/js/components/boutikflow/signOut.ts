import { router } from '@inertiajs/vue3';
import { logout } from '@/routes';

/** Sign out of the app: clear Inertia's cached pages, then visit the logout route (redirects to the login page). */
export function signOut() {
    router.flushAll();
    router.visit(logout());
}
