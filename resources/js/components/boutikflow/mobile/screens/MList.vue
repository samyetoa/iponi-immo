<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { users } from '../../usersData';
import {
    Bell,
    CalendarClock,
    FileText,
    Gauge,
    Landmark,
    Plus,
    RefreshCw,
    TriangleAlert,
    UserPlus,
    Banknote,
} from '@lucide/vue';
import { computed, reactive } from 'vue';
import MArea from '../MArea.vue';
import MAvatar from '../MAvatar.vue';
import MGroup from '../MGroup.vue';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import MRow from '../MRow.vue';
import ReceiptRow from '../ReceiptRow.vue';
import { push } from '../nav';
import { COLORS, compactFCFA, monthlySeries } from '../ui';
import { daysBetween, formatDate, TODAY } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ kind: string }>();
const { state, getTenantById, kpis } = useBoutikFlowStore();

const TITLES: Record<string, string> = {
    leases: 'Leases',
    receipts: 'Receipts',
    activity: 'Activity',
    agenda: 'Agenda',
    reports: 'Reports',
    stats: 'Statistics',
    aging: 'Aging report',
    zones: 'Zones',
    operations: 'Shop operations',
    reminders: 'Reminders',
    collections: 'Collections by collector',
    issues: 'Shop issues',
    users: 'Users & roles',
    settings: 'Settings',
    profile: 'Profile',
};
const title = computed(() => TITLES[props.kind] ?? 'Details');

const leases = computed(() =>
    [...state.leases].sort((a, b) => a.endDate.localeCompare(b.endDate)),
);
const series = computed(() => monthlySeries(state));
const yearCollected = computed(() =>
    series.value.collected.reduce((a, b) => a + b, 0),
);
const yearBilled = computed(() =>
    series.value.billed.reduce((a, b) => a + b, 0),
);

const buckets = computed(() => {
    const b = [
        { l: '0–15 days', v: 0 },
        { l: '16–30 days', v: 0 },
        { l: '31+ days', v: 0 },
    ];
    for (const i of state.invoices.filter(
        (x) => x.status === 'Overdue' && x.amountDue > x.amountPaid,
    )) {
        b[i.daysLate <= 15 ? 0 : i.daysLate <= 30 ? 1 : 2].v +=
            i.amountDue - i.amountPaid;
    }
    return b;
});
const bucketMax = computed(() => Math.max(1, ...buckets.value.map((b) => b.v)));

const ACTIVITY = computed(() => [
    ...state.receipts
        .slice(0, 4)
        .map((r) => ({
            i: Banknote,
            c: COLORS.green,
            t: trans('Payment received · :a', { a: formatFCFA(r.amountPaid) }),
            s: `${r.tenantContactName} · ${r.shopCode}`,
        })),
    ...state.invoices
        .filter((i) => i.status === 'Overdue')
        .slice(0, 3)
        .map((i) => ({
            i: TriangleAlert,
            c: COLORS.red,
            t: trans(':a is overdue', { a: String(i.invoiceNumber) }),
            s: trans(':a · :b days', { a: String(getTenantById(i.tenantId)?.contactName), b: String(i.daysLate) }),
        })),
    {
        i: UserPlus,
        c: COLORS.accent,
        t: 'New tenant registered',
        s: 'Yesterday',
    },
]);
const EVENTS = [
    {
        d: '2026-12-10',
        t: 'Lease renewal review',
        s: 'Expiring leases',
        c: COLORS.orange,
        i: RefreshCw,
    },
    {
        d: '2026-12-14',
        t: 'Invoices due',
        s: 'Block A',
        c: COLORS.accent,
        i: FileText,
    },
    {
        d: '2026-12-18',
        t: 'Shop viewing · B-03',
        s: 'Prospective tenant',
        c: COLORS.green,
        i: CalendarClock,
    },
    {
        d: '2026-12-31',
        t: 'Month-end close',
        s: 'Generate January invoices',
        c: COLORS.indigo,
        i: Plus,
    },
];
const MON = [
    'JAN',
    'FEB',
    'MAR',
    'APR',
    'MAY',
    'JUN',
    'JUL',
    'AUG',
    'SEP',
    'OCT',
    'NOV',
    'DEC',
];

const sw = reactive({ push: true, email: false, bio: true });
const staff = computed(() =>
    users.map((u) => ({ n: u.name, r: u.role, c: COLORS.accent })),
);
</script>

