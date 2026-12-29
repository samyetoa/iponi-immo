import { usePage } from '@inertiajs/vue3';
import { onMounted, ref, type Ref } from 'vue';
import { goToLogin, touchSession } from '@/lib/sessionExpiry';

/**
 * The phone app keeps its own navigation stack, so the browser URL never changes while moving between screens.
 * To read the same database data the desktop pages receive (settings, users, commissions...), a screen asks the
 * server for that page's props through the normal Inertia JSON protocol, without navigating.
 */
export async function fetchPageProps<T = Record<string, unknown>>(
    url: string,
    component: string,
    only?: string[],
): Promise<T> {
    const page = usePage();
    const headers: Record<string, string> = {
        Accept: 'text/html, application/xhtml+xml',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Inertia': 'true',
    };
    if (page.version) headers['X-Inertia-Version'] = String(page.version);
    if (only?.length) {
        headers['X-Inertia-Partial-Component'] = component;
        headers['X-Inertia-Partial-Data'] = only.join(',');
    }
    const res = await fetch(url, { headers, credentials: 'same-origin' });
    if (res.status === 401 || res.status === 419) {
        goToLogin();
    }
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const json = await res.json();
    // An expired session is redirected to the login page instead of the requested one.
    if (typeof json.component === 'string' && json.component.startsWith('auth/')) {
        goToLogin();
        throw new Error('Session expired');
    }
    touchSession();
    return json.props as T;
}

/** Load a desktop page's props once when the screen opens; `reload()` after every save. */
export function useServerPage<T = Record<string, any>>(
    url: string | (() => string),
    component: string,
    only?: string[],
) {
    const data = ref<T | null>(null) as Ref<T | null>;
    const loading = ref(true);
    const error = ref('');
    const reload = async () => {
        loading.value = true;
        error.value = '';
        try {
            data.value = await fetchPageProps<T>(
                typeof url === 'function' ? url() : url,
                component,
                only,
            );
        } catch (e) {
            error.value =
                e instanceof Error ? e.message : 'Could not load data';
        } finally {
            loading.value = false;
        }
    };
    onMounted(reload);
    return { data, loading, error, reload };
}

export const firstError = (e: Record<string, string>) =>
    Object.values(e)[0] ?? 'Something went wrong';
