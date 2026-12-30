import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { users, type AppUser } from './usersData';
import { zones } from './zonesData';

/** The signed-in user; set from the server. */
export const actingUserId = ref('');
const NOBODY: AppUser = {
    id: '',
    name: '',
    title: '',
    email: '',
    phone: '',
    role: '',
    active: true,
    last: '',
    joined: '',
};
// Every page carries the signed-in user (dbActingUser), also pages that load no user list: use it first,
// so the name, role and initials are right on every page and right after a profile change.
export const actingUser = computed(
    () =>
        (usePage().props as { dbActingUser?: AppUser | null }).dbActingUser ??
        users.find((u) => u.id === actingUserId.value) ??
        NOBODY,
);

/** Initials of a name for an avatar: "Vounda Samuel" → "VS". */
export const initialsOf = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .map((w) => w[0]!.toUpperCase())
        .slice(0, 2)
        .join('') || '?';

/** Administrators manage everything; every other user only the zones the server lets them see. */
export const isAdmin = computed(
    () =>
        actingUser.value.role === 'Administrator' ||
        // Every page carries the signed-in user, so admin-only links (sidebar) stay even when
        // the page does not load the whole catalog that fills `users`.
        (usePage().props as { dbActingUser?: { role?: string } | null })
            .dbActingUser?.role === 'Administrator',
);

/**
 * Zone managers (Property Manager role) only get their dashboard, agenda, spaces, tenants, subscriptions, billing and
 * profile. The server enforces it (EnsurePortalAccess); this only hides the links it would refuse.
 */
export const isZoneManager = computed(
    () =>
        (usePage().props as { dbActingUser?: { role?: string } | null })
            .dbActingUser?.role === 'Property Manager',
);

/** Whether the signed-in user's role has a permission (Users & User Roles > Roles & permissions); the server enforces it. */
export const can = (permission: string) =>
    (
        usePage().props as { dbActingUser?: { permissions?: string[] } | null }
    ).dbActingUser?.permissions?.includes(permission) ?? false;

/** null = no restriction (admin). Everyone else: the zones the server sent, which it already limits to the account. */
export const allowedZoneIds = computed<Set<string> | null>(() =>
    isAdmin.value
        ? null
        : new Set(zones.map((z) => z.id)),
);

export const inScope = (zoneId: string) =>
    allowedZoneIds.value === null || allowedZoneIds.value.has(zoneId);
export const visibleZones = computed(() => zones.filter((z) => inScope(z.id)));
