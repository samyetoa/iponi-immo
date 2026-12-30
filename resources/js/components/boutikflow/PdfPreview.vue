<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{
    doc: 'invoice' | 'receipt' | 'report' | 'occupancy' | 'collection' | 'subscription' | 'commission';
    template: 'classic' | 'modern' | 'minimal';
    accent: string;
    landscape?: boolean;
    logo?: boolean;
    signature?: boolean;
    footer?: string | null;
    prefix?: string;
    paper?: string;
    company?: string;
    currency?: string;
    sample?: any;
}>();

const title = computed(() => ({ invoice: 'INVOICE', receipt: 'RECEIPT', report: 'REPORT', occupancy: 'OCCUPANCY', collection: 'COLLECTION', subscription: 'SUBSCRIPTION TERMS', commission: 'COMMISSION INVOICE' })[props.doc]);
const s = computed(() => props.sample ?? null);
const number = computed(() => s.value?.number ?? (props.doc === 'report' || props.doc === 'collection' ? 'Q4 2026' : props.doc === 'occupancy' ? '15/12/2026' : props.doc === 'subscription' ? 'Shop A-12' : `${props.prefix || 'DOC'}-2026-0042`));
const money = (n: number) => `${Number(n).toLocaleString('fr-FR')} ${props.currency ?? ''}`.trim();
const lines = computed<{ label: string; amount: number }[]>(() => (s.value?.rows ?? []).slice(0, 5));
const total = computed(() => s.value?.total ?? lines.value.reduce((a, r) => a + r.amount, 0));
const clauses = computed(() => {
    const v = s.value;
    if (!v) return [];
    return [trans('Tenant: :a', { a: String(v.tenant ?? '-') }), trans('Landlord: :a', { a: String(v.landlord ?? '-') }), trans('Rent: :a', { a: money(v.rent) }), trans('Deposit: :a', { a: money(v.deposit) }), trans('Term: :a - :b', { a: String(v.start ?? ''), b: String(v.end ?? '') })];
});

const reportRows = [['Aline N.', '820K', '1.1M', '300K', '92%'], ['Marc E.', '610K', '900K', '250K', '88%'], ['Sandra T.', '540K', '720K', '180K', '81%'], ['Paul K.', '430K', '380K', '170K', '74%']];
const occHead = ['Zone', 'Shops', 'Occupied', 'Free', 'Rate'];
const occRows = [['Central Plaza', '13', '10', '3', '77%'], ['Akwa Gallery', '15', '13', '2', '87%']];
const occTotal = ['Total', '28', '23', '5', '82%'];
const repHead = ['Collector', 'Cash', 'Mobile', 'Bank', 'Share'];
const repTotal = ['Total', '2.4M', '3.1M', '0.9M', '86%'];
const colHead = ['Collector', 'Cash', 'Mobile', 'Bank', 'Share'];
const tableHead = computed(() => (props.doc === 'occupancy' ? occHead : props.doc === 'collection' ? colHead : repHead));
const tableRows = computed(() => (props.doc === 'occupancy' ? occRows : reportRows));
const tableTotal = computed(() => (props.doc === 'occupancy' ? occTotal : repTotal));
const badge = computed(() => ({ invoice: 'DUE SOON', receipt: 'PAID IN FULL', subscription: 'ACTIVE', commission: 'PAID', report: '', occupancy: '82% OCCUPIED', collection: '66% COLLECTED' })[props.doc]);
const metaRows = computed<string[][]>(() => ({
    invoice: [['Issue date', s.value?.issued ?? '12/12/2026'], ['Due date', s.value?.date ?? '18/12/2026'], ['Period', s.value?.period ?? 'December 2026']],
    receipt: [['Paid on', s.value?.date ?? '12/12/2026'], ['Method', 'Cash'], ['Invoice', 'INV-2026-207']],
    commission: [['Paid on', s.value?.date ?? '14/12/2026'], ['Months', '1'], ['Recorded by', s.value?.tenant ?? 'Admin']],
    subscription: [['Start', s.value?.start ?? '-'], ['End', s.value?.end ?? '-']],
    collection: [['Period', 'December 2026'], ['Zone', 'All zones'], ['Collectors', '4']],
    occupancy: [['Scope', 'All zones'], ['Zones', '2']],
    report: [['Period', 'Q4 2026']],
})[props.doc]);
const parties = computed<string[][]>(() => props.doc === 'commission'
    ? [['From', props.company ?? 'Company', 'Management statement'], ['Beneficiary', 'Name', 'Commission on rents']]
    : props.doc === 'receipt'
        ? [['From', props.company ?? 'Company', 'Zone manager'], ['Received from', s.value?.tenant ?? 'Tenant', 'Email']]
        : [['From', props.company ?? 'Company', 'Zone, issued by'], ['Bill to', s.value?.tenant ?? 'Tenant', 'Email, phone']]);
