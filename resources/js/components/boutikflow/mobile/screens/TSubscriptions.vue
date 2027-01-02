<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { ChevronRight, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { push, vibrate } from '../nav';
import { compactFCFA } from '../ui';
import { TODAY, daysBetween, formatDate, formatStart, leaseProgress } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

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
const list = computed(() => {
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
const total = computed(() => list.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    list.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q], () => {
    page.value = 1;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};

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
    <MPage :title="$t('My subscriptions')">
        <div class="space-y-3 px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Shop, zone, cycle…')"
                    class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                />
                <button
                    v-if="q"
                    type="button"
                    class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                    @click="q = ''"
                >
                    <X :size="12" :stroke-width="2.8" />
                </button>
            </div>
        </div>
        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t[0]"
                role="tab"
                class="m-ripple relative h-12 flex-1 px-3 text-[14px] font-medium whitespace-nowrap"
                :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t[0]"
            >
                {{ $t(t[1])
                }}<span
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ tabCount(t[0]) }}</span
                >
                <i
                    v-if="tab === t[0]"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>
        <section class="px-4 pt-3">
            <div v-if="rows.length" class="flex flex-col gap-2">
                <button
                    v-for="l in rows"
                    :key="l.id"
                    class="m-ripple block w-full rounded-2xl bg-white p-3.5 text-left shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    @click="
                        push('MShopDetail', { id: l.shopId, tenantView: true })
                    "
                >
                    <span class="flex items-center gap-3">
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2"
                                ><b class="text-[16px] tabular-nums">{{
                                    l.shopCode
                                }}</b
                                ><span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        l.status === 'Expiring Soon'
                                            ? 'bg-amber-50 text-amber-700'
                                            : 'bg-emerald-50 text-emerald-700'
                                    "
                                    >{{ $t(l.status) }}</span
                                ></span
                            >
                            <span
                                class="block truncate text-[12.5px] text-[#737373]"
                                >{{ l.complexName }} ·
                                {{ $tr(l.billingCycle) }}</span
                            >
                        </span>
                        <span class="text-right"
                            ><b class="block text-[14.5px] tabular-nums">{{
                                formatFCFA(l.monthlyRent)
                            }}</b
                            ><span class="text-[11.5px] text-[#737373]">{{
                                $t('/ mo')
                            }}</span></span
                        >
                        <ChevronRight
                            :size="18"
                            class="shrink-0 text-[#a3a3a3]"
                        />
                    </span>
                    <span
                        class="mt-2.5 block h-1.5 overflow-hidden rounded-full bg-[#e5e5e5]"
                        ><i
                            class="block h-full rounded-full bg-[#0071e3]"
                            :style="{ width: leaseProgress(l) + '%' }"
                    /></span>
                    <span
                        class="mt-1 flex justify-between text-[11.5px] text-[#737373] tabular-nums"
                        ><span
                            >{{ formatStart(l.startDate, l.startUnknown) }} →
                            {{ formatDate(l.endDate) }}</span
                        ><span>{{ $tr(left(l.endDate)) }}</span></span
                    >
                </button>
            </div>
            <p v-else class="px-8 py-14 text-center text-[#737373]">
                {{ $t('No subscriptions match your search.') }}
            </p>
            <MPager
                v-if="total > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="total"
                @go="goTo"
            />
        </section>
    </MPage>
</template>
