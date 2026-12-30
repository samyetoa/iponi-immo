<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { dateLocale } from '@/lib/dateLocale';
import {
    ArrowRight,
    ChevronDown,
    Download,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, toRef, watch } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MReportHero from '../MReportHero.vue';
import MPager from '../MPager.vue';
import { compactFCFA } from '../ui';
import { colF } from '../collectionFilters';
import { openSheet, push } from '../nav';
import { visibleZones } from '../../access';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { zones } from '../../zonesData';

// Desktop "Collections by collector": who collected what, zone by zone.
const { state, pushToast } = useBoutikFlowStore();

const monthLabel = (k: string) =>
    new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'short',
        year: 'numeric',
    });
onBeforeUnmount(() => {
    colF.period = 'all';
});
const periods = computed(() =>
    [...new Set(state.receipts.map((r) => r.paidAt.slice(0, 7)))]
        .sort()
        .reverse(),
);
const period = toRef(colF, 'period');
const inPeriod = (date: string) =>
    period.value === 'all' || date.slice(0, 7) === period.value;

const UNASSIGNED = '__none';
// A tenant can pay the zone manager or an administrator: the money belongs to whoever issued the receipt.
const collectorOfReceipt = (r: { issuedById?: string }) =>
    r.issuedById || UNASSIGNED;

const rows = computed(() => {
    const map = new Map<
        string,
        {
            id: string;
            receipts: typeof state.receipts;
            zoneIds: Set<string>;
        }
    >();
    const get = (id: string) => {
        if (!map.has(id))
            map.set(id, { id, receipts: [], zoneIds: new Set() });
        return map.get(id)!;
    };
    visibleZones.value.forEach((z) => get(z.managerId).zoneIds.add(z.id));
    state.receipts
        .filter((r) => inPeriod(r.paidAt))
        .forEach((r) => {
            const g = get(collectorOfReceipt(r));
            g.receipts.push(r);
            const z = zones.find((x) => x.name === r.complexName);
            if (z) g.zoneIds.add(z.id);
        });
    const grand = [...map.values()].reduce(
        (a, g) => a + g.receipts.reduce((b, r) => b + r.amountPaid, 0),
        0,
    );
    return [...map.values()]
        .map((g) => {
            const collected = g.receipts.reduce((a, r) => a + r.amountPaid, 0);
            const byMethod = (m: string) =>
                g.receipts
                    .filter((r) => r.paymentMethod === m)
                    .reduce((a, r) => a + r.amountPaid, 0);
            const user = users.find((u) => u.id === g.id);
            return {
                ...g,
                name: user?.name ?? trans('No collector (online)'),
                role: user?.role ?? '—',
                phone: user?.phone,
                zones: zones.filter((z) => g.zoneIds.has(z.id)),
                collected,
                cash: byMethod('Cash'),
                momo: byMethod('Mobile Money'),
                bank: byMethod('Bank Transfer'),
                // Share of everything collected (billed amounts are a target of the zones, not of one collector).
                pct: grand ? Math.round((collected / grand) * 100) : 0,
                average: g.receipts.length
                    ? Math.round(collected / g.receipts.length)
                    : 0,
            };
        })
        .sort((a, b) => b.collected - a.collected);
});

const q = ref('');
const shown = computed(() => {
    const s = q.value.trim().toLowerCase();
    return rows.value.filter(
        (r) =>
            !s ||
            `${r.name} ${r.zones.map((z) => z.name).join(' ')}`
                .toLowerCase()
                .includes(s),
    );
});
const total = computed(() => rows.value.reduce((a, r) => a + r.collected, 0));
const billedTotal = computed(() => {
    const names = new Set(visibleZones.value.map((z) => z.name));
    return state.invoices
        .filter((i) => inPeriod(i.dueDate) && names.has(i.complexName))
        .reduce((a, i) => a + i.amountDue, 0);
});
const cashTotal = computed(() => rows.value.reduce((a, r) => a + r.cash, 0));
const top = computed(() => rows.value.find((r) => r.collected > 0));
const share = (n: number) =>
    total.value ? Math.round((n / total.value) * 100) : 0;
const rate = computed(() =>
    billedTotal.value
        ? Math.min(100, Math.round((total.value / billedTotal.value) * 100))
        : 0,
);

