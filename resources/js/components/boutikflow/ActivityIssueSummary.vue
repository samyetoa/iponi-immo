<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { CircleCheck, Clock3, MapPin, UserRound, Users } from '@lucide/vue';
import { computed } from 'vue';
import { formatDate } from './shared';

export interface IssueInfo {
    id: number; title: string; detail: string; category: string; severity: string; status: string;
    shop: string; zone: string; reporter: string; assignee: string; openedAt: string | null; resolvedAt: string | null;
}
export interface IssueLogEntry {
    at: string; by: string; action: string; title: string;
    changes: Record<string, { from: unknown; to: unknown }> | null; internal: boolean; current: boolean;
}

const props = defineProps<{ issue: IssueInfo; history: IssueLogEntry[]; today: string }>();

const STATUS: Record<string, string> = { Open: 'bg-rose-50 text-rose-600', 'In progress': 'bg-amber-50 text-amber-600', Resolved: 'bg-emerald-50 text-emerald-600' };
const SEV: Record<string, string> = { Critical: 'bg-rose-50 text-rose-600', High: 'bg-orange-50 text-orange-600', Medium: 'bg-amber-50 text-amber-600', Low: 'bg-slate-100 text-slate-500' };

const days = (a: string, b: string) => Math.max(0, Math.round((new Date(b).getTime() - new Date(a).getTime()) / 86400000));
const open = computed(() => props.issue.openedAt ?? props.history[0]?.at ?? props.today);
const age = computed(() => days(open.value, props.issue.resolvedAt ?? props.today));
const ordered = computed(() => [...props.history].sort((a, b) => (a.at < b.at ? -1 : 1)));
const comments = computed(() => props.history.filter((h) => h.action === 'issue.commented').length);
const updates = computed(() => props.history.filter((h) => h.action === 'issue.updated').length);
// Days spent in each status, rebuilt from the status changes in the log
const STEPS = ['Open', 'In progress', 'Resolved'];
const timeline = computed(() => {
    const spent: Record<string, number> = {};
    let cur = '';
    let from = open.value;
    for (const h of ordered.value) {
        const c = h.changes?.status;
        if (!c) continue;
        if (!cur) cur = String(c.from);
        spent[cur] = (spent[cur] ?? 0) + days(from, h.at);
        cur = String(c.to);
        from = h.at;
    }
    if (!cur) cur = props.issue.status;
    if (cur !== 'Resolved') spent[cur] = (spent[cur] ?? 0) + days(from, props.today);
    const at = Math.max(0, STEPS.indexOf(props.issue.status));
    return STEPS.map((name, i) => ({ name, days: spent[name] ?? 0, state: i < at ? 'done' : i === at ? 'current' : 'todo' }));
});
// Who worked on it
const people = computed(() => {
    const m = new Map<string, { name: string; n: number; last: string }>();
    for (const h of ordered.value) {
        const x = m.get(h.by) ?? { name: h.by, n: 0, last: h.at };
        x.n++;
        x.last = h.at;
        m.set(h.by, x);
    }
    return [...m.values()].sort((a, b) => b.n - a.n);
});
const last = computed(() => ordered.value[ordered.value.length - 1]);

const stats = computed(() => [
    { k: 'Status', v: props.issue.status, pill: STATUS[props.issue.status] },
    { k: 'Severity', v: props.issue.severity, pill: SEV[props.issue.severity] },
    { k: props.issue.resolvedAt ? 'Resolved in' : 'Open for', v: `${age.value} ${age.value === 1 ? 'day' : 'days'}` },
    { k: 'Activity', v: trans(':a updates · :b notes', { a: String(updates.value), b: String(comments.value) }) },
]);
</script>

