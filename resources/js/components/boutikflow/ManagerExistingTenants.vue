<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, LoaderCircle, MessageSquareText, Pencil, Plus, Search, Upload } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, ref, watch } from 'vue';
import { COLUMNS, emptyRow, errorsByRow, readSpreadsheet, TEMPLATE_URL, type Entered, type ExistingRow, type FreeShop, type TenantChoice } from './existingTenantsCsv';
import BulkDeleteButton from './BulkDeleteButton.vue';
import PaginationComponent from './PaginationComponent.vue';
import SlideOver from './SlideOver.vue';
import StatStrip from './StatStrip.vue';
import { btnGhost, btnPrimary, card, formatDate, inputCls, labelCls, TODAY } from './shared';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

/** Configuration › Existing tenants: tenants who rented before Iponi Immo, with their old debt (administrators). */

const props = defineProps<{ entered: Entered[]; freeShops: FreeShop[]; tenantChoices: TenantChoice[] }>();
const { pushToast } = useBoutikFlowStore();

// ---- Figures
const debt = computed(() => props.entered.reduce((a, e) => a + (e.opening?.due ?? 0), 0));
const collected = computed(() => props.entered.reduce((a, e) => a + (e.opening?.paid ?? 0), 0));
const notSent = computed(() => new Set(props.entered.filter((e) => !e.signInSentAt).map((e) => e.tenantId)).size);
const left = (e: Entered) => Math.max(0, (e.opening?.due ?? 0) - (e.opening?.paid ?? 0));

// ---- List
const PER = 10;
const page = ref(1);
const q = ref('');
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return props.entered.filter((e) => !s || `${e.shopCode} ${e.businessName} ${e.contactName} ${e.phone}`.toLowerCase().includes(s));
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER)));
const rows = computed(() => filtered.value.slice((page.value - 1) * PER, page.value * PER));
watch(q, () => (page.value = 1));

// Selection = tenants to text their sign-in details.
const selected = ref<Set<string>>(new Set());
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    if (n.has(id)) n.delete(id);
    else n.add(id);
    selected.value = n;
};
const pageTenantIds = computed(() => [...new Set(rows.value.map((e) => e.tenantId))]);
const isAll = computed(() => pageTenantIds.value.length > 0 && pageTenantIds.value.every((i) => selected.value.has(i)));
const toggleAll = () => (selected.value = isAll.value ? new Set() : new Set(pageTenantIds.value));

const sending = ref(false);
const sendSignIn = (ids: string[]) => {
    if (!ids.length || sending.value) return;
    if (!window.confirm(trans('Text sign-in details to :count tenant(s)? Each SMS costs about 145 FCFA.', { count: String(ids.length) }))) return;
    sending.value = true;
    router.post('/configuration/existing-tenants/sign-in', { tenants: ids }, {
        preserveScroll: true,
        onSuccess: (p) => {
            const r = (p.flash as { signIn?: { sent: number; failed: string[] } }).signIn;
            if (r?.sent) pushToast(trans('Sign-in details sent'), trans(':count SMS sent', { count: String(r.sent) }), 'emerald');
            if (r?.failed.length) pushToast(trans('Not sent'), r.failed.join(', '), 'amber');
            selected.value = new Set();
        },
        onFinish: () => (sending.value = false),
    });
};