const open = ref<string | null>(null);
const toggle = (id: string) => (open.value = open.value === id ? null : id);

const PER = 8;
const page = ref(1);
watch([period, q], () => {
    page.value = 1;
    open.value = null;
});
const pages = computed(() => Math.max(1, Math.ceil(shown.value.length / PER)));
const pageRows = computed(() =>
    shown.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    shown.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() => Math.min(page.value * PER, shown.value.length));

const zoneAmount = (r: { receipts: typeof state.receipts }, zone: string) =>
    r.receipts
        .filter((x) => x.complexName === zone)
        .reduce((a, x) => a + x.amountPaid, 0);
const methods = (r: (typeof rows.value)[number]) =>
    [
        ['Cash', r.cash, '#fbbf24'],
        ['Mobile Money', r.momo, '#0071e3'],
        ['Bank transfer', r.bank, '#10b981'],
    ] as const;
const barColor = (p: number) =>
    p >= 90 ? '#16a34a' : p >= 60 ? '#0071e3' : '#f59e0b';

const exportCsv = () => {
    const head = [
        'Collector',
        'Zones',
        'Receipts',
        'Cash',
        'Mobile Money',
        'Bank Transfer',
        'Collected',
        'Share of total %',
    ];
    const lines = rows.value.map((r) => [
        r.name,
        r.zones.map((z) => z.name).join(' / '),
        r.receipts.length,
        r.cash,
        r.momo,
        r.bank,
        r.collected,
        r.pct,
    ]);
    const csv = [head, ...lines]
        .map((l) => l.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = `boutikflow-collections-${period.value}.csv`;
    a.click();
    pushToast('Collections exported', a.download, 'indigo');
};

const cardCls =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t('Collections by collector')">
        <template #trailing>
            <button
                class="grid size-10 place-items-center rounded-full text-[#44474e] active:bg-black/[.06]"
                :aria-label="$t('Export CSV')"
                @click="exportCsv"
            >
                <Download :size="21" />
            </button>
        </template>

        <div class="flex flex-col gap-3 px-4 pb-4">
            <MReportHero
                :label="$t('Total collected')"
                :pill="period === 'all' ? $t('All time') : monthLabel(period)"
                :value="formatFCFA(total)"
                :context="
                    $t('of :a billed', { a: String(formatFCFA(billedTotal)) })
                "
                :ring="rate"
                :facts="[
                    { label: $t('In cash'), value: compactFCFA(cashTotal) },
                    {
                        label: $t('Outstanding'),
                        value: compactFCFA(Math.max(0, billedTotal - total)),
                        tone: billedTotal > total ? '#ef4444' : '#16a34a',
                    },
                    {
                        label: $t('Top collector'),
                        value: top?.name.split(' ')[0] ?? '—',
                    },
                ]"
            />

            <!-- Search -->
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Collector or zone…')"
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
                    class="relative -mr-1.5 grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                    :class="
                        period !== 'all'
                            ? 'bg-[#0071e3]/15 text-[#0071e3]'
                            : 'text-[#44474e]'
                    "
                    :aria-label="$t('Filters')"
                    @pointerdown.prevent
                    @click="openSheet('CollectionFilterSheet')"
                >
                    <SlidersHorizontal :size="18" :stroke-width="2.2" />
                </button>
            </div>

            <!-- Collector cards -->
            <article v-for="r in pageRows" :key="r.id" :class="cardCls">
                <button
                    class="m-ripple block w-full px-3.5 py-3.5 text-left active:bg-black/[.03]"
                    :aria-expanded="open === r.id"
                    @click="toggle(r.id)"
                >
                    <span class="flex items-center gap-3">
                        <AvatarInitialsComponent
                            :name="r.name"
                            size="md"
                            class="shrink-0"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-[15px] leading-5 font-bold break-words"
                                >{{ r.name }}</span
                            >
                            <span
                                class="block text-[12.5px] leading-4 break-words text-[#737373]"
                                >{{
                                    $tr(r.zones.map((z) => z.name).join(', ') ||
                                    r.role)
                                }}</span
                            >
                        </span>
                        <ChevronDown
                            :size="18"
                            class="shrink-0 text-[#a3a3a3] transition-transform duration-200"
                            :class="open === r.id ? 'rotate-180' : ''"
                        />
                    </span>
                    <span
                        class="mt-3 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5"
                    >
                        <span
                            class="text-[17px] leading-6 font-bold tabular-nums"
                            >{{ formatFCFA(r.collected) }}</span
                        >
                        <span class="text-[12px] text-[#737373]">{{
                            $t(':a receipts', { a: String(r.receipts.length) })
                        }}</span>
                    </span>
                    <span
                        class="mt-2 block h-1.5 overflow-hidden rounded-full bg-[#f0f0f2]"
                        ><i
                            class="block h-full rounded-full"
                            :style="{
                                width: r.pct + '%',
                                background: barColor(r.pct),
                            }"
                    /></span>
                    <span
                        class="mt-1.5 block text-[12px] leading-4 text-[#737373]"
                        ><b class="font-semibold text-[#171717] tabular-nums"
                            >{{ r.pct }}%</b
                        >
                        {{ $t('of total collected') }}</span
                    >
                </button>

                <!-- Expanded: figures · by method · by zone · receipts -->
                <div
                    v-if="open === r.id"
                    class="space-y-4 border-t border-[#f0f0f2] bg-[#fafafb] px-4 py-4"
                >
                    <dl
                        class="divide-y divide-[#ececef] overflow-hidden rounded-xl bg-white ring-1 ring-black/5"
                    >
                        <div
                            class="flex items-baseline justify-between gap-3 px-3.5 py-2.5"
                        >
                            <dt class="text-[13px] text-[#737373]">
                                {{ $t('Receipts') }}
                            </dt>
                            <dd class="text-[14px] font-semibold tabular-nums">
                                {{ r.receipts.length }}
                            </dd>
                        </div>
                        <div
                            class="flex items-baseline justify-between gap-3 px-3.5 py-2.5"
                        >
                            <dt class="text-[13px] text-[#737373]">
                                {{ $t('Collected') }}
                            </dt>
                            <dd
                                class="text-[14px] font-semibold text-[#16a34a] tabular-nums"
                            >
                                {{ formatFCFA(r.collected) }}
                            </dd>
                        </div>
                        <div
                            class="flex items-baseline justify-between gap-3 px-3.5 py-2.5"
                        >
                            <dt class="text-[13px] text-[#737373]">
                                {{ $t('Average receipt') }}
                            </dt>
                            <dd class="text-[14px] font-bold tabular-nums">
                                {{ formatFCFA(r.average) }}
                            </dd>
                        </div>
                    </dl>

                    <section>
                        <h3
                            class="mb-2 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                        >
                            {{ $t('By method') }}
                        </h3>
                        <ul class="space-y-3">
                            <li v-for="m in methods(r)" :key="m[0]">
                                <div
                                    class="flex items-baseline justify-between gap-3 text-[13px]"
                                >
                                    <span
                                        class="flex min-w-0 items-center gap-1.5"
                                        ><i
                                            class="size-2 shrink-0 rounded-full"
                                            :style="{ background: m[2] }"
                                        /><span class="break-words">{{
                                            $t(m[0])
                                        }}</span></span
                                    >
                                    <span
                                        class="shrink-0 font-semibold tabular-nums"
                                        >{{ formatFCFA(m[1]) }}</span
                                    >
                                </div>
                                <div
                                    class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-[#e8e8ec]"
                                >
                                    <i
                                        class="block h-full rounded-full"
                                        :style="{
                                            width:
                                                (r.collected
                                                    ? (m[1] / r.collected) * 100
                                                    : 0) + '%',
                                            background: m[2],
                                        }"
                                    />
                                </div>
                            </li>
                        </ul>
                    </section>

                    <button
                        class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white active:bg-[#0062c4]"
                        @click="push('MCollectorDetail', { id: r.id, period })"
                    >
                        {{ $t('Open detail') }}<ArrowRight :size="17" />
                    </button>
                </div>
            </article>

            <div
                v-if="!shown.length"
                class="grid place-items-center gap-1 px-8 py-12 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No collector matches your search.') }}
                </p>
            </div>
            <MPager
                v-if="shown.length > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="shown.length"
                @go="page = $event"
            />
        </div>
    </MPage>
</template>
