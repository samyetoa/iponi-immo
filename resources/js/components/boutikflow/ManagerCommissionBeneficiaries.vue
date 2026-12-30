<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays, CalendarX2, LoaderCircle, Pencil, Percent, Plus, Search, UserRound } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import SlideOver from './SlideOver.vue';
import StatStrip from './StatStrip.vue';
import { btnPrimary, card, formatDate, inputCls, labelCls, TODAY } from './shared';
import { actingUserId, useBoutikFlowStore } from './useBoutikFlowStore';

type Assignment = { id: number; userId: number; name: string; type: string | null; rate: number; startsOn: string; endsOn: string | null };
type Admin = { id: number; name: string; type: string | null };

const props = defineProps<{ assignments: Assignment[]; admins: Admin[] }>();
// Your own line opens your profile page; anyone else's opens their user page.
const openUser = (a: Assignment) =>
    router.visit(String(a.userId) === String(actingUserId.value) ? '/configuration/profile' : `/configuration/users?user=${a.userId}`);
const { pushToast } = useBoutikFlowStore();

const PER = 8;
const page = ref(1);
const q = ref('');
const tab = ref<'All' | 'active' | 'upcoming' | 'ended'>('All');
// A period is running today when it has started and not yet ended.
const state = (a: Assignment) => (a.startsOn > TODAY ? 'upcoming' : !a.endsOn || a.endsOn >= TODAY ? 'active' : 'ended');
const STATE_PILL = { active: 'bg-emerald-50 text-emerald-700', upcoming: 'bg-sky-50 text-sky-700', ended: 'bg-slate-100 text-slate-500' } as const;
const TABS = ['All', 'active', 'upcoming', 'ended'] as const;
const filtered = computed(() =>
    props.assignments.filter((a) => (tab.value === 'All' || state(a) === tab.value) && (!q.value.trim() || a.name.toLowerCase().includes(q.value.trim().toLowerCase()))),
);
const tabCount = (t: (typeof TABS)[number]) => (t === 'All' ? props.assignments.length : props.assignments.filter((a) => state(a) === t).length);
watch([q, tab], () => (page.value = 1));

// Bulk selection
const selected = ref<Set<number>>(new Set());
const pageIds = computed(() => rows.value.map((a) => a.id));
const isAll = computed(() => pageIds.value.length > 0 && pageIds.value.every((i) => selected.value.has(i)));
const toggleSel = (id: number) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    const n = new Set(selected.value);
    pageIds.value.forEach((i) => (isAll.value ? n.delete(i) : n.add(i)));
    selected.value = n;
};
const bulk = (action: 'end' | 'delete') => {
    if (action === 'delete' && !window.confirm(`${selected.value.size}`)) return;
    router.post('/configuration/commission-rates/bulk', { ids: [...selected.value], action } as never, {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = new Set();
            pushToast(action === 'end' ? 'Rates ended' : 'Rates deleted', undefined, 'emerald');
        },
    });
};
const rows = computed(() => filtered.value.slice((page.value - 1) * PER, page.value * PER));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER)));
const activeShare = computed(() => props.assignments.filter((a) => state(a) === 'active').reduce((t, a) => t + a.rate, 0));
const STATE_LABEL = { active: 'Active', upcoming: 'Upcoming', ended: 'Ended' } as const;

const open = ref(false);
const editing = ref<number | null>(null);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const form = reactive({ user_id: '' as number | '', rate: '' as number | '', starts_on: TODAY as string, ends_on: '' as string });

