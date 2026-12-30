import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useBoutikFlowStore } from './useBoutikFlowStore';
import type { RoleRow } from './usersData';

const saving = ref(false);

/** Switches of the "Roles & permissions" tab (desktop and phone), saved on the server one at a time. */
export function useRolePermissions() {
    const { pushToast } = useBoutikFlowStore();

    /** Administrators only, and not where the server would refuse it (see Role::canChangePermission). */
    const canSwitch = (role: RoleRow, i: number) =>
        !saving.value && (role.editable?.[i] ?? false);

    // The switch moves at once and goes back unless the server confirms.
    const switchPermission = (role: RoleRow, i: number, permission: string) => {
        if (!canSwitch(role, i)) return;
        const on = !role.on[i];
        let saved = false;
        let reason: string | undefined;
        role.on[i] = on;
        saving.value = true;
        router.post(
            '/configuration/roles/permissions',
            { role: role.name, permission, on },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    saved = true;
                    pushToast('Role permissions saved', undefined, 'emerald');
                },
                onError: (e) => {
                    reason = Object.values(e)[0];
                },
                onFinish: () => {
                    saving.value = false;
                    if (saved) return;
                    role.on[i] = !on;
                    pushToast('Could not save', reason ?? 'Something went wrong', 'amber');
                },
            },
        );
    };

    return { canSwitch, switchPermission };
}
