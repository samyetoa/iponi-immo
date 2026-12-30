<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import { ArrowRight, Banknote, FileSignature, LoaderCircle, Plus, Search, Settings, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import {
    STATUS_DOT,
    STATUS_LABEL,
    STATUS_PILL,
    monthLabel,
    type CommissionMonth,
} from './commissionTypes';
import PaginationComponent from './PaginationComponent.vue';
import SlideOver from './SlideOver.vue';
import { btnGhost, btnPrimary, card, inputCls, labelCls } from './shared';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{
    months: CommissionMonth[];
    defaultRate: number;
}>();

const PER = 8;
const TABS = ['All', 'Paid', 'Partial', 'Unpaid'] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);

const inTab = (m: CommissionMonth, t: Tab) => t === 'All' || m.status === t;
const tabCount = (t: Tab) => props.months.filter((m) => inTab(m, t)).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return props.months.filter(
        (m) =>
            inTab(m, tab.value) &&
            (!s || `${monthLabel(m.month)} ${m.month}`.toLowerCase().includes(s)),
    );
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q], () => (page.value = 1));

// ── Record a payment ──
const allPayable = computed(() => props.months.filter((m) => m.closed && m.balance > 0));
// Each beneficiary contract (a rate over a period) that has months left to pay; the modal starts from one.
type Contract = { key: string; label: string };
const years = (a: string, b: string | null) => (b ? (a.slice(0, 4) === b.slice(0, 4) ? a.slice(0, 4) : `${a.slice(0, 4)}–${b.slice(0, 4)}`) : `${a.slice(0, 4)} →`);
const contracts = computed<Contract[]>(() => {
    const seen = new Map<string, Contract & { from: string }>();
    for (const m of allPayable.value) {
        for (const b of m.beneficiaries) {
            if (!seen.has(String(b.ref))) seen.set(String(b.ref), { key: String(b.ref), from: b.startsOn, label: `${b.name} · ${b.rate}% · ${years(b.startsOn, b.endsOn)}` });
        }
    }
    const list = [...seen.values()].sort((x, y) => y.from.localeCompare(x.from));
    // Months nobody is named on (general rate) get their own entry.
    if (allPayable.value.some((m) => !m.beneficiaries.length)) list.push({ key: 'none', from: '', label: 'No beneficiary (general rate)' });
    return list;
});
const contract = ref('');
// Only the months inside the chosen contract's period can be paid from this modal.
const payable = computed(() =>
    !contract.value ? [] : allPayable.value.filter((m) => (contract.value === 'none' ? !m.beneficiaries.length : m.beneficiaries.some((b) => String(b.ref) === contract.value))),
);
watch(contract, () => {
    picked.value = new Set();
    amount.value = '';
    monthQuery.value = '';
});
const payOpen = ref(false);
const picked = ref<Set<string>>(new Set());
// One amount covers the added months, oldest first (same rule as invoice payments).
const amount = ref<number | ''>('');
const payError = ref('');
const processing = ref(false);
const { pushToast } = useBoutikFlowStore();
const pickedRows = computed(() => payable.value.filter((m) => picked.value.has(m.month)));
const ordered = computed(() => [...pickedRows.value].sort((x, y) => x.month.localeCompare(y.month)));
const owedTotal = computed(() => ordered.value.reduce((t, m) => t + m.balance, 0));
const paying = computed(() => Number(amount.value) || 0);
const surplus = computed(() => Math.max(0, paying.value - owedTotal.value));
const plan = computed(() => {
    let left = paying.value;
    return ordered.value.map((m) => {
        const apply = Math.max(0, Math.min(left, m.balance));
        left -= apply;
        return { m, apply, rest: m.balance - apply };
    });
});
const applied = computed(() => plan.value.filter((p) => p.apply > 0));
const pickedTotal = computed(() => applied.value.reduce((t, p) => t + p.apply, 0));
const anyInvalid = computed(() => paying.value < 1 || !Number.isInteger(paying.value) || surplus.value > 0);
const allPicked = computed(() => payable.value.length > 0 && picked.value.size === payable.value.length);
const monthQuery = ref('');
const pickerEl = ref<HTMLElement | null>(null);
const pickerOpen = ref(false);
// Close the dropdown when clicking anywhere outside the search box and its list.
const onDocDown = (e: MouseEvent) => {
    if (pickerEl.value && !pickerEl.value.contains(e.target as Node))
        pickerOpen.value = false;
};
onMounted(() => document.addEventListener('mousedown', onDocDown));
onBeforeUnmount(() => document.removeEventListener('mousedown', onDocDown));
// Months still available: not yet added, matching what is typed.
const suggestions = computed(() => {
    const t = monthQuery.value.trim().toLowerCase();
    return payable.value.filter(
        (m) =>
            !picked.value.has(m.month) &&
            (!t || `${monthLabel(m.month)} ${m.month}`.toLowerCase().includes(t)),
    );
});
const addMonth = (k: string) => {
    picked.value = new Set([...picked.value, k]);
    amount.value = '';
    monthQuery.value = '';
    pickerOpen.value = true; // stay open so the next month can be added straight away
};
const removeMonth = (k: string) => {
    const n = new Set(picked.value);
    n.delete(k);
    picked.value = n;
    amount.value = '';
};
const toggleAll = () => {
    picked.value = allPicked.value ? new Set() : new Set(payable.value.map((m) => m.month));
    amount.value = '';
};
const openPay = () => {
    contract.value = contracts.value.length === 1 ? contracts.value[0].key : '';
    picked.value = new Set();
    amount.value = '';
    monthQuery.value = '';
    pickerOpen.value = false;
    payError.value = '';
    payOpen.value = true;
};
const submitPay = () => {
    if (!picked.value.size) return void (payError.value = 'Select at least one month.');
    if (surplus.value > 0) return void (payError.value = trans('The amount is above what is owed (:a).', { a: String(owedTotal.value) }));
    if (anyInvalid.value) return void (payError.value = 'Enter the amount paid.');
    if (processing.value) return;
    processing.value = true;
    payError.value = '';
    const total = pickedTotal.value;
    const count = applied.value.length;
    router.post(
        '/commissions/pay',
        { payments: applied.value.map((p) => ({ month: p.m.month, amount: p.apply })) },
        {
            preserveScroll: true,
            onSuccess: () => {
                payOpen.value = false;
                pushToast('Commission payment recorded', `${formatFCFA(total)} · ${count} ${count > 1 ? 'months' : 'month'}`, 'emerald');
            },
            onError: (e) => {
                payError.value = Object.values(e)[0] as string;
                pushToast('Payment not recorded', payError.value, 'amber');
            },
            onFinish: () => (processing.value = false),
        },
    );
};

