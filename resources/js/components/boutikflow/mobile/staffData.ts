import { reactive, ref } from 'vue';
import type { UserCommission } from '../commissionTypes';
import {
    roles,
    users,
    type ActivityEntry,
    type AppUser,
    type RoleRow,
} from '../usersData';
import { fetchPageProps } from './serverData';

/** Database data of the Users and My-profile desktop pages, shared by the phone screens that show them. */
export const staffActivity = reactive<Record<string, ActivityEntry[]>>({});
export const staffCommission = reactive<Record<string, UserCommission>>({});
export const staffLoading = ref(false);
export const canManageUsers = ref(false);

const merge = (list: AppUser[]) => {
    for (const u of list) {
        const i = users.findIndex((x) => x.id === u.id);
        if (i >= 0) Object.assign(users[i], u);
        else users.push({ ...u });
    }
};
const setRoles = (list: RoleRow[]) =>
    roles.splice(0, roles.length, ...list.map((r) => ({ ...r, on: [...r.on] })));

/** Same data as /configuration/users (admins and user managers only). */
export async function loadStaff() {
    staffLoading.value = true;
    try {
        const p = await fetchPageProps<{
            canManageUsers: boolean;
            users: AppUser[];
            roles: RoleRow[];
            activity: Record<string, ActivityEntry[]>;
            commission?: Record<string, UserCommission>;
        }>('/configuration/users', 'manager/Users');
        canManageUsers.value = p.canManageUsers;
        merge(p.users);
        setRoles(p.roles);
        Object.assign(staffActivity, p.activity ?? {});
        Object.assign(staffCommission, p.commission ?? {});
    } finally {
        staffLoading.value = false;
    }
}

/** Same data as /configuration/profile (the signed-in user's own page). */
export async function loadSelf() {
    staffLoading.value = true;
    try {
        const p = await fetchPageProps<{
            profile: AppUser;
            roles: RoleRow[];
            activity: ActivityEntry[];
            commission?: UserCommission | null;
        }>('/configuration/profile', 'manager/Profile');
        merge([p.profile]);
        if (p.roles.length) setRoles(p.roles);
        staffActivity[p.profile.id] = p.activity ?? [];
        if (p.commission) staffCommission[p.profile.id] = p.commission;
    } finally {
        staffLoading.value = false;
    }
}
