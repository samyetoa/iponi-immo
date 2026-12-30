<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { Calendar, CalendarDays, ChevronDown, FileSpreadsheet, MapPin, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import { exportCollectionsPdf } from '@/lib/pdf/exports';
import { btnGhost, btnPrimary, inputCls } from './shared';

const props = defineProps<{
    label: string;
    zones: { id: string; name: string }[];
    years: string[];
    /** 'all', 'YYYY' or 'YYYY-MM': what the dropdown starts on */
    period?: string;
    /** Limit the report to one collector (a user id, or '__none' for unassigned) */
    collector?: string;
}>();

const open = ref(false);
const year = ref('');
const month = ref('');
const zone = ref('');

const months = Array.from({ length: 12 }, (_, i) => ({
    v: String(i + 1).padStart(2, '0'),
    label: new Date(2000, i, 1).toLocaleDateString(dateLocale(), { month: 'long' }),
}));
const periodValue = computed(() => (!year.value ? 'all' : month.value ? `${year.value}-${month.value}` : year.value));
const summary = computed(() => {
    const z = zone.value ? props.zones.find((x) => x.id === zone.value)?.name : 'All zones';
    const m = months.find((x) => x.v === month.value)?.label;
    const when = !year.value ? 'All time' : m ? `${m} ${year.value}` : year.value;
    return `${z ?? 'All zones'} · ${when}`;
});

const toggle = () => {
    if (!open.value) {
        const [y, m] = !props.period || props.period === 'all' ? ['', ''] : props.period.split('-');
        year.value = y;
        month.value = m ?? '';
        zone.value = '';
    }
    open.value = !open.value;
};
const run = (format: 'pdf' | 'xlsx') => {
    if (format === 'pdf') {
        // Drawn in the browser with the report template chosen in Settings.
        void exportCollectionsPdf({ period: periodValue.value, zone: zone.value || undefined, collector: props.collector });
        open.value = false;

        return;
    }
    const q = new URLSearchParams({ period: periodValue.value, format });
    if (zone.value) q.set('zone', zone.value);
    if (props.collector) q.set('collector', props.collector);
    window.open(`/collections/report/pdf?${q}`, '_blank');
    open.value = false;
};
const ico = 'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
const sel = '!h-10 !pl-9 !text-[13px]';
const lbl = 'mb-1 block text-[12px] font-medium text-slate-600';
</script>

<template>
    <div class="relative">
        <button :class="btnPrimary" class="!rounded-xl" :aria-expanded="open" @click="toggle">
            <Printer class="h-4 w-4" />{{ $tr(label) }}
            <ChevronDown class="h-4 w-4" />
        </button>
        <template v-if="open">
            <div class="fixed inset-0 z-10" @click="open = false" />
            <div class="absolute right-0 z-20 mt-2 w-[24rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-slate-200 bg-bf-surface/70 shadow-2xl backdrop-blur-2xl backdrop-saturate-150" @keydown.esc="open = false">
                <div class="space-y-3.5 px-5 py-5">
                    <div>
                        <label :class="lbl">{{ $t('Zone') }}</label>
                        <div class="relative">
                            <MapPin :class="ico" />
                            <select v-model="zone" :class="[inputCls, sel]">
                                <option value="">{{ $t('All zones') }}</option>
                                <option v-for="z in zones" :key="z.id" :value="z.id">{{ z.name }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label :class="lbl">{{ $t('Year') }}</label>
                            <div class="relative">
                                <CalendarDays :class="ico" />
                                <select v-model="year" :class="[inputCls, sel]" @change="month = ''">
                                    <option value="">{{ $t('All time') }}</option>
                                    <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label :class="lbl">{{ $t('Month') }}</label>
                            <div class="relative">
                                <Calendar :class="ico" />
                                <select v-model="month" :class="[inputCls, sel]" :disabled="!year">
                                    <option value="">{{ $t('All months') }}</option>
                                    <option v-for="m in months" :key="m.v" :value="m.v">{{ $tr(m.label) }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <p class="rounded-xl bg-slate-50 px-3 py-2 text-[12.5px] text-slate-500">
                        {{ $t('Report for') }} <b class="font-semibold text-slate-800">{{ $tr(summary) }}</b>
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-2.5 px-5 pb-5">
                    <button :class="btnGhost" class="!rounded-xl !bg-white ring-1 ring-slate-200" @click="run('xlsx')">
                        <FileSpreadsheet class="h-4 w-4" />{{ $t('Excel') }}
                    </button>
                    <button :class="btnPrimary" class="!rounded-xl" @click="run('pdf')">
                        <Printer class="h-4 w-4" />{{ $t('PDF') }}
                    </button>
                </div>
            </div>
        </template>
    </div>
</template>