const open = (m: CommissionMonth) => router.visit(`/commissions/${m.month}`);
const owed = computed(() => props.months.filter((m) => m.closed).reduce((t, m) => t + m.balance, 0));
const settled = computed(() => props.months.reduce((t, m) => t + m.paid, 0));
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">
                    {{ $t('Commissions') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{ $t(':a months · default rate :b%', { a: String(months.length), b: String(defaultRate) }) }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="router.visit('/configuration/commission-rates')"
                >
                    <Settings class="h-4 w-4" />{{ $t('Commission rates') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openPay"
                >
                    <Banknote class="h-4 w-4" />{{ $t('Record payment') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Commission still to pay',
                value: formatFCFA(owed),
                tone: 'text-amber-600',
            }"
            :items="[
                { label: 'Paid so far', value: formatFCFA(settled) },
                { label: 'Months', value: months.length },
                { label: 'Default rate', value: `${defaultRate}%` },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">
                    {{ $t('Monthly commissions') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Click a month to see the leases it is calculated from.') }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="q" :class="inputCls" class="!pl-9" :placeholder="$t('Search a month…')" />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5">
                <button
                    v-for="t in TABS"
                    :key="t"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="tab === t ? 'text-slate-900' : 'text-slate-500 hover:text-slate-800'"
                    @click="tab = t"
                >
                    {{ $t(t === 'All' ? 'All' : STATUS_LABEL[t]) }}<span class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums">{{ tabCount(t) }}</span>
                    <span v-if="tab === t" class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent" />
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="p-3.5 pl-6 text-left">{{ $t('Month') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Beneficiary') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Rate') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Payment status') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Commission') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Paid') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Total rents') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="m in rows"
                            :key="m.month"
                            class="cursor-pointer transition hover:bg-slate-50/70"
                            @click="open(m)"
                        >
                            <td class="p-3.5 pl-6">
                                <p class="font-medium">{{ monthLabel(m.month) }}</p>
                                <p class="text-xs text-slate-400">{{ $t(':a leases', { a: String(m.leases) }) }}</p>
                            </td>
                            <td class="p-3.5">
                                <div v-if="m.beneficiaries.length" class="flex items-center gap-2.5">
                                    <span class="flex -space-x-2">
                                        <AvatarInitialsComponent
                                            v-for="c in m.beneficiaries.slice(0, 3)"
                                            :key="c.id"
                                            :name="c.name"
                                            size="sm"
                                            variant="soft"
                                            class="ring-2 ring-white"
                                        />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-slate-700">{{ m.beneficiaries[0].name }}</span>
                                        <span v-if="m.beneficiaries.length > 1" class="block text-xs text-slate-400">{{ $t('+:a more', { a: String(m.beneficiaries.length - 1) }) }}</span>
                                    </span>
                                </div>
                                <span v-else class="text-slate-400">{{ $t('Not assigned') }}</span>
                            </td>
                            <td class="p-3.5 text-right tabular-nums">{{ m.rate }}%</td>
                            <td class="p-3.5">
                                <span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium" :class="STATUS_PILL[m.status]">
                                    <i class="h-1.5 w-1.5 rounded-full" :class="STATUS_DOT[m.status]" />{{ $t(STATUS_LABEL[m.status]) }}
                                </span>
                            </td>
                            <td class="p-3.5 text-right font-semibold tabular-nums">{{ formatFCFA(m.commission) }}</td>
                            <td class="p-3.5 text-right tabular-nums" :class="m.paid ? 'text-emerald-600' : 'text-slate-400'">{{ formatFCFA(m.paid) }}</td>
                            <td class="p-3.5 text-right text-slate-500 tabular-nums">{{ formatFCFA(m.rentTotal) }}</td>
                            <td class="p-3.5 pr-6 text-right">
                                <button
                                    type="button"
                                    class="inline-grid h-8 w-8 place-items-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                                    :aria-label="$t('Open commission details')"
                                    @click.stop="open(m)"
                                >
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!filtered.length">
                            <td colspan="8" class="px-6 py-14 text-center text-slate-400">
                                {{ months.length ? $t('No month matches.') : $t('No rent paid yet, so no commission.') }}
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

        <SlideOver :open="payOpen" :title="$t('Record payment')" @close="payOpen = false">
            <form id="commission-pay" class="space-y-5" @submit.prevent="submitPay">
                <template v-if="allPayable.length">
                    <div>
                        <label :class="labelCls">{{ $t('Beneficiary contract') }}</label>
                        <div class="relative">
                            <FileSignature class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <select v-model="contract" :class="inputCls" class="!pl-9">
                                <option value="" disabled>{{ $t('Choose a contract') }}</option>
                                <option v-for="c in contracts" :key="c.key" :value="c.key">{{ c.key === 'none' ? $t(c.label) : c.label }}</option>
                            </select>
                        </div>
                    </div>
                    <p v-if="contract && !payable.length" class="text-[12.5px] text-slate-400">{{ $t('No month left to pay on this contract.') }}</p>
                    <template v-if="contract">
                    <div>
                        <div class="flex items-center justify-between">
                            <label :class="labelCls" class="!mb-1">{{ $t('Add a month') }}</label>
                            <button type="button" class="text-[12px] font-medium text-bf-accent hover:underline" @click="toggleAll">
                                {{ allPicked ? $t('Clear selection') : $t('Add all months') }}
                            </button>
                        </div>
                        <div ref="pickerEl" class="relative">
                            <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                v-model="monthQuery"
                                :class="inputCls"
                                class="!pl-9"
                                :placeholder="$t('Search a month…')"
                                autocomplete="off"
                                @focus="pickerOpen = true"
                                @input="pickerOpen = true"
                                @keydown.esc="pickerOpen = false"
                                @keydown.enter.prevent="suggestions[0] && addMonth(suggestions[0].month)"
                            />
                            <div
                                v-if="pickerOpen"
                                class="absolute z-10 mt-1.5 max-h-60 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
                            >
                                <button
                                    v-for="m in suggestions"
                                    :key="m.month"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 px-3.5 py-2 text-left text-[13px] transition hover:bg-slate-50"
                                    @click="addMonth(m.month)"
                                >
                                    <span class="flex items-center gap-2"><Plus class="h-3.5 w-3.5 text-slate-400" />{{ monthLabel(m.month) }}</span>
                                    <span class="font-medium tabular-nums">{{ formatFCFA(m.balance) }}</span>
                                </button>
                                <p v-if="!suggestions.length" class="px-3.5 py-3 text-[12.5px] text-slate-400">
                                    {{ picked.size ? $t('Every matching month is already added.') : $t('No month matches.') }}
                                </p>
                                <button type="button" class="w-full border-t border-slate-100 px-3.5 py-2 text-left text-[12px] font-medium text-slate-500 hover:bg-slate-50" @click="pickerOpen = false">
                                    {{ $t('Done') }}
                                </button>
                            </div>
                        </div>
                    </div>
                    <ul v-if="pickedRows.length" class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <li v-for="m in ordered" :key="m.month" class="flex items-center gap-3 px-4 py-2.5">
                            <span class="min-w-0 flex-1">
                                <span class="block text-[13.5px] font-medium text-slate-900">{{ monthLabel(m.month) }}</span>
                                <span class="block text-[11.5px] text-slate-400">{{ $t(STATUS_LABEL[m.status]) }}</span>
                            </span>
                            <span class="text-[13px] font-semibold tabular-nums">{{ formatFCFA(m.balance) }}</span>
                            <button type="button" class="grid h-7 w-7 place-items-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-800" :aria-label="$t('Remove')" @click="removeMonth(m.month)">
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </li>
                    </ul>

                    <template v-if="pickedRows.length">
                        <div class="rounded-xl bg-slate-50 p-4">
                            <p class="text-xs text-slate-500">{{ $t(':a months selected', { a: String(picked.size) }) }}</p>
                            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ formatFCFA(owedTotal) }}</p>
                            <p class="text-xs text-slate-500">{{ $t('outstanding commission') }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Amount paid (FCFA)') }}</label>
                            <div class="relative"><Banknote class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model.number="amount" type="number" min="1" :max="owedTotal" :class="inputCls" class="!pl-9 tabular-nums" /></div>
                            <div class="mt-2 flex gap-2">
                                <button type="button" class="rounded-xl border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent" @click="amount = owedTotal">{{ $t('Full balance') }}</button>
                                <button type="button" class="rounded-xl border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent" @click="amount = Math.round(owedTotal / 2)">50%</button>
                            </div>
                            <p v-if="surplus > 0" class="mt-2 text-xs font-medium text-rose-600">{{ $t('This is :a more than is owed.', { a: formatFCFA(surplus) }) }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('How it will be applied') }}</label>
                            <ul class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200">
                                <li v-for="p in plan" :key="p.m.month" class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-[13px]" :class="p.apply ? 'bg-blue-50/60' : ''">
                                    <span class="font-medium text-slate-900">{{ monthLabel(p.m.month) }}</span>
                                    <span class="shrink-0 text-right">
                                        <span class="block tabular-nums" :class="p.apply ? 'font-semibold text-emerald-600' : 'text-slate-500'">{{ p.apply ? '− ' + formatFCFA(p.apply) : formatFCFA(p.m.balance) }}</span>
                                        <span v-if="p.apply" class="block text-xs tabular-nums" :class="p.rest ? 'text-amber-600' : 'text-emerald-600'">{{ p.rest ? $t(':a left', { a: formatFCFA(p.rest) }) : $t('Settled') }}</span>
                                    </span>
                                </li>
                            </ul>
                            <p v-if="applied.length" class="mt-2 text-xs text-slate-500">{{ $t('Covers :a month(s), oldest first.', { a: String(applied.length) }) }}</p>
                        </div>
                    </template>
                    </template>
                </template>
                <p v-else class="py-10 text-center text-[13px] text-slate-400">
                    {{ $t('No finished month has a commission left to pay.') }}
                </p>
                <p v-if="payError" class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[12.5px] text-rose-700">{{ payError }}</p>
            </form>
            <template #footer>
                <button type="submit" form="commission-pay" :disabled="!picked.size || anyInvalid || processing" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                    <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" />
                    {{ processing ? $t('Recording…') : pickedTotal ? $t('Pay :a', { a: formatFCFA(pickedTotal) }) : $t('Record payment') }}
                </button>
            </template>
        </SlideOver>
    </div>
</template>
