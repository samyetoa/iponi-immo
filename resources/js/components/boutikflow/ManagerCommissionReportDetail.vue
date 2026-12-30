<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronRight, Mail, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import { STATUS_DOT, STATUS_LABEL, STATUS_PILL, monthLabel, type CommissionMonth } from './commissionTypes';
import PaginationComponent from './PaginationComponent.vue';
import { btnGhost, btnPrimary, card, formatDate, TODAY } from './shared';
import { formatFCFA } from './useBoutikFlowStore';

type Line = { month: string; leases: number; rentTotal: number; rate: number; amount: number; paid: number; balance: number; status: CommissionMonth['status']; paidAt: string | null; closed: boolean };
type Pay = { id: number; reference?: string | null; month: string; amount: number; paidAt: string; by: string | null };
const props = defineProps<{
    contract: { id: number; userId: number; name: string; type: string | null; email: string; phone: string | null; rate: number; startsOn: string; endsOn: string | null };
    months: Line[];
    payments: Pay[];
}>();

const EYEBROW = 'text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase';
const RAIL = 'text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase';
const state = computed(() => (props.contract.startsOn > TODAY ? 'Upcoming' : !props.contract.endsOn || props.contract.endsOn >= TODAY ? 'Active' : 'Ended'));
const STATE_PILL = { Active: 'bg-emerald-50 text-emerald-700', Upcoming: 'bg-sky-50 text-sky-700', Ended: 'bg-slate-100 text-slate-500' } as const;
const STATE_DOT = { Active: 'bg-emerald-500', Upcoming: 'bg-sky-500', Ended: 'bg-slate-400' } as const;
const typeLabel = computed(() => (props.contract.type === 'owner' ? 'Proprietor' : props.contract.type === 'manager' ? 'App manager' : 'Administrator'));

const earned = computed(() => props.months.reduce((t, m) => t + m.amount, 0));
const paid = computed(() => props.months.reduce((t, m) => t + m.paid, 0));
const due = computed(() => props.months.filter((m) => m.closed).reduce((t, m) => t + m.balance, 0));
const pct = computed(() => (earned.value ? Math.min(100, Math.round((paid.value / earned.value) * 100)) : 0));

