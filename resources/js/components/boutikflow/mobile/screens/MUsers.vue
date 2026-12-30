<script setup lang="ts">
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import { dateLocale } from '@/lib/dateLocale';
import {
    Check,
    ChevronDown,
    Download,
    Mail,
    Phone,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    UserPlus,
    X,
} from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push } from '../nav';
import { usrF } from '../userFilters';
import { isAdmin } from '../../access';
import {
    perms,
    roles,
    ROLE_COLOR,
    users,
    type AppUser as U,
} from '../../usersData';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { loadStaff } from '../staffData';

// Desktop "User and user roles": team members (with role / access / account) and the roles × permissions matrix.
const { pushToast } = useBoutikFlowStore();
onMounted(() => void loadStaff());
const countOf = (role: string) => users.filter((u) => u.role === role).length;
const fmt = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
const roleOf = (u: U) => roles.find((r) => r.name === u.role);

const tab = ref<'users' | 'roles'>('users');
const q = ref('');
const page = ref(1);
const PER = 8;
const expanded = ref<string | null>(null);

const activeFilters = computed(
    () => [usrF.role, usrF.status].filter(Boolean).length,
);
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return users.filter(
        (u) =>
            (!usrF.role || u.role === usrF.role) &&
            (!usrF.status || (usrF.status === 'Active') === u.active) &&
            (!s || `${u.name} ${u.email} ${u.role}`.toLowerCase().includes(s)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    filtered.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() => Math.min(page.value * PER, filtered.value.length));
watch([q, () => usrF.role, () => usrF.status, tab], () => {
    page.value = 1;
    expanded.value = null;
});

// Saved on the server; the role shows at once and goes back if the server refuses.
const setRole = (u: U, role: string) => {
    const before = u.role;
    u.role = role;
    router.post(
        `/configuration/users/${u.id}/role`,
        { role },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => pushToast(`${u.name} is now ${role}`, undefined, 'emerald'),
            onError: (e) => {
                u.role = before;
                pushToast('Could not save', Object.values(e)[0] ?? 'Something went wrong', 'amber');
            },
        },
    );
};
const setActive = (u: U, active: boolean) => {
    const before = u.active;
    u.active = active;
    router.post(
        '/configuration/users/active',
        { ids: [Number(u.id)], active },
        {
            preserveScroll: true,
            onSuccess: () =>
                pushToast(
                    active ? 'User activated' : 'User deactivated',
                    u.name,
                    'emerald',
                ),
            onError: (e) => {
                u.active = before;
                pushToast(
                    'Could not save',
                    Object.values(e)[0] ?? 'Something went wrong',
                    'amber',
                );
            },
        },
    );
};
const invite = () =>
    pushToast('Invitation sent', 'An invite link was emailed', 'emerald');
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
    a.download = 'boutikflow-users.csv';
    a.click();
    pushToast('Users exported', 'boutikflow-users.csv', 'indigo');
};
const cardCls =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Users & roles')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
            <button
                v-if="isAdmin && tab === 'users'"
                :aria-label="$t('Export')"
                @click="exportCsv"
            >
                <Download :size="21" />
            </button>
        </template>

        <div
            v-if="!isAdmin"
            class="grid place-items-center gap-1 px-8 py-20 text-center"
        >
            <p class="text-[16px] font-bold">{{ $t('Administrators only') }}</p>
            <p class="text-[13.5px] text-[#737373]">
                {{ $t('Only an administrator can manage users and roles.') }}
            </p>
        </div>

        <template v-else>
            <div role="tablist" class="flex border-b border-[#e5e5e5] px-2">
                <button
                    v-for="t in [
                        ['users', 'Users', users.length],
                        ['roles', 'Roles & permissions', roles.length],
                    ] as const"
                    :key="t[0]"
                    role="tab"
                    :aria-selected="tab === t[0]"
                    class="m-ripple relative flex h-12 flex-1 items-center justify-center gap-1.5 text-[14px] font-medium transition-colors"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = t[0]"
                >
                    {{ $t(t[1])
                    }}<span
                        class="text-[12px] tabular-nums"
                        :class="
                            tab === t[0] ? 'text-[#0071e3]' : 'text-[#a3a3a3]'
                        "
                        >{{ t[2] }}</span
                    >
                    <i
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- USERS -->
            <section v-if="tab === 'users'" class="px-4 pt-3">
                <div
                    class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-1.5 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
                >
                    <Search
                        :size="18"
                        :stroke-width="2.2"
                        class="shrink-0 text-[#44474e]"
                    />
                    <input
                        v-model="q"
                        :placeholder="$t('Name, email, role…')"
                        class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                    />
                    <button
                        v-if="q"
                        type="button"
                        class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                        :aria-label="$t('Clear')"
                        @click="q = ''"
                    >
                        <X :size="12" :stroke-width="2.8" />
                    </button>
                    <button
                        type="button"
                        data-no-ripple
                        class="relative grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                        :class="
                            activeFilters
                                ? 'bg-[#0071e3]/15 text-[#0071e3]'
                                : 'text-[#44474e]'
                        "
                        :aria-label="$t('Filters')"
                        @pointerdown.prevent
                        @click="openSheet('UserFilterSheet')"
                    >
                        <SlidersHorizontal :size="18" :stroke-width="2.2" />
                        <span
                            v-if="activeFilters"
                            class="absolute top-0 right-0 grid size-4 place-items-center rounded-full bg-[#0071e3] text-[10px] font-bold text-white"
                            >{{ activeFilters }}</span
                        >
                    </button>
                </div>

                <p class="py-2.5 text-[12.5px] text-[#737373]">
                    <b class="font-semibold text-[#171717] tabular-nums">{{
                        users.filter((u) => u.active).length
                    }}</b>
                    {{ $t('Active') }} ·
                    <span class="tabular-nums">{{
                        users.filter((u) => !u.active).length
                    }}</span>
                    {{ $t('Inactive') }} ·
                    <span class="tabular-nums">{{
                        countOf('Administrator')
                    }}</span>
                    {{ $t('Administrators') }}
                </p>

                <div v-if="rows.length" class="flex flex-col gap-2.5">
                    <article v-for="u in rows" :key="u.id" :class="[cardCls, sel.cls(u.id)]" @click.capture="sel.tap($event, u.id)">
                        <button
                            class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                            :aria-expanded="expanded === u.id"
                            @click="expanded = expanded === u.id ? null : u.id"
                        >
                            <span class="flex items-center gap-3">
                                <AvatarInitialsComponent
                                    :name="u.name"
                                    size="md"
                                    variant="soft"
                                    class="shrink-0"
                                />
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block text-[15px] leading-5 font-bold break-words"
                                        >{{ u.name }}</span
                                    >
                                    <span
                                        class="block text-[12.5px] leading-4 break-all text-[#737373]"
                                        >{{ u.email || u.phone }}</span
                                    >
                                </span>
                                <ChevronDown
                                    :size="18"
                                    class="shrink-0 text-[#a3a3a3] transition-transform duration-200"
                                    :class="
                                        expanded === u.id ? 'rotate-180' : ''
                                    "
                                />
                            </span>
                            <span
                                class="mt-2.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 text-[13px] font-medium"
                                    ><i
                                        class="size-2 rounded-full"
                                        :style="{
                                            background: ROLE_COLOR[u.role],
                                        }"
                                    />{{ u.role }}</span
                                >
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold"
                                    :class="
                                        u.active
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-[#f0f0f2] text-[#737373]'
                                    "
                                    >{{
                                        u.active ? $t('Active') : $t('Inactive')
                                    }}</span
                                >
                            </span>
                        </button>

                        <div
                            v-if="expanded === u.id"
                            class="space-y-4 border-t border-[#f0f0f2] bg-[#fafafb] px-4 py-4"
                        >
                            <dl
                                class="divide-y divide-[#ececef] overflow-hidden rounded-xl bg-white text-[13px] ring-1 ring-black/5"
                            >
                                <a
                                    v-if="u.email"
                                    :href="`mailto:${u.email}`"
                                    class="flex items-center gap-3 px-3.5 py-2.5"
                                    ><Mail
                                        :size="16"
                                        class="shrink-0 text-[#737373]"
                                    /><span
                                        class="min-w-0 break-all text-[#0071e3]"
                                        >{{ u.email }}</span
                                    ></a
                                >
                                <a
                                    :href="`tel:${u.phone}`"
                                    class="flex items-center gap-3 px-3.5 py-2.5"
                                    ><Phone
                                        :size="16"
                                        class="shrink-0 text-[#737373]"
                                    /><span class="tabular-nums">{{
                                        u.phone
                                    }}</span></a
                                >
                                <div
                                    class="flex justify-between gap-3 px-3.5 py-2.5"
                                >
                                    <dt class="text-[#737373]">
                                        {{ $t('Last active') }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ fmt(u.last) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex justify-between gap-3 px-3.5 py-2.5"
                                >
                                    <dt class="text-[#737373]">
                                        {{ $t('Joined') }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ fmt(u.joined) }}
                                    </dd>
                                </div>
                            </dl>

                            <section>
                                <h3
                                    class="mb-1.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                                >
                                    {{ $t('Role') }}
                                </h3>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="r in roles"
                                        :key="r.name"
                                        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl px-3.5 text-[13.5px] font-semibold transition"
                                        :class="
                                            u.role === r.name
                                                ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                                        "
                                        @click="
                                            u.role !== r.name &&
                                            setRole(u, r.name)
                                        "
                                    >
                                        <i
                                            class="size-2 rounded-full"
                                            :style="{
                                                background: ROLE_COLOR[r.name],
                                            }"
                                        />{{ r.name
                                        }}<Check
                                            v-if="u.role === r.name"
                                            :size="14"
                                        />
                                    </button>
                                </div>
                            </section>

                            <section>
                                <h3
                                    class="mb-1.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                                >
                                    {{ $t('Access') }} ·
                                    {{
                                        roleOf(u)?.on.filter(Boolean).length
                                    }}/{{ perms.length }}
                                </h3>
                                <ul class="space-y-1.5 text-[13px]">
                                    <li
                                        v-for="(p, i) in perms"
                                        :key="p"
                                        class="flex items-center gap-2"
                                        :class="
                                            roleOf(u)?.on[i]
                                                ? 'text-[#171717]'
                                                : 'text-[#c4c4c4]'
                                        "
                                    >
                                        <span
                                            class="grid size-4 place-items-center rounded-full"
                                            :class="
                                                roleOf(u)?.on[i]
                                                    ? 'bg-emerald-50 text-emerald-600'
                                                    : 'bg-[#f0f0f2]'
                                            "
                                            ><Check
                                                v-if="roleOf(u)?.on[i]"
                                                :size="11" /></span
                                        >{{ p }}
                                    </li>
                                </ul>
                            </section>

                            <button
                                class="m-ripple h-11 w-full rounded-xl bg-[#0071e3] text-[13.5px] font-semibold text-white active:bg-[#0062c4]"
                                @click="push('MProfile', { userId: u.id })"
                            >
                                {{ $t('Open profile') }}
                            </button>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    class="m-ripple h-11 rounded-xl bg-white text-[13.5px] font-semibold ring-1 ring-black/10 active:bg-black/5"
                                    @click="
                                        pushToast(
                                            'Reset link sent',
                                            u.email,
                                            'emerald',
                                        )
                                    "
                                >
                                    {{ $t('Send password reset') }}
                                </button>
                                <button
                                    class="m-ripple h-11 rounded-xl text-[13.5px] font-semibold"
                                    :class="
                                        u.active
                                            ? 'bg-rose-50 text-rose-600'
                                            : 'bg-[#0071e3] text-white'
                                    "
                                    @click="setActive(u, !u.active)"
                                >
                                    {{
                                        u.active
                                            ? $t('Deactivate')
                                            : $t('Activate')
                                    }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
                <div
                    v-else
                    class="grid place-items-center gap-1 px-8 py-14 text-center"
                >
                    <span
                        class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                        ><Search :size="22" class="text-[#737373]"
                    /></span>
                    <p class="text-[16px] font-bold">
                        {{ $t('No users match your filters.') }}
                    </p>
                </div>
                <MPager
                    v-if="filtered.length > PER"
                    :page="page"
                    :pages="pages"
                    :from="from"
                    :to="to"
                    :total="filtered.length"
                    @go="
                        page = $event;
                        expanded = null;
                    "
                />
            </section>

            <!-- ROLES -->
            <section v-else class="flex flex-col gap-2.5 px-4 pt-3">
                <article
                    v-for="r in roles"
                    :key="r.name"
                    :class="cardCls"
                    class="p-4"
                >
                    <div class="flex items-center gap-2">
                        <ShieldCheck
                            :size="18"
                            :style="{ color: ROLE_COLOR[r.name] }"
                        />
                        <p class="text-[15.5px] font-bold">{{ r.name }}</p>
                    </div>
                    <p class="mt-1 text-[12.5px] leading-5 text-[#737373]">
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
                        <span class="text-[12px] text-[#737373] tabular-nums">{{
                            $t(':a user:b', {
                                a: String(countOf(r.name)),
                                b: String(countOf(r.name) === 1 ? '' : 's'),
                            })
                        }}</span>
                    </div>
                    <ul
                        class="mt-3 divide-y divide-[#f0f0f2] border-t border-[#f0f0f2]"
                    >
                        <li
                            v-for="(p, i) in perms"
                            :key="p"
                            class="flex items-center justify-between gap-3 py-2.5"
                        >
                            <span class="min-w-0 text-[13.5px]">{{ p }}</span>
                            <button
                                role="switch"
                                :aria-checked="r.on[i]"
                                :disabled="r.name === 'Administrator'"
                                class="relative h-7 w-12 shrink-0 rounded-full transition-colors duration-200 disabled:opacity-50"
                                :class="
                                    r.on[i] ? 'bg-[#0071e3]' : 'bg-[#d4d4d8]'
                                "
                                :aria-label="`${r.name}: ${p}`"
                                @click="
                                    r.on[i] = !r.on[i];
                                    pushToast(
                                        'Role permissions saved',
                                        undefined,
                                        'emerald',
                                    );
                                "
                            >
                                <i
                                    class="absolute top-0.5 size-6 rounded-full bg-white shadow transition-all duration-200"
                                    :class="
                                        r.on[i] ? 'left-[22px]' : 'left-0.5'
                                    "
                                />
                            </button>
                        </li>
                    </ul>
                </article>
            </section>
        </template>

        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="user" :all-ids="rows.map((x) => x.id)" />
        </template>
        <template v-else-if="isAdmin && tab === 'users'" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    data-no-ripple
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Invite user')"
                    @click="invite"
                >
                    <UserPlus :size="24" :stroke-width="2.1" />
                </button>
            </div>
        </template>
    </MPage>
</template>