// ---- One tenant (form)
const formOpen = ref(false);
const saving = ref(false);
const tenantMode = ref<'new' | 'existing'>('new');
const form = reactive<ExistingRow>(emptyRow());
const formErrors = ref<Record<string, string>>({});
const openForm = () => {
    // The tenant is put in a shop that is already in the app and has nobody in it.
    if (!props.freeShops.length) {
        pushToast(trans('No free shop'), trans('Every shop has a tenant, or no shop exists yet. Add the shop on the Shops page first.'), 'amber');
        return;
    }
    Object.assign(form, emptyRow(), { debtDueDate: TODAY, shopCode: props.freeShops[0]?.code ?? '' });
    form.monthlyRent = String(props.freeShops[0]?.monthlyRent ?? '');
    tenantMode.value = 'new';
    formErrors.value = {};
    formOpen.value = true;
};
watch(
    () => form.shopCode,
    (code) => {
        const shop = props.freeShops.find((s) => s.code === code);
        if (shop && formOpen.value) form.monthlyRent = String(shop.monthlyRent);
    },
);
const leftAfter = computed(() => Number(form.oldDebt || 0));
const save = (rowsToSave: ExistingRow[], onDone: () => void, onErrors: (e: Record<number, Record<string, string>>, all: Record<string, string>) => void) => {
    saving.value = true;
    router.post('/configuration/existing-tenants', { rows: rowsToSave } as never, {
        preserveScroll: true,
        onSuccess: (p) => {
            const n = (p.flash as { existingTenants?: { saved: number } }).existingTenants?.saved ?? rowsToSave.length;
            pushToast(trans('Existing tenants saved'), trans(':count subscription(s) entered', { count: String(n) }), 'emerald');
            onDone();
        },
        onError: (e) => {
            onErrors(errorsByRow(e as Record<string, string>), e as Record<string, string>);
            pushToast(trans('Nothing was saved'), trans('Correct the highlighted fields and try again.'), 'amber');
        },
        onFinish: () => (saving.value = false),
    });
};
const submitForm = () => {
    const row: ExistingRow = { ...form };
    if (tenantMode.value === 'existing') {
        row.businessName = row.contactName = row.phone = row.email = '';
    } else delete row.tenantId;
    save([row], () => (formOpen.value = false), (byRow, all) => (formErrors.value = byRow[0] ?? { shopCode: Object.values(all)[0] ?? '' }));
};

// ---- Edit a tenant's details (name, company, phone, email, language)
const editing = ref<Entered | null>(null);
const editForm = reactive({ contactName: '', businessName: '', phone: '', email: '', language: 'fr' as 'fr' | 'en' });
const editErrors = ref<Record<string, string>>({});
const editSaving = ref(false);
const openEdit = (e: Entered) => {
    Object.assign(editForm, { contactName: e.contactName, businessName: e.businessName, phone: e.phone, email: e.email, language: e.language });
    editErrors.value = {};
    editing.value = e;
};
const saveEdit = () => {
    const e = editing.value;
    if (!e || editSaving.value) return;
    editSaving.value = true;
    router.patch(`/tenants/${e.tenantId}`, { ...editForm, businessName: editForm.businessName.trim(), email: editForm.email.trim() || null, category: e.category || 'Retail' } as never, {
        preserveScroll: true,
        onSuccess: () => {
            pushToast(trans(':a updated', { a: editForm.contactName }), trans('Tenant details saved'), 'emerald');
            editing.value = null;
        },
        onError: (err) => {
            editErrors.value = err;
            pushToast(trans('Could not save'), Object.values(err)[0] ?? trans('Check the highlighted fields'), 'amber');
        },
        onFinish: () => (editSaving.value = false),
    });
};

// ---- Spreadsheet import
const importOpen = ref(false);
const imported = ref<ExistingRow[]>([]);
const importErrors = ref<Record<number, Record<string, string>>>({});
const fileInput = ref<HTMLInputElement | null>(null);
const reading = ref(false);
const downloadTemplate = () => {
    if (!props.freeShops.length) pushToast(trans('No free shop'), trans('The template has an example row only: add the shops on the Shops page first.'), 'amber');
    window.location.assign(TEMPLATE_URL);
};
const readFile = async (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    (event.target as HTMLInputElement).value = '';
    if (!file) return;
    let rowsRead: ExistingRow[];
    reading.value = true;
    try {
        rowsRead = await readSpreadsheet(file);
    } catch (e) {
        pushToast(trans('This file could not be read'), (e as Error).message === 'unsupported' ? trans('Use the Excel template (.xlsx) or a CSV file.') : trans('Save it in Excel as .xlsx and try again.'), 'amber');
        return;
    } finally {
        reading.value = false;
    }
    if (!rowsRead.length) {
        pushToast(trans('No rows found'), trans('Use the template: one row per shop under the column titles.'), 'amber');
        return;
    }
    imported.value = rowsRead;
    importErrors.value = {};
    importOpen.value = true;
};
const importTotal = computed(() => imported.value.reduce((a, r) => a + (Number(String(r.oldDebt).replace(/\D/g, '')) || 0), 0));
const submitImport = () =>
    save(imported.value, () => (importOpen.value = false), (byRow) => (importErrors.value = byRow));
