<script setup lang="ts">
import { ArrowRight, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PaginationComponent from './PaginationComponent.vue';
import TenantShopDetail from './TenantShopDetail.vue';
import {
    card,
    formatDate,
    inputCls,
    leaseProgress,
    shopStatusStyle,
} from './shared';
import StatStrip from './StatStrip.vue';
import type { ShopStatus } from './types';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ openId: string | null }>();
const emit = defineEmits<{
    (e: 'update:openId', v: string | null): void;
    (e: 'open-subscription', id: string): void;
}>();
const { tenantShops, tenantLeases } = useBoutikFlowStore();

const leaseOf = (shopId: string) =>
    tenantLeases.value.find((l) => l.shopId === shopId);
const TABS = [
    ['All', 'All'],
    ['paid', 'Paid'],
    ['due_soon', 'Due soon'],
    ['overdue', 'Overdue'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const tabCount = (t: Tab) =>
    tenantShops.value.filter(
        (s) => t === 'All' || s.status === (t as ShopStatus),
    ).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return tenantShops.value.filter(
        (x) =>
            (tab.value === 'All' || x.status === tab.value) &&
            (!s ||
                `${x.code} ${x.complexName} ${x.block} ${x.floor}`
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
    tenantShops.value.reduce((a, s) => a + s.monthlyRent, 0),
);
const area = computed(() =>
    tenantShops.value.reduce((a, s) => a + s.areaSqm, 0),
);
const zonesCount = computed(
    () => new Set(tenantShops.value.map((s) => s.complexId)).size,
);
</script>

<template>
    <TenantShopDetail
        v-if="openId"
        :key="openId"
        :shop-id="openId"
        @back="emit('update:openId', null)"
        @open-subscription="emit('open-subscription', $event)"
    />
    <div v-else class="space-y-6">
        <div>
            <p
                class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
            >
                {{ $t('Subscriptions') }}
            </p>
            <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">
                {{ $t('My shops') }}
            </h1>
            <p class="text-sm text-slate-500">
                {{
                    $t(':a subscribed shops', { a: String(tenantShops.length) })
                }}
            </p>
        </div>

        <StatStrip
            :lead="{ label: 'Monthly rent', value: formatFCFA(monthly) }"
            :items="[
                { label: 'Shops', value: tenantShops.length },
                { label: 'Total surface', value: `${area} m²` },
                { label: 'Zones', value: zonesCount },
                {
                    label: 'Overdue',
                    value: tabCount('overdue'),
                    tone: tabCount('overdue') ? 'text-rose-600' : undefined,
                    onClick: () => (tab = 'overdue'),
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('All shops') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t('Click a shop to see its details, bills and issues.')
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
                    :placeholder="$t('Shop, zone, block, floor…')"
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
                            <th class="p-3.5 text-left">
                                {{ $t('Location') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Surface') }}</th>
                            <th class="p-3.5 text-right">
                                {{ $t('Monthly rent') }}
                            </th>
                            <th class="w-56 p-3.5 px-6 text-left">
                                {{ $t('Lease') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="s in rows"
                            :key="s.id"
                            class="cursor-pointer transition hover:bg-slate-50/70"
                            @click="emit('update:openId', s.id)"
                        >
                            <td class="p-3.5 pl-6">
                                <p
                                    class="font-semibold text-slate-900 tabular-nums"
                                >
                                    {{ s.code }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-400">
                                    {{ s.complexName }}
                                </p>
                            </td>
                            <td class="p-3.5 text-slate-600">
                                {{ $tr(s.block) }} · {{ $tr(s.floor) }}
                            </td>
                            <td class="p-3.5 text-slate-600 tabular-nums">
                                {{ s.areaSqm }} m²
                            </td>
                            <td
                                class="p-3.5 text-right font-semibold tabular-nums"
                            >
                                {{ formatFCFA(s.monthlyRent) }}
                            </td>
                            <td class="p-3.5 px-6">
                                <template v-if="leaseOf(s.id)">
                                    <div
                                        class="h-2 overflow-hidden rounded-full bg-slate-200/70"
                                    >
                                        <div
                                            class="h-full rounded-full bg-[#5856D6]"
                                            :style="{
                                                width:
                                                    leaseProgress(
                                                        leaseOf(s.id)!,
                                                    ) + '%',
                                            }"
                                        />
                                    </div>
                                    <p
                                        class="mt-1.5 text-[11px] text-slate-400 tabular-nums"
                                    >
                                        {{
                                            $t('Ends :a', {
                                                a: String(
                                                    formatDate(
                                                        leaseOf(s.id)!.endDate,
                                                    ),
                                                ),
                                            })
                                        }}
                                    </p>
                                </template>
                            </td>
                            <td class="p-3.5">
                                <span
                                    class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                                    ><i
                                        class="h-2 w-2 rounded-full"
                                        :class="shopStatusStyle[s.status].dot"
                                    />{{
                                        $t(shopStatusStyle[s.status].label)
                                    }}</span
                                >
                            </td>
                            <td class="p-3.5 pr-6 text-right">
                                <button
                                    class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                    :title="$t('Open shop')"
                                    :aria-label="$t('Open shop')"
                                    @click.stop="emit('update:openId', s.id)"
                                >
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                colspan="7"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No shops match your search.') }}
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
