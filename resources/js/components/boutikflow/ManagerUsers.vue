<script setup lang="ts">
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import { dateLocale } from '@/lib/dateLocale';
import {
    ArrowRight,
    CalendarDays,
    Check,
    ChevronDown,
    Download,
    Mail,
    Pencil,
    Phone,
    Search,
    ShieldCheck,
    UserPlus,
} from '@lucide/vue';
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import { btnGhost, btnPrimary, card, inputCls } from './shared';
import StatStrip from './StatStrip.vue';
import UserProfile from './UserProfile.vue';
import UserFormModal from './UserFormModal.vue';
import {
    ROLE_COLOR as FALLBACK_COLOR,
    type ActivityEntry,
    type AppUser as U,
    type RoleRow,
} from './usersData';
import type { UserCommission } from './commissionTypes';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{
    users: U[];
    tenantUsers: U[];
    roles: RoleRow[];
    perms: string[];
    canManageUsers: boolean;
    activity: Record<string, ActivityEntry[]>;
    commission?: Record<string, UserCommission>;
}>();
const { pushToast } = useBoutikFlowStore();

// Local working copies of the database rows (edits stay in the page until saving is wired to the server).
const users = reactive<U[]>([]);
const tenantUsers = reactive<U[]>([]);
const roles = reactive<RoleRow[]>([]);
const ROLE_COLOR = reactive<Record<string, string>>({});
watch(
    () => [props.users, props.tenantUsers, props.roles],
    () => {
        users.splice(0, users.length, ...props.users.map((u) => ({ ...u })));
        tenantUsers.splice(0, tenantUsers.length, ...props.tenantUsers.map((u) => ({ ...u })));
        roles.splice(
            0,
            roles.length,
            ...props.roles.map((r) => ({ ...r, on: [...r.on] })),
        );
        Object.keys(ROLE_COLOR).forEach((k) => delete ROLE_COLOR[k]);
        Object.assign(
            ROLE_COLOR,
            FALLBACK_COLOR,
            Object.fromEntries(
                props.roles
                    .filter((r) => r.color)
                    .map((r) => [r.name, r.color as string]),
            ),
        );
    },
    { immediate: true },
);
const perms = computed(() => props.perms);

// Tenants have no back-office permissions, so they are not listed in the Roles & permissions tab.
const staffRoles = computed(() => roles.filter((r) => r.name !== 'Tenant'));
const countOf = (role: string) => users.filter((u) => u.role === role).length;

type Tab = 'users' | 'tenants' | 'roles';
const tab = ref<Tab>('users');
const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const roleF = ref('');
const statusF = ref('');
const activeFilterCount = computed(
    () => [roleF.value, statusF.value].filter(Boolean).length,
);

// The Users tab and the Tenants tab each list their own accounts: never mixed in one table.
const activeList = computed(() => (tab.value === 'tenants' ? tenantUsers : users));

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return activeList.value.filter(
        (u) =>
            (tab.value === 'tenants' || !roleF.value || u.role === roleF.value) &&
            (!statusF.value || (statusF.value === 'Active') === u.active) &&
            (!s || `${u.name} ${u.email} ${u.role}`.toLowerCase().includes(s)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
watch([q, roleF, statusF, tab], () => {
    page.value = 1;
    expanded.value = new Set();
});
const resetFilters = () => {
    roleF.value = statusF.value = q.value = '';
};

const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((u) => u.id));
const isAll = computed(
    () =>
        allIds.value.length > 0 &&
        allIds.value.every((i) => selected.value.has(i)),
);
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allIds.value);
};