const PREVIEW: (keyof ExistingRow)[] = ['shopCode', 'contactName', 'phone', 'monthlyRent', 'startDate', 'paidUpTo', 'oldDebt', 'caution'];
const titleOf = (key: keyof ExistingRow) => COLUMNS.find((c) => c[1] === key)?.[0] ?? key;
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">{{ $t('Existing tenants') }}</h1>
                <p class="max-w-2xl text-sm text-slate-500">
                    {{ $t('Tenants from before Iponi Immo, and what they still owe.') }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="btnGhost" class="!rounded-xl" @click="downloadTemplate"><Download class="h-4 w-4" />{{ $t('Template') }}</button>
                <button type="button" :class="btnGhost" class="!rounded-xl" :disabled="reading" @click="fileInput?.click()"><LoaderCircle v-if="reading" class="h-4 w-4 animate-spin" /><Upload v-else class="h-4 w-4" />{{ $t('Import spreadsheet') }}</button>
                <input ref="fileInput" type="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="hidden" @change="readFile" />
                <button type="button" :class="btnPrimary" class="!rounded-xl" @click="openForm"><Plus class="h-4 w-4" />{{ $t('Add tenant') }}</button>
            </div>
        </div>

        <StatStrip
            :lead="{ label: 'Opening balances still owed', value: formatFCFA(Math.max(0, debt - collected)), tone: debt - collected > 0 ? 'text-rose-600' : 'text-emerald-600' }"
            :items="[
                { label: 'Subscriptions entered', value: entered.length },
                { label: 'Opening balances', value: formatFCFA(debt) },
                { label: 'Collected so far', value: formatFCFA(collected) },
                { label: 'Sign-in not sent', value: notSent },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="text-[12.5px] text-slate-500">{{ $t('No SMS is sent when a tenant is entered. Select tenants and send their sign-in details when you are ready.') }}</p>
            <div class="relative w-full sm:w-80">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="q" :class="inputCls" class="!pl-9" :placeholder="$t('Shop, tenant or phone…')" />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="w-12 p-3.5 pl-6"><input type="checkbox" class="bf-check" :checked="isAll" :disabled="!rows.length" :aria-label="$t('Select all')" @change="toggleAll" /></th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Tenant') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Monthly rent') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Paid up to') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Opening balance') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Still owed') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Sign-in') }}</th>
                            <th class="p-3.5 pr-6"><span class="sr-only">{{ $t('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="e in rows" :key="e.id" :class="selected.has(e.tenantId) ? 'bg-bf-accent/[0.04]' : 'hover:bg-slate-50/70'">
                            <td class="p-3.5 pl-6"><input type="checkbox" class="bf-check" :checked="selected.has(e.tenantId)" :aria-label="$t('Select :a', { a: String(e.contactName) })" @change="toggleSel(e.tenantId)" /></td>
                            <td class="p-3.5">
                                <p class="font-bold tabular-nums">{{ e.shopCode }}</p>
                                <p class="text-xs text-slate-400">{{ e.zone ?? '—' }}</p>
                            </td>
                            <td class="p-3.5">
                                <p class="font-medium text-slate-900">{{ e.contactName }}</p>
                                <p class="text-xs text-slate-400">{{ e.phone }}</p>
                            </td>
                            <td class="p-3.5 text-right tabular-nums">{{ formatFCFA(e.monthlyRent) }}</td>
                            <td class="p-3.5 text-slate-700">{{ formatDate(e.paidUpTo) }}</td>
                            <td class="p-3.5 text-right tabular-nums">
                                <span v-if="e.opening">{{ formatFCFA(e.opening.due) }}</span>
                                <span v-else class="text-slate-400">{{ $t('None') }}</span>
                            </td>
                            <td class="p-3.5 text-right font-medium tabular-nums" :class="left(e) ? 'text-rose-600' : 'text-emerald-600'">
                                {{ e.opening ? formatFCFA(left(e)) : '—' }}
                            </td>
                            <td class="p-3.5">
                                <span v-if="e.signInSentAt" class="text-[12.5px] text-emerald-700">{{ $t('Sent :date', { date: formatDate(e.signInSentAt.slice(0, 10)) }) }}</span>
                                <button v-else type="button" class="inline-flex items-center gap-1 text-[12.5px] font-medium text-bf-accent hover:underline" :disabled="sending" @click="sendSignIn([e.tenantId])">
                                    <MessageSquareText class="h-3.5 w-3.5" />{{ $t('Send') }}
                                </button>
                            </td>
                            <td class="p-3.5 pr-6 text-right">
                                <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent" :title="$t('Edit tenant')" :aria-label="$t('Edit :a', { a: String(e.contactName) })" @click="openEdit(e)">
                                    <Pencil class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td colspan="9" class="p-10 text-center text-slate-500">
                                <FileSpreadsheet class="mx-auto mb-2 h-6 w-6 text-slate-300" />
                                {{ entered.length ? $t('No tenant matches this search.') : $t('No existing tenant entered yet. Add them one by one or import the spreadsheet template.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationComponent :current-page="page" :total-pages="pages" :total-items="filtered.length" :items-per-page="PER" @change-page="page = $event" />
        </section>

        <Teleport to="body">
            <div v-if="selected.size" class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5">
                <div class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl">
                    <p class="text-[13px] tabular-nums"><b>{{ selected.size }}</b> {{ $t('selected') }}</p>
                    <button class="inline-flex h-8 items-center gap-1.5 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 hover:bg-slate-100" :disabled="sending" @click="sendSignIn([...selected])">
                        <MessageSquareText class="h-3.5 w-3.5" />{{ $t('Send sign-in details') }}
                    </button>
                    <BulkDeleteButton type="tenant" :ids="selected" @done="selected = new Set()" />
                    <button class="grid h-8 w-8 place-items-center rounded-full text-white/60 hover:bg-white/10 hover:text-white" :aria-label="$t('Clear selection')" @click="selected = new Set()">✕</button>
                </div>
            </div>
        </Teleport>

        <!-- Edit a tenant's details -->
        <SlideOver :open="!!editing" :title="$t('Edit tenant')" :subtitle="editing ? `${editing.contactName} · ${editing.shopCode}` : ''" @close="editing = null">
            <form id="existing-tenant-edit" class="space-y-4" @submit.prevent="saveEdit">
                <div>
                    <label :class="labelCls">{{ $t('Tenant name') }}</label>
                    <input v-model="editForm.contactName" :class="inputCls" required />
                    <p v-if="editErrors.contactName" class="mt-1 text-xs text-rose-600">{{ editErrors.contactName }}</p>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Company (optional)') }}</label>
                    <input v-model="editForm.businessName" :class="inputCls" />
                    <p v-if="editErrors.businessName" class="mt-1 text-xs text-rose-600">{{ editErrors.businessName }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Phone') }}</label>
                        <input v-model="editForm.phone" :class="inputCls" inputmode="tel" required />
                        <p v-if="editErrors.phone" class="mt-1 text-xs text-rose-600">{{ editErrors.phone }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Language') }}</label>
                        <select v-model="editForm.language" :class="inputCls">
                            <option value="fr">Français</option>
                            <option value="en">English</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Email (optional)') }}</label>
                    <input v-model="editForm.email" type="email" :class="inputCls" />
                    <p v-if="editErrors.email" class="mt-1 text-xs text-rose-600">{{ editErrors.email }}</p>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="existing-tenant-edit" :class="btnPrimary" class="w-full justify-center !rounded-xl" :disabled="editSaving">
                    <LoaderCircle v-if="editSaving" class="h-4 w-4 animate-spin" />{{ $t('Save changes') }}
                </button>
            </template>
        </SlideOver>

        <!-- One existing tenant -->
        <SlideOver :open="formOpen" :title="$t('Add existing tenant')" :subtitle="$t('A tenant who rented this shop before Iponi Immo.')" @close="formOpen = false">
            <form id="existing-tenant" class="space-y-5" @submit.prevent="submitForm">
                <div>
                    <label :class="labelCls">{{ $t('Shop') }}</label>
                    <select v-model="form.shopCode" :class="inputCls" required>
                        <option v-for="s in freeShops" :key="s.code" :value="s.code">{{ s.code }}{{ s.zone ? ` · ${s.zone}` : '' }}</option>
                    </select>
                    <p v-if="formErrors.shopCode" class="mt-1 text-xs text-rose-600">{{ formErrors.shopCode }}</p>
                </div>

                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-[13px] font-medium">
                    <button type="button" class="rounded-lg py-1.5" :class="tenantMode === 'new' ? 'bg-white shadow-sm' : 'text-slate-500'" @click="tenantMode = 'new'">{{ $t('Not in the app yet') }}</button>
                    <button type="button" class="rounded-lg py-1.5" :class="tenantMode === 'existing' ? 'bg-white shadow-sm' : 'text-slate-500'" @click="tenantMode = 'existing'">{{ $t('Tenant already in the app') }}</button>
                </div>
                <div v-if="tenantMode === 'existing'">
                    <label :class="labelCls">{{ $t('Tenant') }}</label>
                    <select v-model="form.tenantId" :class="inputCls" required>
                        <option value="" disabled>{{ $t('Choose a tenant') }}</option>
                        <option v-for="t in tenantChoices" :key="t.id" :value="t.id">{{ t.contactName }} · {{ t.phone }}</option>
                    </select>
                    <p v-if="formErrors.tenantId" class="mt-1 text-xs text-rose-600">{{ formErrors.tenantId }}</p>
                </div>
                <template v-else>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label :class="labelCls">{{ $t('Tenant name') }}</label>
                            <input v-model="form.contactName" :class="inputCls" required />
                            <p v-if="formErrors.contactName" class="mt-1 text-xs text-rose-600">{{ formErrors.contactName }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Company (optional)') }}</label>
                            <input v-model="form.businessName" :class="inputCls" />
                            <p v-if="formErrors.businessName" class="mt-1 text-xs text-rose-600">{{ formErrors.businessName }}</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label :class="labelCls">{{ $t('Phone') }}</label>
                            <input v-model="form.phone" :class="inputCls" inputmode="tel" placeholder="6XX XX XX XX" required />
                            <p v-if="formErrors.phone" class="mt-1 text-xs text-rose-600">{{ formErrors.phone }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Language') }}</label>
                            <select v-model="form.language" :class="inputCls">
                                <option value="fr">Français</option>
                                <option value="en">English</option>
                            </select>
                        </div>
                    </div>
                </template>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Monthly rent') }} (FCFA)</label>
                        <input v-model="form.monthlyRent" type="number" min="1" :class="inputCls" class="tabular-nums" required />
                        <p v-if="formErrors.monthlyRent" class="mt-1 text-xs text-rose-600">{{ formErrors.monthlyRent }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Billing cycle') }}</label>
                        <select v-model="form.billingCycle" :class="inputCls">
                            <option value="Monthly">{{ $t('Monthly') }}</option>
                            <option value="Quarterly">{{ $t('Quarterly') }}</option>
                            <option value="Yearly">{{ $t('Yearly') }}</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Real start date') }}</label>
                        <input v-model="form.startDate" type="date" :max="TODAY" :class="inputCls" required />
                        <p v-if="formErrors.startDate" class="mt-1 text-xs text-rose-600">{{ formErrors.startDate }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Paid up to (month)') }}</label>
                        <input v-model="form.paidUpTo" type="month" :class="inputCls" required />
                        <p v-if="formErrors.paidUpTo" class="mt-1 text-xs text-rose-600">{{ formErrors.paidUpTo }}</p>
                    </div>
                </div>
                <p class="-mt-2 text-[12px] text-slate-500">{{ $t('The app bills from the month after "paid up to". Months before it are never billed.') }} {{ $t('Paid in advance? Choose the last month already paid, even a future one: the app bills nothing until then.') }}</p>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Old debt') }} (FCFA)</label>
                        <input v-model="form.oldDebt" type="number" min="0" :class="inputCls" class="tabular-nums" />
                        <p v-if="formErrors.oldDebt" class="mt-1 text-xs text-rose-600">{{ formErrors.oldDebt }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Debt due date') }}</label>
                        <input v-model="form.debtDueDate" type="date" :class="inputCls" :disabled="!leftAfter" />
                        <p v-if="formErrors.debtDueDate" class="mt-1 text-xs text-rose-600">{{ formErrors.debtDueDate }}</p>
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Note on the debt (optional)') }}</label>
                    <input v-model="form.note" :class="inputCls" maxlength="200" :placeholder="$t('e.g. Rent Aug–Oct 2026 unpaid')" :disabled="!leftAfter" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Caution already held') }} (FCFA)</label>
                        <input v-model="form.caution" type="number" min="0" :class="inputCls" class="tabular-nums" />
                        <p v-if="formErrors.caution" class="mt-1 text-xs text-rose-600">{{ formErrors.caution }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Activity') }}</label>
                        <input v-model="form.activity" :class="inputCls" maxlength="150" />
                    </div>
                </div>
                <p class="rounded-xl bg-slate-50 p-3 text-[12px] text-slate-500">
                    {{ leftAfter ? $t('An opening balance invoice of :a will be created. It is followed, reminded and paid like any invoice.', { a: formatFCFA(leftAfter) }) : $t('No debt: no invoice is created now.') }}
                    {{ $t('The caution was paid before the app, so it is not invoiced.') }}
                </p>
            </form>
            <template #footer>
                <button type="submit" form="existing-tenant" :disabled="saving" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                    <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />{{ $t('Save existing tenant') }}
                </button>
            </template>
        </SlideOver>

        <!-- Spreadsheet preview -->
        <SlideOver :open="importOpen" :title="$t('Import existing tenants')" :subtitle="$t(':count row(s) read. Nothing is saved until you confirm; if one row is wrong, nothing is saved.', { count: String(imported.length) })" @close="importOpen = false">
            <div class="space-y-3">
                <p class="text-[12.5px] text-slate-500">{{ $t('Opening balances in this file: :a', { a: formatFCFA(importTotal) }) }}</p>
                <div v-for="(r, i) in imported" :key="i" class="rounded-xl border p-3" :class="importErrors[i] ? 'border-rose-300 bg-rose-50/50' : 'border-slate-200'">
                    <p class="mb-1.5 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">{{ $t('Row :n', { n: String(i + 2) }) }}</p>
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-[12.5px]">
                        <template v-for="key in PREVIEW" :key="key">
                            <dt class="text-slate-500">{{ $t(titleOf(key)) }}</dt>
                            <dd class="truncate font-medium" :class="importErrors[i]?.[key] ? 'text-rose-700' : 'text-slate-800'">{{ r[key] || '—' }}</dd>
                        </template>
                    </dl>
                    <ul v-if="importErrors[i]" class="mt-2 list-disc pl-4 text-[12px] text-rose-700">
                        <li v-for="(m, k) in importErrors[i]" :key="k">{{ $tr(m) }}</li>
                    </ul>
                </div>
            </div>
            <template #footer>
                <button type="button" :disabled="saving || !imported.length" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45" @click="submitImport">
                    <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />{{ $t('Save all :count', { count: String(imported.length) }) }}
                </button>
            </template>
        </SlideOver>
    </div>
</template>