<template>
    <div class="px-6 pt-5 pb-6">
        <!-- Title -->
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[11px] font-medium tracking-[0.14em] text-slate-400 uppercase">{{ $t('Issue summary') }}</p>
                <h3 class="mt-0.5 truncate text-[15px] font-semibold text-slate-900">{{ issue.title }}</h3>
                <p v-if="issue.detail" class="mt-0.5 line-clamp-2 max-w-2xl text-[12.5px] text-slate-500">{{ issue.detail }}</p>
            </div>
            <span class="rounded-full bg-white px-2.5 py-1 text-[11.5px] font-medium text-slate-600 ring-1 ring-slate-200">{{ $tr(issue.category) }}</span>
        </div>

        <!-- Summary strip -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="s in stats" :key="s.k" class="rounded-xl border border-slate-100 bg-white p-3.5">
                <p class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t(s.k) }}</p>
                <p class="mt-1.5">
                    <span v-if="s.pill" class="rounded-full px-2.5 py-0.5 text-[12px] font-semibold" :class="s.pill">{{ s.v }}</span>
                    <span v-else class="text-[14px] font-semibold text-slate-900 tabular-nums">{{ s.k === 'Activity' ? $t(':a updates · :b notes', { a: String(updates), b: String(comments) }) : s.v }}</span>
                </p>
            </div>
        </div>

        <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-5">
            <!-- Details + status path -->
            <div class="space-y-3 lg:col-span-2">
                <div class="rounded-xl border border-slate-100 bg-white p-4">
                    <p class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Details') }}</p>
                    <dl class="space-y-2.5 text-[12.5px]">
                        <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-1.5 text-slate-500"><MapPin class="h-3.5 w-3.5" />{{ $t('Shop') }}</dt><dd class="truncate font-medium">{{ issue.shop || '—' }}<template v-if="issue.zone"> · {{ issue.zone }}</template></dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-1.5 text-slate-500"><UserRound class="h-3.5 w-3.5" />{{ $t('Reported by') }}</dt><dd class="truncate font-medium">{{ issue.reporter || '—' }}</dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-1.5 text-slate-500"><Users class="h-3.5 w-3.5" />{{ $t('Assigned to') }}</dt><dd class="truncate font-medium">{{ issue.assignee || $t('Unassigned') }}</dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-1.5 text-slate-500"><Clock3 class="h-3.5 w-3.5" />{{ $t('Opened') }}</dt><dd class="font-medium tabular-nums">{{ formatDate(open.slice(0, 10)) }}</dd></div>
                        <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-1.5 text-slate-500"><CircleCheck class="h-3.5 w-3.5" />{{ $t('Resolved') }}</dt><dd class="font-medium tabular-nums">{{ issue.resolvedAt ? formatDate(issue.resolvedAt.slice(0, 10)) : '—' }}</dd></div>
                    </dl>
                </div>
            </div>

            <!-- Progress: time spent in each status + people involved -->
            <div class="rounded-xl border border-slate-100 bg-white p-4 lg:col-span-3">
                <p class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Progress') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    <div v-for="(t, i) in timeline" :key="t.name">
                        <div class="flex items-center gap-1.5">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold" :class="t.state === 'todo' ? 'bg-slate-100 text-slate-400' : t.state === 'current' ? 'bg-bf-accent text-white' : 'bg-emerald-500 text-white'"><CircleCheck v-if="t.state === 'done'" class="h-3 w-3" /><template v-else>{{ i + 1 }}</template></span>
                            <span class="h-1 flex-1 rounded-full" :class="t.state === 'done' ? 'bg-emerald-400' : t.state === 'current' ? 'bg-bf-accent/40' : 'bg-slate-100'" />
                        </div>
                        <p class="mt-1.5 text-[12.5px] font-medium text-slate-900">{{ $t(t.name) }}</p>
                        <p class="text-[11.5px] text-slate-400 tabular-nums">{{ t.state === 'todo' ? '—' : `${t.days} ${t.days === 1 ? $t('day') : $t('days')}` }}</p>
                    </div>
                </div>

                <p class="mt-5 mb-2 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('People involved') }}</p>
                <ul class="space-y-2">
                    <li v-for="p in people" :key="p.name" class="flex items-center gap-2.5 text-[12.5px]">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-[10px] font-semibold text-slate-600">{{ p.name.slice(0, 1).toUpperCase() }}</span>
                        <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ p.name }}</span>
                        <span class="text-slate-400 tabular-nums">{{ $t(':a actions', { a: String(p.n) }) }} · {{ formatDate(p.last.slice(0, 10)) }}</span>
                    </li>
                </ul>
                <p v-if="last" class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-[12px] text-slate-500">{{ $t('Last activity') }}: <span class="font-medium text-slate-700">{{ last.title }}</span></p>
            </div>
        </div>
    </div>
</template>