// Saved on the server; the switch flips at once and flips back if the server refuses.
const setActive = (ids: string[], active: boolean) => {
    const targets = activeList.value.filter((u) => ids.includes(u.id));
    const before = new Map(targets.map((u) => [u.id, u.active]));
    targets.forEach((u) => (u.active = active));
    router.post(
        '/configuration/users/active',
        { ids: ids.map(Number), active },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                pushToast(
                    active
                        ? ids.length > 1 ? 'Users activated' : 'User activated'
                        : ids.length > 1 ? 'Users deactivated' : 'User deactivated',
                    undefined,
                    'emerald',
                );
                selected.value = new Set();
            },
            onError: (e) => {
                targets.forEach((u) => (u.active = before.get(u.id) ?? u.active));
                pushToast('Could not save', Object.values(e)[0] ?? 'Something went wrong', 'amber');
            },
        },
    );
};
const exportCsv = () => {
    const csv = [
        ['Name', 'Email', 'Phone', 'Role', 'Status', 'Last active'],
        ...filtered.value.map((u) => [
            u.name,
            u.email,
            u.phone,
            u.role,
            u.active ? 'Active' : 'Inactive',
            u.last,
        ]),
    ]
        .map((r) => r.map((c) => `"${c}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    const name = tab.value === 'tenants' ? 'boutikflow-tenants.csv' : 'boutikflow-users.csv';
    a.download = name;
    a.click();
    pushToast(tab.value === 'tenants' ? 'Tenants exported' : 'Users exported', name, 'indigo');
};
// Opened straight on a user's page when linked as /configuration/users?user=ID.
const inertiaPage = usePage();
const userFromUrl = () => new URLSearchParams((inertiaPage.url.split('?')[1] ?? '')).get('user');
const detailId = ref<string | null>(userFromUrl());
// The layout may rewrite the address to the bare tab path; only a new ?user= changes the page.
watch(() => inertiaPage.url, () => {
    const id = userFromUrl();
    if (id) detailId.value = id;
});
const detailUser = computed(
    () =>
        users.find((u) => u.id === detailId.value) ??
        tenantUsers.find((u) => u.id === detailId.value) ??
        null,
);
const roleOn = (u: U) => roles.find((r) => r.name === u.role)?.on ?? [];
const editing = ref<U | null>(null);
const formOpen = ref(false);
const selfId = String((inertiaPage.props as { dbActingUser?: { id?: string } | null }).dbActingUser?.id ?? '');
const openEdit = (u: U) => {
    editing.value = u;
    formOpen.value = true;
};
const openCreate = () => {
    editing.value = null;
    formOpen.value = true;
};
const fmt = (d: string) =>
    !d
        ? '—'
        : new Date(d).toLocaleDateString(dateLocale(), {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          });
</script>

<template>
    <div v-if="!canManageUsers" class="py-24 text-center">
        <p class="text-[16px] font-semibold text-slate-900">
            {{ $t('Administrators only') }}
        </p>
        <p class="mt-1 text-sm text-slate-500">
            {{ $t('Only an administrator can manage users and roles.') }}
        </p>
    </div>
    <div v-else class="space-y-6">
        <UserProfile
            v-if="detailUser"
            :user-id="detailUser.id"
            :user="detailUser"
            :roles="roles"
            :perms="perms"
            :colors="ROLE_COLOR"
            :activity="activity[detailUser.id] ?? []"
            :commission="commission?.[detailUser.id] ?? null"
            @back="detailId = null"
        />
        <template v-else>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p
                        class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                    >
                        {{ $t('Configuration') }}
                    </p>
                    <h1
                        class="text-[28px] font-semibold tracking-tight text-slate-900"
                    >
                        {{ $t('User and user roles') }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{
                            $t(
                                'Manage your team and control what each role can do',
                            )
                        }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        :class="btnGhost"
                        class="!rounded-xl"
                        @click="exportCsv"
                    >
                        <Download class="h-4 w-4" />{{ $t('Export') }}
                    </button>
                    <button
                        v-if="tab !== 'tenants'"
                        :class="btnPrimary"
                        class="!rounded-xl"
                        @click="openCreate"
                    >
                        <UserPlus class="h-4 w-4" />{{ $t('Create user') }}
                    </button>
                </div>
            </div>

            <StatStrip
                :lead="{ label: 'Team members', value: users.length }"
                :items="[
                    {
                        label: 'Active',
                        value: users.filter((u) => u.active).length,
                    },
                    {
                        label: 'Inactive',
                        value: users.filter((u) => !u.active).length,
                    },
                    { label: 'Roles', value: roles.length },
                    {
                        label: 'Administrators',
                        value: countOf('Administrator'),
                    },
                ]"
            />

            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2
                        class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                    >
                        {{
                            tab === 'users'
                                ? $t('Team members')
                                : tab === 'tenants'
                                  ? $t('Tenant accounts')
                                  : $t('Roles & permissions')
                        }}
                    </h2>
                    <p class="mt-1 text-[12.5px] text-slate-500">
                        {{
                            tab === 'users'
                                ? $t('Click a row to manage a user’s role and access.')
                                : tab === 'tenants'
                                  ? $t('The login accounts of your tenants. Manage their business details from the Tenants page.')
                                  : $t('Choose what each role is allowed to do.')
                        }}
                    </p>
                </div>
                <div v-if="tab !== 'roles'" class="relative w-full sm:w-80">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="q"
                        :class="inputCls"
                        class="!pl-9"
                        :placeholder="$t('Name, email, role…')"
                    />
                </div>
            </div>

            <section :class="card" class="w-full overflow-hidden">
                <div
                    class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in [
                            ['users', 'Users', users.length],
                            ['tenants', 'Tenants', tenantUsers.length],
                            ['roles', 'Roles & permissions', staffRoles.length],
                        ] as const"
                        :key="t[0]"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            tab === t[0]
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="tab = t[0]"
                    >
                        {{ $t(t[1])
                        }}<span
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ t[2] }}</span
                        >
                        <span
                            v-if="tab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                    <template v-if="tab === 'users' || tab === 'tenants'">
                        <button
                            type="button"
                            class="ml-auto flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
                            :class="
                                showFilters
                                    ? 'text-bf-accent'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="showFilters = !showFilters"
                        >
                            Sort &amp; filter
                            <span
                                v-if="activeFilterCount"
                                class="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bf-accent px-1 text-[10.5px] font-semibold text-white"
                                >{{ activeFilterCount }}</span
                            >
                            <ChevronDown
                                class="h-4 w-4 transition-transform duration-300"
                                :class="showFilters ? 'rotate-180' : ''"
                            />
                        </button>
                    </template>
                </div>

                <!-- USERS / TENANTS -->
                <template v-if="tab === 'users' || tab === 'tenants'">
                    <Transition name="bf-fade">
                        <div
                            v-if="showFilters"
                            class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                        >
                            <div
                                class="flex flex-wrap items-end gap-x-5 gap-y-4"
                            >
                                <div v-if="tab === 'users'" class="w-56">
                                    <label
                                        class="mb-1 block text-[11px] font-medium text-slate-500"
                                        >{{ $t('Role') }}</label
                                    >
                                    <div class="relative">
                                        <ShieldCheck
                                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                        /><select
                                            v-model="roleF"
                                            :class="inputCls"
                                            class="!pl-9"
                                        >
                                            <option value="">
                                                {{ $t('All roles') }}
                                            </option>
                                            <option
                                                v-for="r in roles"
                                                :key="r.name"
                                                :value="r.name"
                                            >
                                                {{ r.name }}
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <div class="w-44">
                                    <label
                                        class="mb-1 block text-[11px] font-medium text-slate-500"
                                        >{{ $t('Status') }}</label
                                    >
                                    <div class="relative">
                                        <CalendarDays
                                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                        /><select
                                            v-model="statusF"
                                            :class="inputCls"
                                            class="!pl-9"
                                        >
                                            <option value="">
                                                {{ $t('Any status') }}
                                            </option>
                                            <option value="Active">
                                                {{ $t('Active') }}
                                            </option>
                                            <option value="Inactive">
                                                {{ $t('Inactive') }}
                                            </option>
                                        </select>
                                    </div>
                                </div>
                                <button
                                    v-if="activeFilterCount || q"
                                    type="button"
                                    class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                                    @click="resetFilters"
                                >
                                    {{ $t('Reset filters') }}
                                </button>
                            </div>
                        </div>
                    </Transition>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead
                                class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                            >
                                <tr>
                                    <th class="w-12 p-3.5 pl-6">
                                        <input
                                            type="checkbox"
                                            class="bf-check"
                                            :checked="isAll"
                                            :indeterminate="
                                                selected.size > 0 && !isAll
                                            "
                                            :disabled="!filtered.length"
                                            :aria-label="$t('Select all')"
                                            @change="toggleAll"
                                        />
                                    </th>
                                    <th class="p-3.5 text-left">
                                        {{ $t('User') }}
                                    </th>
                                    <th class="p-3.5 text-left">
                                        {{ $t('Phone') }}
                                    </th>
                                    <th class="p-3.5 text-left">
                                        {{ $t('Role') }}
                                    </th>
                                    <th class="p-3.5 text-left">
                                        {{ $t('Status') }}
                                    </th>
                                    <th class="p-3.5 text-left">
                                        {{ $t('Last active') }}
                                    </th>
                                    <th class="w-28 p-3.5 pr-6" />
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template v-for="u in rows" :key="u.id">
                                    <tr
                                        class="cursor-pointer transition"
                                        :class="
                                            expanded.has(u.id)
                                                ? 'bg-slate-50'
                                                : selected.has(u.id)
                                                  ? 'bg-bf-accent/[0.04]'
                                                  : 'hover:bg-slate-50/70'
                                        "
                                        @click="toggle(u.id)"
                                    >
                                        <td class="w-12 p-3.5 pl-6" @click.stop>
                                            <input
                                                type="checkbox"
                                                class="bf-check"
                                                :checked="selected.has(u.id)"
                                                :aria-label="`Select ${u.name}`"
                                                @change="toggleSel(u.id)"
                                            />
                                        </td>
                                        <td class="p-3.5">
                                            <div
                                                class="flex items-center gap-3"
                                            >
                                                <AvatarInitialsComponent
                                                    :name="u.name"
                                                    size="sm"
                                                    variant="soft"
                                                />
                                                <div>
                                                    <p
                                                        class="font-medium text-slate-900"
                                                    >
                                                        {{ u.name }}
                                                    </p>
                                                    <p
                                                        class="text-xs text-slate-400"
                                                    >
                                                        {{ u.email || u.phone }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td
                                            class="p-3.5 whitespace-nowrap text-slate-600 tabular-nums"
                                        >
                                            {{ u.phone || '—' }}
                                        </td>
                                        <td class="p-3.5">
                                            <span
                                                class="inline-flex items-center gap-1.5 text-slate-700"
                                                ><i
                                                    class="h-2 w-2 rounded-full"
                                                    :style="{
                                                        background:
                                                            ROLE_COLOR[u.role],
                                                    }"
                                                />{{ u.role }}</span
                                            >
                                        </td>
                                        <td class="p-3.5" @click.stop>
                                            <span
                                                class="inline-flex items-center gap-2.5 text-xs font-medium"
                                                :class="
                                                    u.active
                                                        ? 'text-emerald-700'
                                                        : 'text-slate-500'
                                                "
                                                ><button
                                                    type="button"
                                                    role="switch"
                                                    :aria-checked="u.active"
                                                    :aria-label="
                                                        u.active
                                                            ? $t('Deactivate')
                                                            : $t('Activate')
                                                    "
                                                    class="relative h-5 w-9 rounded-full transition"
                                                    :class="
                                                        u.active
                                                            ? 'bg-emerald-500'
                                                            : 'bg-slate-300'
                                                    "
                                                    @click.stop="
                                                        setActive(
                                                            [u.id],
                                                            !u.active,
                                                        )
                                                    "
                                                >
                                                    <span
                                                        class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform"
                                                        :class="
                                                            u.active
                                                                ? 'translate-x-4'
                                                                : ''
                                                        "
                                                    /></button
                                                ><span class="w-14">{{
                                                    u.active
                                                        ? $t('Active')
                                                        : $t('Inactive')
                                                }}</span></span
                                            >
                                        </td>
                                        <td
                                            class="p-3.5 text-slate-500 tabular-nums"
                                        >
                                            {{ fmt(u.last) }}
                                        </td>
                                        <td class="p-3.5 pr-6" @click.stop>
                                            <div
                                                class="flex items-center justify-end gap-2"
                                            >
                                                <button
                                                    v-if="tab === 'users'"
                                                    class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                                    :aria-label="`Edit ${u.name}`"
                                                    :title="$t('Edit user')"
                                                    @click="openEdit(u)"
                                                >
                                                    <Pencil class="h-4 w-4" />
                                                </button>
                                                <button
                                                    class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                                    :aria-label="`Open ${u.name}`"
                                                    :title="$t('Open user')"
                                                    @click="detailId = u.id"
                                                >
                                                    <ArrowRight
                                                        class="h-4 w-4"
                                                    />
                                                </button>
                                                <RowDeleteButton type="user" :id="u.id" :name="u.name" />
                                            </div>
                                        </td>
                                    </tr>
                                    <Transition
                                        name="bf-unfold"
                                        :duration="{ enter: 380, leave: 200 }"
                                    >
                                        <tr v-if="expanded.has(u.id)">
                                            <td
                                                colspan="7"
                                                class="border-t border-slate-100 bg-slate-50 p-0"
                                            >
                                                <div class="bf-unfold-grid">
                                                    <div
                                                        class="bf-unfold-inner"
                                                    >
                                                        <div
                                                            class="px-6 pt-5 pb-6"
                                                        >
                                                            <div
                                                                class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                            >
                                                                <p
                                                                    class="text-[13px] text-slate-500"
                                                                >
                                                                    <span
                                                                        class="font-medium text-slate-900"
                                                                        >{{
                                                                            u.name
                                                                        }}</span
                                                                    >
                                                                    {{
                                                                        $t(
                                                                            '· :a · joined :b',
                                                                            {
                                                                                a: String(
                                                                                    u.role,
                                                                                ),
                                                                                b: String(
                                                                                    fmt(
                                                                                        u.joined,
                                                                                    ),
                                                                                ),
                                                                            },
                                                                        )
                                                                    }}
                                                                </p>
                                                                <div
                                                                    class="flex items-center gap-2"
                                                                >
                                                                    <button
                                                                        class="h-8 rounded-xl border border-slate-200 bg-white px-4 text-[12.5px] font-medium text-slate-700 transition hover:bg-slate-50"
                                                                        @click.stop="
                                                                            pushToast(
                                                                                'Reset link sent',
                                                                                u.email,
                                                                                'emerald',
                                                                            )
                                                                        "
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Send password reset',
                                                                            )
                                                                        }}
                                                                    </button>
                                                                </div>
                                                            </div>
                                                            <div
                                                                class="grid grid-cols-1 gap-3 md:grid-cols-3"
                                                            >
                                                                <div
                                                                    class="rounded-xl border border-slate-100 bg-white p-4"
                                                                >
                                                                    <p
                                                                        class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Contact',
                                                                            )
                                                                        }}
                                                                    </p>
                                                                    <dl
                                                                        class="space-y-2 text-[12.5px]"
                                                                    >
                                                                        <div
                                                                            class="flex items-center gap-2"
                                                                        >
                                                                            <Mail
                                                                                class="h-3.5 w-3.5 shrink-0 text-slate-400"
                                                                            />
                                                                            <dd
                                                                                class="truncate font-medium"
                                                                            >
                                                                                {{
                                                                                    u.email || '—'
                                                                                }}
                                                                            </dd>
                                                                        </div>
                                                                        <div
                                                                            class="flex items-center gap-2"
                                                                        >
                                                                            <Phone
                                                                                class="h-3.5 w-3.5 shrink-0 text-slate-400"
                                                                            />
                                                                            <dd
                                                                                class="font-medium tabular-nums"
                                                                            >
                                                                                {{
                                                                                    u.phone ||
                                                                                    '—'
                                                                                }}
                                                                            </dd>
                                                                        </div>
                                                                    </dl>
                                                                </div>
                                                                <div
                                                                    class="rounded-xl border border-slate-100 bg-white p-4"
                                                                >
                                                                    <p
                                                                        class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Account',
                                                                            )
                                                                        }}
                                                                    </p>
                                                                    <dl
                                                                        class="space-y-2 text-[12.5px]"
                                                                    >
                                                                        <div
                                                                            class="flex justify-between"
                                                                        >
                                                                            <dt
                                                                                class="text-slate-500"
                                                                            >
                                                                                {{
                                                                                    $t(
                                                                                        'Status',
                                                                                    )
                                                                                }}
                                                                            </dt>
                                                                            <dd
                                                                                class="font-medium"
                                                                                :class="
                                                                                    u.active
                                                                                        ? 'text-emerald-600'
                                                                                        : 'text-slate-400'
                                                                                "
                                                                            >
                                                                                {{
                                                                                    u.active
                                                                                        ? $t(
                                                                                              'Active',
                                                                                          )
                                                                                        : $t(
                                                                                              'Inactive',
                                                                                          )
                                                                                }}
                                                                            </dd>
                                                                        </div>
                                                                        <div
                                                                            class="flex justify-between"
                                                                        >
                                                                            <dt
                                                                                class="text-slate-500"
                                                                            >
                                                                                {{
                                                                                    $t(
                                                                                        'Created at',
                                                                                    )
                                                                                }}
                                                                            </dt>
                                                                            <dd
                                                                                class="font-medium tabular-nums"
                                                                            >
                                                                                {{
                                                                                    fmt(
                                                                                        u.joined,
                                                                                    )
                                                                                }}
                                                                            </dd>
                                                                        </div>
                                                                    </dl>
                                                                </div>
                                                                <div
                                                                    class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                                >
                                                                    <div
                                                                        class="mb-3 flex items-center justify-between"
                                                                    >
                                                                        <p
                                                                            class="text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                                        >
                                                                            {{
                                                                                $t(
                                                                                    'Access',
                                                                                )
                                                                            }}
                                                                        </p>
                                                                        <span
                                                                            class="text-[11px] text-slate-400 tabular-nums"
                                                                            >{{
                                                                                roleOn(
                                                                                    u,
                                                                                ).filter(
                                                                                    Boolean,
                                                                                )
                                                                                    .length
                                                                            }}
                                                                            /
                                                                            {{
                                                                                perms.length
                                                                            }}</span
                                                                        >
                                                                    </div>
                                                                    <p
                                                                        v-if="
                                                                            roleOn(
                                                                                u,
                                                                            ).some(
                                                                                Boolean,
                                                                            )
                                                                        "
                                                                        class="flex flex-wrap gap-1.5"
                                                                    >
                                                                        <template
                                                                            v-for="(
                                                                                p,
                                                                                i
                                                                            ) in perms"
                                                                            :key="
                                                                                p
                                                                            "
                                                                            ><span
                                                                                v-if="
                                                                                    roleOn(
                                                                                        u,
                                                                                    )[
                                                                                        i
                                                                                    ]
                                                                                "
                                                                                class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700"
                                                                                ><Check
                                                                                    class="h-3 w-3"
                                                                                />{{
                                                                                    p
                                                                                }}</span
                                                                            ></template
                                                                        >
                                                                    </p>
                                                                    <p
                                                                        v-else
                                                                        class="text-[12.5px] text-slate-400"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'No permissions granted.',
                                                                            )
                                                                        }}
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    </Transition>
                                </template>
                                <tr v-if="!rows.length">
                                    <td
                                        colspan="7"
                                        class="p-10 text-center text-slate-500"
                                    >
                                        {{ tab === 'tenants' ? $t('No tenants match your filters.') : $t('No users match your filters.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationComponent
                        :current-page="page"
                        :total-pages="pages"
                        :total-items="filtered.length"
                        :items-per-page="PER"
                        @change-page="
                            page = $event;
                            expanded = new Set();
                        "
                    />
                </template>

                <!-- ROLES -->
                <template v-else>
                    <div
                        class="grid gap-3 border-b border-slate-100 p-5 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <div
                            v-for="r in staffRoles"
                            :key="r.name"
                            class="rounded-xl border border-slate-100 p-4"
                        >
                            <div class="flex items-center gap-2">
                                <i
                                    class="h-2.5 w-2.5 rounded-full"
                                    :style="{ background: ROLE_COLOR[r.name] }"
                                />
                                <p class="font-semibold text-slate-900">
                                    {{ r.name }}
                                </p>
                            </div>
                            <p class="mt-1 text-[12px] text-slate-500">
                                {{ r.desc }}
                            </p>
                            <div class="mt-3 flex items-center gap-2">
                                <div class="flex -space-x-1.5">
                                    <AvatarInitialsComponent
                                        v-for="u in users
                                            .filter((x) => x.role === r.name)
                                            .slice(0, 4)"
                                        :key="u.id"
                                        :name="u.name"
                                        size="xs"
                                        variant="soft"
                                    />
                                </div>
                                <span
                                    class="text-[12px] text-slate-500 tabular-nums"
                                    >{{
                                        $t(':a user:b', {
                                            a: String(countOf(r.name)),
                                            b: String(
                                                countOf(r.name) === 1
                                                    ? ''
                                                    : 's',
                                            ),
                                        })
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead
                                class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                            >
                                <tr>
                                    <th class="p-3.5 pl-6 text-left">
                                        {{ $t('Permission') }}
                                    </th>
                                    <th
                                        v-for="r in staffRoles"
                                        :key="r.name"
                                        class="p-3.5 text-center"
                                    >
                                        {{ r.name }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="(p, i) in perms"
                                    :key="p"
                                    class="hover:bg-slate-50/70"
                                >
                                    <td
                                        class="p-3.5 pl-6 font-medium text-slate-800"
                                    >
                                        {{ p }}
                                    </td>
                                    <td
                                        v-for="r in staffRoles"
                                        :key="r.name"
                                        class="p-3.5 text-center"
                                    >
                                        <input
                                            v-model="r.on[i]"
                                            type="checkbox"
                                            class="bf-check"
                                            :disabled="
                                                r.name === 'Administrator'
                                            "
                                            :aria-label="`${r.name}: ${p}`"
                                            @change="
                                                pushToast(
                                                    'Role permissions saved',
                                                    undefined,
                                                    'emerald',
                                                )
                                            "
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </section>

            <Teleport to="body">
                <Transition name="bf-fade">
                    <div
                        v-if="selected.size && (tab === 'users' || tab === 'tenants')"
                        class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                    >
                        <div
                            class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                        >
                            <p class="text-[13px] tabular-nums">
                                <b>{{ selected.size }}</b> {{ $t('selected') }}
                            </p>
                            <div class="h-5 w-px bg-white/15" />
                            <button
                                class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                                @click="setActive([...selected], true)"
                            >
                                {{ $t('Activate') }}
                            </button>
                            <button
                                class="h-8 rounded-xl bg-white/10 px-4 text-[12.5px] font-medium transition hover:bg-white/20"
                                @click="setActive([...selected], false)"
                            >
                                {{ $t('Deactivate') }}
                            </button>
                            <BulkDeleteButton type="user" :ids="selected" @done="selected = new Set()" />
                            <button
                                class="grid h-8 w-8 place-items-center rounded-xl text-white/60 transition hover:bg-white/10 hover:text-white"
                                :aria-label="$t('Clear selection')"
                                @click="selected = new Set()"
                            >
                                ✕
                            </button>
                        </div>
                    </div>
                </Transition>
            </Teleport>
        </template>

        <UserFormModal :open="formOpen" :user="editing" :roles="staffRoles" :self-id="selfId" @close="formOpen = false" />
    </div>
</template>

<style scoped>
.bf-unfold-grid {
    display: grid;
    grid-template-rows: 1fr;
}
.bf-unfold-inner {
    overflow: hidden;
    min-height: 0;
}
.bf-unfold-enter-active,
.bf-unfold-leave-active {
    transition: opacity 0.3s ease;
}
.bf-unfold-enter-active .bf-unfold-grid,
.bf-unfold-leave-active .bf-unfold-grid {
    transition: grid-template-rows 0.38s cubic-bezier(0.22, 1, 0.36, 1);
}
.bf-unfold-enter-from,
.bf-unfold-leave-to {
    opacity: 0;
}
.bf-unfold-enter-from .bf-unfold-grid,
.bf-unfold-leave-to .bf-unfold-grid {
    grid-template-rows: 0fr;
}
</style>