const facts = computed<string[][]>(() => ({
    invoice: [['Shop', s.value?.shop ?? 'A-12'], ['Lease term', 'start - end'], ['Cycle', 'Monthly'], ['Rent', s.value?.rent ? money(s.value.rent) : '-']],
    receipt: [['Shop', s.value?.shop ?? 'A-12'], ['Method', 'Cash'], ['Reference', 'BF-1013'], ['Invoice', 'INV']],
    commission: [['Months', 'Dec 2026'], ['Rents', '-'], ['Due', '-'], ['Paid', '-']],
    subscription: [], collection: [['Billed', '4.3M'], ['Collected', '2.9M'], ['Outstanding', '1.4M'], ['Receipts', '36']], report: [], occupancy: [['Shops', '28'], ['Occupied', '23'], ['Free', '5'], ['Rate', '82%']],
})[props.doc]);
const summary = computed(() => ({ invoice: ['Subtotal', 'Amount paid'], receipt: ['Previous balance', 'Amount paid'], commission: ['Commission due', 'Amount paid'], collection: ['Billed in period', 'Collected'], report: [], occupancy: ['Rent roll', 'Potential rent'], subscription: [] })[props.doc]);
const totalLabel = computed(() => ({ invoice: 'Balance due', receipt: 'Remaining', commission: 'Balance', collection: 'Outstanding', report: 'Total', occupancy: 'Rent not earned', subscription: '' })[props.doc]);
const notes = computed(() => ({ invoice: ['Payment instructions', 'Late payment'], receipt: ['Acknowledgement'], commission: ['Basis of calculation', 'Confirmation'], subscription: [], collection: ['Reading this report'], report: [], occupancy: ['How to read this report', 'Available shops'] })[props.doc]);
const sigLabels = computed(() => ({ invoice: ['Issued by', 'Received by tenant'], receipt: ['Received by', 'Tenant'], commission: ['Paid by', 'Beneficiary'], subscription: [s.value?.landlord ?? 'Landlord', s.value?.tenant ?? 'Tenant'], collection: ['Collector', 'Manager'], occupancy: ['Prepared by', 'Approved by'], report: ['', ''] })[props.doc]);
</script>