<template>
    <MPage :title="title">
        <!-- Leases -->
        <MGroup v-if="kind === 'leases'">
            <MRow
                v-for="l in leases"
                :key="l.id"
                style="--row-inset: 70px"
                @click="push('MShopDetail', { id: l.shopId })"
            >
                <template #leading
                    ><MAvatar
                        :initials="
                            getTenantById(l.tenantId)?.avatarInitials ?? '?'
                        "
                        :color="getTenantById(l.tenantId)?.accentColor"
                /></template>
                <span class="block truncate text-[16.5px] font-medium">{{
                    getTenantById(l.tenantId)?.contactName
                }}</span>
                <span class="block truncate text-[13.5px] text-[#737373]">{{
                    $t('Shop :a · ends :b', {
                        a: String(l.shopCode),
                        b: String(formatDate(l.endDate)),
                    })
                }}</span>
                <template #trailing
                    ><MPill
                        :color="l.status === 'Active' ? '#65a30d' : '#f97316'"
                        >{{
                            l.status === 'Active'
                                ? $t('Active')
                                : $t('Expiring')
                        }}</MPill
                    ></template
                >
            </MRow>
        </MGroup>

        <!-- Receipts -->
        <MGroup v-else-if="kind === 'receipts'"
            ><ReceiptRow v-for="r in state.receipts" :key="r.id" :r="r"
        /></MGroup>

        <!-- Activity -->
        <MGroup v-else-if="kind === 'activity'">
            <MRow
                v-for="(a, n) in ACTIVITY"
                :key="n"
                :icon="a.i"
                :color="a.c"
                :title="a.t"
                :subtitle="a.s"
                :tap="false"
                style="--row-inset: 58px"
            />
        </MGroup>

        <!-- Agenda -->
        <MGroup v-else-if="kind === 'agenda'">
            <MRow
                v-for="e in EVENTS"
                :key="e.d"
                :tap="false"
                style="--row-inset: 78px"
            >
                <template #leading>
                    <span
                        class="grid h-[50px] w-[46px] shrink-0 place-content-center rounded-xl text-center"
                        :style="{ background: e.c + '1f' }"
                    >
                        <small
                            class="text-[10.5px] font-bold"
                            :style="{ color: e.c }"
                            >{{ MON[Number(e.d.slice(5, 7)) - 1] }}</small
                        >
                        <b class="text-[19px] leading-none">{{
                            Number(e.d.slice(8))
                        }}</b>
                    </span>
                </template>
                <span class="block text-[16.5px] font-medium">{{ e.t }}</span>
                <span class="block text-[13.5px] text-[#737373]">{{
                    $t(':a · in :b days', {
                        a: String(e.s),
                        b: String(daysBetween(TODAY, e.d)),
                    })
                }}</span>
            </MRow>
        </MGroup>

        <!-- Reports -->
        <MGroup v-else-if="kind === 'reports'">
            <MRow
                :icon="Gauge"
                :color="COLORS.accent"
                :title="$t('Collection report')"
                subtitle="Billed vs collected by month"
                @click="push('MReports', { kind: 'collection' })"
            />
            <MRow
                :icon="CalendarClock"
                :color="COLORS.orange"
                :title="$t('Aging report')"
                subtitle="Overdue amounts by age"
                @click="push('MReports', { kind: 'aging' })"
            />
            <MRow
                :icon="Landmark"
                :color="COLORS.indigo"
                :title="$t('Tenant statement')"
                subtitle="Charges, payments, balance"
                @click="push('MReports', { kind: 'statement' })"
            />
        </MGroup>

        <!-- Stats -->
        <template v-else-if="kind === 'stats'">
            <div class="m-card mx-4 mb-4 rounded-2xl bg-white p-5">
                <p class="text-[14px] font-semibold text-[#737373]">
                    {{ $t('12-month collection') }}
                </p>
                <p class="text-[28px] font-bold tracking-tight">
                    {{ formatFCFA(yearCollected) }}
                </p>
                <div class="mt-4">
                    <MArea
                        :collected="series.collected"
                        :billed="series.billed"
                        :height="170"
                    />
                </div>
                <div
                    class="mt-2 flex justify-between text-[11px] font-semibold text-[#737373]"
                >
                    <span
                        v-for="(l, i) in series.labels"
                        :key="i"
                        :class="i % 2 ? 'opacity-0' : ''"
                        >{{ $tr(l) }}</span
                    >
                </div>
            </div>
            <div class="mx-4 grid grid-cols-2 gap-3">
                <div class="m-card rounded-2xl bg-white p-4">
                    <p class="text-[13px] font-semibold text-[#737373]">
                        {{ $t('Collection rate') }}
                    </p>
                    <p class="mt-1 text-[28px] font-bold text-[#65a30d]">
                        {{
                            yearBilled
                                ? Math.round((yearCollected / yearBilled) * 100)
                                : 0
                        }}%
                    </p>
                </div>
                <div class="m-card rounded-2xl bg-white p-4">
                    <p class="text-[13px] font-semibold text-[#737373]">
                        {{ $t('Occupancy') }}
                    </p>
                    <p class="mt-1 text-[28px] font-bold text-[#0071e3]">
                        {{ kpis.occupancyPercent }}%
                    </p>
                </div>
            </div>
        </template>

        <!-- Aging -->
        <div
            v-else-if="kind === 'aging'"
            class="m-card mx-4 rounded-2xl bg-white p-5"
        >
            <div v-for="b in buckets" :key="b.l" class="py-2.5">
                <div class="flex justify-between text-[15px]">
                    <span class="font-semibold">{{ $tr(b.l) }}</span
                    ><b>{{ $t(':a FCFA', { a: String(compactFCFA(b.v)) }) }}</b>
                </div>
                <div
                    class="mt-2 h-2.5 overflow-hidden rounded-full bg-[#f5f5f5]"
                >
                    <i
                        class="block h-full rounded-full bg-[#ef4444] transition-all duration-700"
                        :style="{ width: (b.v / bucketMax) * 100 + '%' }"
                    />
                </div>
            </div>
        </div>

        <!-- Users -->
        <MGroup v-else-if="kind === 'users'">
            <MRow
                v-for="u in staff"
                :key="u.n"
                :tap="false"
                style="--row-inset: 70px"
            >
                <template #leading
                    ><MAvatar
                        :initials="
                            u.n
                                .split(' ')
                                .map((w) => w[0])
                                .slice(0, 2)
                                .join('')
                        "
                        :color="u.c"
                /></template>
                <span class="block text-[16.5px] font-medium">{{ u.n }}</span
                ><span class="block text-[13.5px] text-[#737373]">{{
                    u.r
                }}</span>
            </MRow>
        </MGroup>

        <!-- Desktop-only pages (not yet built for phone) -->
        <div
            v-else-if="
                [
                    'zones',
                    'operations',
                    'reminders',
                    'collections',
                    'issues',
                ].includes(kind)
            "
            class="m-card mx-4 grid place-items-center gap-1 rounded-2xl bg-white px-8 py-14 text-center"
        >
            <p class="text-[16px] font-bold">{{ $t(title) }}</p>
            <p class="text-[13.5px] text-[#737373]">
                {{
                    $t(
                        'This page is not available on mobile yet. Open BoutikFlow on a larger screen to use it.',
                    )
                }}
            </p>
        </div>

        <!-- Settings / profile -->
        <template v-else>
            <MGroup header="Notifications">
                <MRow
                    v-for="s in [
                        {
                            k: 'push',
                            l: 'Push notifications',
                            i: Bell,
                            c: COLORS.red,
                        },
                        {
                            k: 'email',
                            l: 'Email digests',
                            i: FileText,
                            c: COLORS.accent,
                        },
                        {
                            k: 'bio',
                            l: 'Face ID / fingerprint',
                            i: Gauge,
                            c: COLORS.green,
                        },
                    ] as const"
                    :key="s.k"
                    :icon="s.i"
                    :color="s.c"
                    :title="$tr(s.l)"
                    :tap="false"
                    style="--row-inset: 58px"
                >
                    <template #trailing>
                        <button
                            role="switch"
                            :aria-checked="sw[s.k]"
                            class="relative h-8 w-[52px] shrink-0 rounded-full border-2 transition-colors duration-200"
                            :class="
                                sw[s.k]
                                    ? 'border-[#0071e3] bg-[#0071e3]'
                                    : 'border-[#737373] bg-[#f5f5f5]'
                            "
                            @click="sw[s.k] = !sw[s.k]"
                        >
                            <i
                                class="absolute top-1/2 -translate-y-1/2 rounded-full transition-all duration-200"
                                :class="
                                    sw[s.k]
                                        ? 'left-[22px] size-6 bg-white'
                                        : 'left-1 size-4 bg-[#737373]'
                                "
                            />
                        </button>
                    </template>
                </MRow>
            </MGroup>
            <MGroup header="Preferences">
                <MRow :title="$t('Language')" value="English" />
                <MRow :title="$t('Currency')" value="FCFA" />
            </MGroup>
        </template>
    </MPage>
</template>
