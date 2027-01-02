<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { ArrowRight, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PaginationComponent from './PaginationComponent.vue';
import TenantSubscriptionDetail from './TenantSubscriptionDetail.vue';
import {
    card,
    daysBetween,
    formatDate, formatStart,
    inputCls,
    leaseProgress,
    TODAY,
} from './shared';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ openId: string | null }>();
const emit = defineEmits<{
    (e: 'update:openId', v: string | null): void;
    (e: 'open-shop', id: string): void;
}>();
const { tenantLeases } = useBoutikFlowStore();

const TABS = [
    ['All', 'All'],
    ['Active', 'Active'],
    ['Expiring Soon', 'Expiring soon'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const tabCount = (t: Tab) =>
    tenantLeases.value.filter((l) => t === 'All' || l.status === t).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return tenantLeases.value.filter(
        (l) =>
            (tab.value === 'All' || l.status === tab.value) &&
            (!s ||
                `${l.shopCode} ${l.complexName} ${l.billingCycle}`
                    .toLowerCase()
                    .includes(s)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q], () => {
    page.value = 1;
});
const monthly = computed(() =>
    tenantLeases.value.reduce((a, l) => a + l.monthlyRent, 0),
);
const deposits = computed(() =>
    tenantLeases.value.reduce((a, l) => a + l.securityDeposit, 0),
);
const nextEnd = computed(
    () => tenantLeases.value.map((l) => l.endDate).sort()[0],
);
const left = (end: string) => {
    const d = daysBetween(TODAY, end);
    return d < 0 ? trans(':ad ago', { a: String(-d) }) : trans(':ad left', { a: String(d) });
};
</script>

<template>
    <TenantSubscriptionDetail
        v-if="openId"
        :key="openId"
        :lease-id="openId"
        @back="emit('update:openId', null)"
        @open-shop="emit('open-shop', $event)"
    />
    <div v-else class="space-y-6">
        <div>
            <p
                class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
            >
                {{ $t('Subscriptions') }}
            </p>
            <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">
                {{ $t('My subscriptions') }}
            </h1>
            <p class="text-sm text-slate-500">
                {{ $t('The shops you rent, with the terms of each lease') }}
            </p>
        </div>

        <StatStrip
            :lead="{ label: 'Monthly rent', value: formatFCFA(monthly) }"
            :items="[
                { label: 'Subscriptions', value: tenantLeases.length },
                { label: 'Security deposits', value: formatFCFA(deposits) },
                {
                    label: 'Expiring soon',
                    value: tabCount('Expiring Soon'),
                    tone: tabCount('Expiring Soon')
                        ? 'text-amber-600'
                        : undefined,
                    onClick: () => (tab = 'Expiring Soon'),
                },
                {
                    label: 'First lease ends',
                    value: nextEnd ? formatDate(nextEnd) : '—',
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('All subscriptions') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t(
                            'Click a subscription to see its terms, bills and receipts.',
                        )
                    }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('Shop, zone, cycle…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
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
                        >{{ tabCount(t[0]) }}</span
                    >
                    <span
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="p-3.5 pl-6 text-left">
                                {{ $t('Shop') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Cycle') }}</th>
                            <th class="w-64 p-3.5 px-6 text-left">
                                {{ $t('Term') }}
                            </th>
                            <th class="p-3.5 text-right">{{ $t('Rent') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="l in rows"
                            :key="l.id"
                            class="cursor-pointer transition hover:bg-slate-50/70"
                            @click="emit('update:openId', l.id)"
                        >
                            <td class="p-3.5 pl-6">
                                <p
                                    class="font-semibold text-slate-900 tabular-nums"
                                >
                                    {{ l.shopCode }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-400">
                                    {{ l.complexName }}
                                </p>
                            </td>
                            <td class="p-3.5 text-slate-600">
                                {{ $t(l.billingCycle) }}
                            </td>
                            <td class="p-3.5 px-6">
                                <div
                                    class="h-2 overflow-hidden rounded-full bg-slate-200/70"
                                >
                                    <div
                                        class="h-full rounded-full bg-[#5856D6] transition-all duration-700"
                                        :style="{
                                            width: leaseProgress(l) + '%',
                                        }"
                                    />
                                </div>
                                <p
                                    class="mt-1.5 flex justify-between text-[11px] text-slate-400 tabular-nums"
                                >
                                    <span
                                        >{{ formatStart(l.startDate, l.startUnknown) }} →
                                        {{ formatDate(l.endDate) }}</span
                                    ><span>{{ $tr(left(l.endDate)) }}</span>
                                </p>
                            </td>
                            <td
                                class="p-3.5 text-right font-semibold tabular-nums"
                            >
                                {{ formatFCFA(l.monthlyRent) }}
                            </td>
                            <td class="p-3.5">
                                <span
                                    class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                                    ><i
                                        class="h-2 w-2 rounded-full"
                                        :class="
                                            l.status === 'Active'
                                                ? 'bg-emerald-500'
                                                : 'bg-[#FF9500]'
                                        "
                                    />{{ $t(l.status) }}</span
                                >
                            </td>
                            <td class="p-3.5 pr-6 text-right">
                                <button
                                    class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                    :title="$t('Open subscription')"
                                    :aria-label="$t('Open subscription')"
                                    @click.stop="emit('update:openId', l.id)"
                                >
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                colspan="6"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No subscriptions match your search.') }}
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
                @change-page="page = $event"
            />
        </section>
    </div>
</template>