<template>
    <!-- Miniature of the generated document; purely decorative -->
    <div
        class="relative overflow-hidden rounded-md bg-white text-[6px] leading-tight text-slate-400 shadow-sm ring-1 ring-slate-200"
        :class="landscape ? 'aspect-[1.41]' : 'aspect-[0.71]'"
        aria-hidden="true"
    >
        <!-- Header -->
        <div v-if="template === 'modern'" class="flex items-center justify-between px-3 py-2.5 text-white" :style="{ background: accent }">
            <span v-if="logo" class="max-w-[50%] truncate text-[7px] font-bold">{{ company }}</span>
            <span class="ml-auto text-[8px] font-bold tracking-wider">{{ $tr(title) }}</span>
        </div>
        <div v-else class="flex items-start justify-between px-3 pt-3" :class="template === 'classic' ? 'pb-2' : 'pb-1'">
            <span v-if="logo" class="max-w-[50%] truncate text-[7px] font-bold" :style="{ color: template === 'minimal' ? '#1d1d1f' : accent }">{{ company }}</span>
            <span v-else />
            <span class="text-right">
                <b class="block text-[8px] font-bold tracking-wider" :style="{ color: template === 'minimal' ? '#1d1d1f' : accent }">{{ $tr(title) }}</b>
            </span>
        </div>
        <div v-if="template === 'classic'" class="mx-3 h-px" :style="{ background: accent }" />

        <div class="px-3 pt-2">
            <!-- Number, status badge and meta -->
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[6px] font-semibold" :class="template === 'minimal' ? 'text-slate-700' : ''" :style="template === 'modern' ? { color: accent } : {}">{{ number }}</p>
                    <span v-if="doc !== 'report'" class="mt-0.5 inline-block rounded px-1 py-px text-[4.5px] font-bold" :style="{ background: accent + '1f', color: accent }">{{ $tr(badge) }}</span>
                </div>
                <div class="space-y-px text-right text-[4.5px]">
                    <p v-for="m in metaRows" :key="m[0]"><span>{{ $tr(m[0]) }}</span> <b class="text-slate-600">{{ $tr(m[1]) }}</b></p>
                </div>
            </div>

            <!-- From / Bill to -->
            <div v-if="doc !== 'report'" class="mt-1.5 grid grid-cols-2 gap-1.5">
                <div v-for="(b, i) in parties" :key="i" class="px-1 py-0.5" :class="template === 'classic' ? 'rounded-sm' : template === 'modern' ? 'border-l-2 bg-slate-50' : ''" :style="{ ...(template === 'classic' ? { background: accent + '12' } : {}), ...(template === 'modern' ? { borderColor: accent } : {}) }">
                    <p class="text-[4px] font-bold tracking-wider uppercase" :style="{ color: template === 'minimal' ? '#94a3b8' : accent }">{{ $tr(b[0]) }}</p>
                    <p class="truncate text-[5.5px] font-semibold text-slate-700">{{ $tr(b[1]) }}</p>
                    <p class="truncate text-[4.5px]">{{ $tr(b[2]) }}</p>
                </div>
            </div>

            <!-- Key facts -->
            <div v-if="facts.length" class="mt-1.5 grid gap-1 border-y border-slate-200 py-0.5" :style="{ gridTemplateColumns: `repeat(${facts.length}, minmax(0, 1fr))` }">
                <div v-for="f in facts" :key="f[0]" class="min-w-0"><p class="text-[3.5px] font-bold uppercase">{{ $tr(f[0]) }}</p><p class="truncate text-[4.5px] font-semibold text-slate-700">{{ $tr(f[1]) }}</p></div>
            </div>

            <!-- Terms: numbered clauses instead of a table -->
            <div v-if="doc === 'subscription'" class="mt-2 space-y-1">
                <div v-for="(c, i) in clauses" :key="i" class="flex gap-1">
                    <b class="shrink-0 text-[6px]" :style="{ color: accent }">{{ i + 1 }}.</b>
                    <span class="flex-1 truncate text-[6px] text-slate-600">{{ $tr(c) }}</span>
                </div>
            </div>

            <!-- Report: multi-column data table -->
            <div v-else-if="doc === 'report' || doc === 'occupancy' || doc === 'collection'" class="mt-2 overflow-hidden" :class="template === 'minimal' ? '' : 'rounded-sm'">
                <div class="grid h-2.5 grid-cols-[1.6fr_repeat(4,1fr)] items-center gap-0.5 px-0.5 text-[4px] font-bold uppercase" :class="template === 'modern' ? 'text-white' : 'text-slate-600'" :style="template === 'minimal' ? { borderBottom: `1px solid ${accent}` } : { background: template === 'modern' ? accent : accent + '26' }">
                    <span v-for="(h, hi) in tableHead" :key="h" :class="hi ? 'text-right' : ''">{{ $tr(h) }}</span>
                </div>
                <div v-for="(r, i) in tableRows" :key="i" class="grid h-2.5 grid-cols-[1.6fr_repeat(4,1fr)] items-center gap-0.5 border-b border-slate-100 px-0.5 text-[4.5px] text-slate-600" :class="template === 'modern' && i % 2 === 1 ? 'bg-slate-50' : ''">
                    <span class="truncate font-semibold text-slate-700">{{ $tr(r[0]) }}</span><span v-for="c in r.slice(1)" :key="c" class="text-right">{{ $tr(c) }}</span>
                </div>
                <div class="grid h-2.5 grid-cols-[1.6fr_repeat(4,1fr)] items-center gap-0.5 px-0.5 text-[4.5px] font-bold text-slate-700" :style="template === 'minimal' ? { borderTop: `1px solid ${accent}` } : { background: accent + '14' }">
                    <span v-for="(h, hi) in tableTotal" :key="h" :class="hi ? 'text-right' : ''">{{ $tr(h) }}</span>
                </div>
            </div>
            <!-- Table -->
            <div v-else class="mt-2 overflow-hidden" :class="template === 'minimal' ? '' : 'rounded-sm'">
                <div class="flex h-2.5 items-center justify-between px-0.5 text-[4px] font-bold uppercase" :class="template === 'modern' ? 'text-white' : 'text-slate-600'" :style="template === 'minimal' ? { borderBottom: `1px solid ${accent}` } : { background: template === 'modern' ? accent : accent + '26' }">
                    <span>{{ $t('Description') }}</span><span>{{ $t('Amount') }}</span>
                </div>
                <div v-for="(r, i) in lines" :key="i" class="flex h-2.5 items-center justify-between gap-1 border-b border-slate-100 px-0.5 text-slate-600" :class="template === 'modern' && i % 2 === 1 ? 'bg-slate-50' : ''">
                    <span class="truncate">{{ $tr(r.label) }}</span><span class="shrink-0">{{ money(r.amount) }}</span>
                </div>
            </div>
            <div v-if="doc === 'report'" class="mt-2 flex h-6 items-end gap-0.5">
                <span v-for="(h, i) in [40, 65, 50, 85, 70, 95]" :key="i" class="flex-1 rounded-t-sm" :style="{ height: h + '%', background: accent, opacity: 0.35 + i * 0.1 }" />
            </div>

            <!-- Summary -->
            <div v-if="doc !== 'subscription'" class="mt-1.5 ml-auto w-1/2 text-[4.5px]">
                <p v-for="r in summary" :key="r" class="flex justify-between px-0.5"><span>{{ $tr(r) }}</span><span>{{ s ? '' : '- - -' }}</span></p>
                <p class="mt-0.5 flex items-center justify-between rounded-sm px-1 py-0.5 text-[6px] font-bold" :class="template === 'modern' ? 'text-white' : ''" :style="template === 'modern' ? { background: accent } : { background: template === 'classic' ? accent + '1f' : 'transparent', color: accent, borderTop: template === 'minimal' ? `1px solid ${accent}` : '' }"><span>{{ totalLabel }}</span><span v-if="s">{{ money(total) }}</span></p>
            </div>

            <!-- Notes -->
            <div v-if="notes.length" class="mt-1.5 space-y-1">
                <div v-for="n in notes" :key="n">
                    <p class="text-[4px] font-bold tracking-wider uppercase" :style="{ color: template === 'minimal' ? '#94a3b8' : accent }">{{ n }}</p>
                    <div class="mt-0.5 h-0.5 w-full rounded bg-slate-100" /><div class="mt-0.5 h-0.5 w-3/4 rounded bg-slate-100" />
                </div>
            </div>
        </div>

        <div v-if="signature" class="absolute bottom-6 left-3 flex w-[calc(100%-1.5rem)] gap-4"><span class="flex-1 border-t border-slate-300 pt-0.5 text-[4.5px]">{{ $tr(sigLabels[0]) }}</span><span class="flex-1 border-t border-slate-300 pt-0.5 text-[4.5px]">{{ $tr(sigLabels[1]) }}</span></div>
        <p class="absolute right-3 bottom-2 left-3 flex justify-between truncate text-[4.5px]"><span class="truncate">{{ $tr(footer) }}</span><span class="shrink-0">{{ $t('Page 1 of 1') }}</span></p>
        <span class="absolute top-1 right-1.5 text-[5px] text-slate-300" :class="template === 'modern' ? '!text-white/60' : ''">{{ paper }}</span>
    </div>
</template>