const tab = ref<'months' | 'payments'>('months');
const TABS = computed(() => [['months', 'Months', props.months.length], ['payments', 'Payments', props.payments.length]] as const);
const page = ref(1);
const PER = 8;
const list = computed(() => (tab.value === 'months' ? props.months : props.payments));
const pages = computed(() => Math.max(1, Math.ceil(list.value.length / PER)));
const from = computed(() => (page.value - 1) * PER);
const shownMonths = computed(() => props.months.slice(from.value, from.value + PER));
const shownPays = computed(() => props.payments.slice(from.value, from.value + PER));
const setTab = (t: 'months' | 'payments') => {
    tab.value = t;
    page.value = 1;
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                <button class="text-slate-500 transition hover:text-slate-900" @click="router.visit('/reports/commission')">{{ $t('Commission report') }}</button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{ $t('Rate :a%', { a: String(contract.rate) }) }} · {{ formatDate(contract.startsOn) }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <button :class="btnGhost" class="!rounded-xl" @click="router.visit('/reports/commission')">{{ $t('All beneficiaries') }}</button>
                <button :class="btnPrimary" class="!rounded-xl" @click="router.visit('/configuration/commission-rates')">{{ $t('Commission rates') }}</button>
            </div>
        </div>

        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900">{{ $t(':a% commission contract', { a: String(contract.rate) }) }}</h1>
                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium" :class="STATE_PILL[state]"><i class="h-1.5 w-1.5 rounded-full" :class="STATE_DOT[state]" />{{ $t(state) }}</span>
                </div>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500">
                    <span>{{ formatDate(contract.startsOn) }} → {{ contract.endsOn ? formatDate(contract.endsOn) : $t('No end date') }}</span>
                    <span class="inline-flex items-center gap-1.5 font-medium text-slate-700"><AvatarInitialsComponent :name="contract.name" size="xs" variant="soft" />{{ contract.name }} · {{ $t(typeLabel) }}</span>
                </p>
            </div>
        </section>

        <dl class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4">
            <div class="py-4 pr-6">
                <dt :class="EYEBROW">{{ $t('Commission') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums">{{ formatFCFA(earned) }}</dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt :class="EYEBROW">{{ $t('Paid') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-emerald-600 tabular-nums">{{ formatFCFA(paid) }}</dd>
            </div>
            <div class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6">
                <dt :class="EYEBROW">{{ $t('Rate') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">{{ contract.rate }}%</dd>
            </div>
            <div class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0">
                <dt :class="EYEBROW">{{ $t('Outstanding') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums" :class="due ? 'text-rose-600' : 'text-emerald-600'">{{ formatFCFA(due) }}</dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div role="tablist" class="flex items-center gap-1 border-b border-slate-100 px-3.5">
                    <button v-for="t in TABS" :key="t[0]" role="tab" class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition" :class="tab === t[0] ? 'text-slate-900' : 'text-slate-500 hover:text-slate-800'" @click="setTab(t[0])">
                        {{ $t(t[1]) }}<span class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums">{{ $tr(t[2]) }}</span>
                        <span v-if="tab === t[0]" class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent" />
                    </button>
                </div>

                <div v-if="tab === 'months'" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="p-3.5 pl-6 text-left">{{ $t('Month') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Total rents') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Rate') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Commission') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Paid') }}</th>
                                <th class="p-3.5 pr-6 text-left">{{ $t('Payment status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="m in shownMonths" :key="m.month" class="transition hover:bg-slate-50/70">
                                <td class="p-3.5 pl-6">
                                    <p class="font-medium">{{ monthLabel(m.month) }}</p>
                                    <p class="text-xs text-slate-400">{{ $t(':a leases', { a: String(m.leases) }) }}</p>
                                </td>
                                <td class="p-3.5 text-right text-slate-600 tabular-nums">{{ formatFCFA(m.rentTotal) }}</td>
                                <td class="p-3.5 text-right tabular-nums">{{ m.rate }}%</td>
                                <td class="p-3.5 text-right font-semibold tabular-nums">{{ formatFCFA(m.amount) }}</td>
                                <td class="p-3.5 text-right tabular-nums">{{ formatFCFA(m.paid) }}</td>
                                <td class="p-3.5 pr-6">
                                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium" :class="STATUS_PILL[m.status]"><i class="h-1.5 w-1.5 rounded-full" :class="STATUS_DOT[m.status]" />{{ $t(STATUS_LABEL[m.status]) }}</span>
                                </td>
                            </tr>
                            <tr v-if="!months.length"><td colspan="6" class="px-6 py-14 text-center text-slate-400">{{ $t('No commission earned yet.') }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="p-3.5 pl-6 text-left">{{ $t('Reference') }}</th>
                                <th class="p-3.5 text-left">{{ $t('Date') }}</th>
                                <th class="p-3.5 text-left">{{ $t('Month') }}</th>
                                <th class="p-3.5 text-left">{{ $t('Recorded by') }}</th>
                                <th class="p-3.5 pr-6 text-right">{{ $t('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in shownPays" :key="p.id" class="transition hover:bg-slate-50/70">
                                <td class="p-3.5 pl-6 font-semibold text-bf-accent">{{ p.reference ?? '—' }}</td>
                                <td class="p-3.5 text-slate-600">{{ formatDate(p.paidAt) }}</td>
                                <td class="p-3.5 font-medium">{{ monthLabel(p.month) }}</td>
                                <td class="p-3.5 text-slate-500">{{ p.by ?? '—' }}</td>
                                <td class="p-3.5 pr-6 text-right font-semibold tabular-nums">{{ formatFCFA(p.amount) }}</td>
                            </tr>
                            <tr v-if="!payments.length"><td colspan="5" class="px-6 py-14 text-center text-slate-400">{{ $t('No payment recorded yet.') }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <PaginationComponent :current-page="page" :total-pages="pages" :total-items="list.length" :items-per-page="PER" @change-page="page = $event" />
            </section>

            <aside class="divide-y divide-slate-200/70 self-start">
                <section class="pb-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Contract') }}</h2>
                    <dl class="space-y-2 text-[13px]">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Rate') }}</dt><dd class="font-medium tabular-nums">{{ contract.rate }}%</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('From') }}</dt><dd class="font-medium tabular-nums">{{ formatDate(contract.startsOn) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('To') }}</dt><dd class="font-medium tabular-nums">{{ contract.endsOn ? formatDate(contract.endsOn) : $t('No end date') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Months') }}</dt><dd class="font-medium tabular-nums">{{ months.length }}</dd></div>
                    </dl>
                </section>
                <section class="py-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Payment progress') }}</h2>
                    <div class="h-1.5 rounded-full bg-slate-200"><div class="h-full rounded-full bg-emerald-500" :style="{ width: pct + '%' }" /></div>
                    <p class="mt-2 text-[12px] text-slate-500">{{ $t(':a% of :b', { a: String(pct), b: formatFCFA(earned) }) }}</p>
                </section>
                <section class="pt-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Beneficiary') }}</h2>
                    <ul class="space-y-2 text-[13px]">
                        <li class="flex items-center gap-2 text-slate-600"><Mail class="h-4 w-4 text-slate-400" /><a :href="`mailto:${contract.email}`" class="truncate text-bf-accent hover:underline">{{ contract.email }}</a></li>
                        <li v-if="contract.phone" class="flex items-center gap-2 text-slate-600"><Phone class="h-4 w-4 text-slate-400" />{{ contract.phone }}</li>
                    </ul>
                    <button class="mt-3 text-[12.5px] font-medium text-bf-accent hover:underline" @click="router.visit(`/configuration/users?user=${contract.userId}`)">{{ $t('Open user details') }}</button>
                </section>
            </aside>
        </div>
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
