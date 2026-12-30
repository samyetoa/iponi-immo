<script setup lang="ts">
import { ChevronDown, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MAvatar from '../MAvatar.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { push, vibrate } from '../nav';
import { shopColor, shopLabel } from '../ui';
import { formatDate, leaseProgress } from '../../shared';
import type { ShopStatus } from '../../types';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { currentTenant, tenantShops, tenantLeases, tenantInvoices } =
    useBoutikFlowStore();
type Shop = (typeof tenantShops.value)[number];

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
const expanded = ref<string | null>(null);

const leaseOf = (s: Shop) => tenantLeases.value.find((l) => l.shopId === s.id);
const invoicesOf = (s: Shop) =>
    tenantInvoices.value.filter((i) => i.shopId === s.id).slice(0, 4);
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
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q], () => {
    page.value = 1;
    expanded.value = null;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    expanded.value = null;
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
const toggle = (id: string) => {
    vibrate(4);
    expanded.value = expanded.value === id ? null : id;
};

// Same strip as the desktop page.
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
    <MPage :title="$t('My shops')">
        <div class="px-4">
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
                    :placeholder="$t('Shop, zone, block, floor…')"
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
                :aria-selected="tab === t[0]"
                class="m-ripple relative h-12 flex-1 px-3 text-[14px] font-medium whitespace-nowrap transition-colors"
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
            <div
                class="flex items-baseline justify-between pb-2 text-[12.5px] text-[#737373]"
            >
                <span
                    >{{
                        $t(':a subscribed shops', {
                            a: String(tenantShops.length),
                        })
                    }}
                    · {{ area }} m² · {{ zonesCount }} {{ $t('zones') }}</span
                >
                <span
                    >{{ $t('Monthly rent') }}
                    <b class="font-semibold text-[#171717] tabular-nums">{{
                        formatFCFA(monthly)
                    }}</b></span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2">
                <article
                    v-for="s in rows"
                    :key="s.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded === s.id"
                        @click="toggle(s.id)"
                    >
                        <span class="flex items-center gap-3">
                            <MAvatar
                                :initials="currentTenant.avatarInitials"
                                :color="currentTenant.accentColor"
                                :size="40"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-2"
                                    ><b
                                        class="text-[16px] leading-5 tabular-nums"
                                        >{{ s.code }}</b
                                    >
                                    <span
                                        class="flex items-center gap-1 rounded-full bg-[#f0f0f2] px-2 py-0.5 text-[11px] font-semibold"
                                        ><i
                                            class="size-[6px] rounded-full"
                                            :style="{
                                                background: shopColor[s.status],
                                            }"
                                        />{{ $t(shopLabel[s.status]) }}</span
                                    ></span
                                >
                                <span
                                    class="block truncate text-[12.5px] text-[#737373]"
                                    >{{ s.complexName }}</span
                                >
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[14.5px] leading-5 tabular-nums"
                                    >{{ formatFCFA(s.monthlyRent) }}</b
                                >
                                <span class="text-[11.5px] text-[#737373]">{{
                                    $t('/ mo')
                                }}</span>
                            </span>
                        </span>
                        <span
                            class="mt-2.5 flex items-center gap-1.5 border-t border-[#f0f0f2] pt-2 text-[12px] text-[#737373]"
                        >
                            <span class="min-w-0 flex-1 truncate"
                                >{{ $tr(s.block) }} · {{ $tr(s.floor) }} ·
                                <span class="tabular-nums"
                                    >{{ s.areaSqm }} m²</span
                                ></span
                            >
                            <ChevronDown
                                :size="16"
                                class="shrink-0 transition-transform"
                                :class="expanded === s.id ? 'rotate-180' : ''"
                            />
                        </span>
                        <span v-if="leaseOf(s)" class="mt-2 block">
                            <span
                                class="block h-1.5 overflow-hidden rounded-full bg-[#e5e5e5]"
                                ><i
                                    class="block h-full rounded-full bg-[#0071e3]"
                                    :style="{
                                        width: leaseProgress(leaseOf(s)!) + '%',
                                    }"
                            /></span>
                            <span
                                class="mt-1 flex justify-between text-[11.5px] text-[#737373]"
                                ><span
                                    >{{ $t('Lease') }} ·
                                    {{ leaseProgress(leaseOf(s)!) }}%</span
                                ><span>{{
                                    $t('Ends :a', {
                                        a: String(
                                            formatDate(leaseOf(s)!.endDate),
                                        ),
                                    })
                                }}</span></span
                            >
                        </span>
                    </button>

                    <div
                        v-if="expanded === s.id"
                        class="space-y-3 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3 text-[12.5px]"
                    >
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                            <div>
                                <dt class="text-[#737373]">{{ $t('Zone') }}</dt>
                                <dd class="font-medium">{{ s.complexName }}</dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Floor') }}
                                </dt>
                                <dd class="font-medium">{{ $tr(s.floor) }}</dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">{{ $t('Area') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ s.areaSqm }} m²
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Per m²') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        s.areaSqm
                                            ? formatFCFA(
                                                  Math.round(
                                                      s.monthlyRent / s.areaSqm,
                                                  ),
                                              )
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Monthly') }}
                                </dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ formatFCFA(s.monthlyRent) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Yearly') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatFCFA(s.monthlyRent * 12) }}
                                </dd>
                            </div>
                        </dl>
                        <div v-if="leaseOf(s)">
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Lease') }}
                            </p>
                            <div class="h-1.5 rounded-full bg-[#e5e5e5]">
                                <div
                                    class="h-full rounded-full bg-[#0071e3]"
                                    :style="{
                                        width: leaseProgress(leaseOf(s)!) + '%',
                                    }"
                                />
                            </div>
                            <p class="mt-1 text-[11.5px] text-[#737373]">
                                {{
                                    $t('Lease :a% elapsed · ends :b', {
                                        a: String(leaseProgress(leaseOf(s)!)),
                                        b: String(
                                            formatDate(leaseOf(s)!.endDate),
                                        ),
                                    })
                                }}
                            </p>
                        </div>
                        <div>
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Recent invoices') }}
                            </p>
                            <p
                                v-if="!invoicesOf(s).length"
                                class="text-[#737373]"
                            >
                                {{ $t('No invoices yet.') }}
                            </p>
                            <div
                                v-for="i in invoicesOf(s)"
                                :key="i.id"
                                class="flex justify-between py-0.5"
                            >
                                <span class="tabular-nums"
                                    >{{ i.invoiceNumber }}
                                    <span class="text-[#737373]"
                                        >· {{ formatDate(i.dueDate) }}</span
                                    ></span
                                ><b class="tabular-nums">{{
                                    formatFCFA(i.amountDue)
                                }}</b>
                            </div>
                        </div>
                        <button
                            class="m-ripple h-10 w-full rounded-xl bg-white text-[13.5px] font-semibold shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                            @click="
                                push('MShopDetail', {
                                    id: s.id,
                                    tenantView: true,
                                })
                            "
                        >
                            {{ $t('Open details') }}
                        </button>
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
                    {{ $t('No shops match your search.') }}
                </p>
            </div>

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