const add = () => {
    editing.value = null;
    Object.assign(form, { user_id: '', rate: '', starts_on: TODAY, ends_on: '' });
    errors.value = {};
    open.value = true;
};
const edit = (a: Assignment) => {
    editing.value = a.id;
    Object.assign(form, { user_id: a.userId, rate: a.rate, starts_on: a.startsOn, ends_on: a.endsOn ?? '' });
    errors.value = {};
    open.value = true;
};
const submit = () => {
    saving.value = true;
    const body = { ...form, ends_on: form.ends_on || null };
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            pushToast('Commission rate saved', undefined, 'emerald');
        },
        onError: (e: Record<string, string>) => (errors.value = e),
        onFinish: () => (saving.value = false),
    };
    if (editing.value) router.patch(`/configuration/commission-rates/${editing.value}`, body as never, opts);
    else router.post('/configuration/commission-rates', body as never, opts);
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">{{ $t('Commission rates') }}</h1>
                <p class="text-sm text-slate-500">{{ $t('Who receives the management commission, and over which period.') }}</p>
            </div>
            <button type="button" :class="btnPrimary" class="!rounded-xl" @click="add"><Plus class="h-4 w-4" />{{ $t('Add a rate') }}</button>
        </div>

        <StatStrip
            :lead="{ label: 'Commission rate today', value: `${activeShare}%`, tone: 'text-bf-accent' }"
            :items="[
                { label: 'Rates', value: assignments.length },
                { label: 'Active', value: tabCount('active') },
                { label: 'Upcoming', value: tabCount('upcoming') },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('Beneficiaries') }}</h2>
                <p class="mt-1 text-[12.5px] text-slate-500">{{ $t('The Commissions pages name these administrators for every month a period covers.') }}</p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="q" :class="inputCls" class="!pl-9" :placeholder="$t('Search a beneficiary…')" />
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
                    {{ $t(t === 'All' ? 'All' : STATE_LABEL[t]) }}<span class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums">{{ tabCount(t) }}</span>
                    <span v-if="tab === t" class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent" />
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="w-12 p-3.5 pl-6">
                                <input type="checkbox" class="bf-check" :checked="isAll" :indeterminate="selected.size > 0 && !isAll" :disabled="!rows.length" :aria-label="$t('Select all')" @change="toggleAll" />
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Beneficiary') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Commission rate') }}</th>
                            <th class="p-3.5 text-left">{{ $t('From') }}</th>
                            <th class="p-3.5 text-left">{{ $t('To') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-24 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="a in rows" :key="a.id" class="transition" :class="selected.has(a.id) ? 'bg-bf-accent/[0.04]' : 'hover:bg-slate-50/70'">
                            <td class="w-12 p-3.5 pl-6">
                                <input type="checkbox" class="bf-check" :checked="selected.has(a.id)" :aria-label="$t('Select :a', { a: String(a.name) })" @change="toggleSel(a.id)" />
                            </td>
                            <td class="p-3.5">
                                <div class="flex items-center gap-2.5">
                                    <AvatarInitialsComponent :name="a.name" size="sm" variant="soft" />
                                    <span class="font-medium">{{ a.name }}</span>
                                </div>
                            </td>
                            <td class="p-3.5 text-right tabular-nums">{{ a.rate }}%</td>
                            <td class="p-3.5 text-slate-700">{{ formatDate(a.startsOn) }}</td>
                            <td class="p-3.5 text-slate-700">{{ a.endsOn ? formatDate(a.endsOn) : $t('No end date') }}</td>
                            <td class="p-3.5">
                                <span class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium" :class="STATE_PILL[state(a)]">{{ $t(STATE_LABEL[state(a)]) }}</span>
                            </td>
                            <td class="p-3.5 pr-6">
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" :aria-label="$t('Edit')" @click="edit(a)"><Pencil class="h-4 w-4" /></button>
                                    <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" :aria-label="$t('Open user details')" @click="openUser(a)"><ArrowRight class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filtered.length">
                            <td colspan="7" class="px-6 py-14 text-center text-slate-400">
                                {{ assignments.length ? $t('No rate matches.') : $t('No commission rate yet. Add one to name who receives the commission.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationComponent :current-page="page" :total-pages="pages" :total-items="filtered.length" :items-per-page="PER" @change-page="page = $event" />
        </section>

        <Teleport to="body">
            <Transition name="bf-fade">
                <div v-if="selected.size" class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5">
                    <div class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl">
                        <p class="text-[13px] tabular-nums"><b>{{ selected.size }}</b> {{ $t('selected') }}</p>
                        <div class="h-5 w-px bg-white/15" />
                        <button class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100" @click="bulk('end')">{{ $t('End today') }}</button>
                        <button class="h-8 rounded-xl bg-white/10 px-4 text-[12.5px] font-medium transition hover:bg-white/20" @click="bulk('delete')">{{ $t('Delete') }}</button>
                        <button class="grid h-8 w-8 place-items-center rounded-xl text-white/60 transition hover:bg-white/10 hover:text-white" :aria-label="$t('Clear selection')" @click="selected = new Set()">✕</button>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <SlideOver :open="open" :title="editing ? $t('Edit commission rate') : $t('Add a commission rate')" :subtitle="$t('Percentage of the rents of each month that an administrator receives as commission over a period.')" @close="open = false">
            <form id="commission-rate" class="space-y-5" @submit.prevent="submit">
                <div>
                    <label :class="labelCls">{{ $t('Administrator') }}</label>
                    <div class="relative"><UserRound class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><select v-model="form.user_id" :class="inputCls" class="!pl-9" required>
                        <option value="" disabled>{{ $t('Choose an administrator') }}</option>
                        <option v-for="u in admins" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </select></div>
                    <p v-if="errors.user_id" class="mt-1 text-xs text-rose-600">{{ errors.user_id }}</p>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Commission rate (%)') }}</label>
                    <div class="relative"><Percent class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model.number="form.rate" type="number" min="0.01" max="100" step="0.01" :class="inputCls" class="!pl-9" required /></div>
                    <p v-if="errors.rate" class="mt-1 text-xs text-rose-600">{{ errors.rate }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('From') }}</label>
                        <div class="relative"><CalendarDays class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model="form.starts_on" type="date" :class="inputCls" class="!pl-9" required /></div>
                        <p v-if="errors.starts_on" class="mt-1 text-xs text-rose-600">{{ errors.starts_on }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('To') }}</label>
                        <div class="relative"><CalendarX2 class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model="form.ends_on" type="date" :min="form.starts_on" :class="inputCls" class="!pl-9" /></div>
                        <p v-if="errors.ends_on" class="mt-1 text-xs text-rose-600">{{ errors.ends_on }}</p>
                    </div>
                </div>
                <p class="rounded-xl bg-slate-50 p-3 text-[12px] text-slate-500">{{ $t('Leave "To" empty while the rate has no end date. This rate replaces the general rate for the months it covers.') }}</p>
            </form>
            <template #footer>
                <button type="submit" form="commission-rate" :disabled="saving" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                    <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />
                    {{ editing ? $t('Save changes') : $t('Add a rate') }}
                </button>
            </template>
        </SlideOver>
    </div>
</template>
