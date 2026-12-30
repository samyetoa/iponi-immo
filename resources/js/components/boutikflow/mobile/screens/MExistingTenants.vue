<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Download, MessageSquareText, Plus, Upload, X } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, ref } from 'vue';
import { emptyRow, errorsByRow, readSpreadsheet, TEMPLATE_URL, type Entered, type ExistingRow, type FreeShop, type TenantChoice } from '../../existingTenantsCsv';
import { formatDate, TODAY } from '../../shared';
import { useRecordDelete } from '../../useRecordDelete';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import { useServerPage } from '../serverData';

// Phone version of Configuration › Existing tenants (administrators).
const { data, loading, error, reload } = useServerPage<{ entered: Entered[]; freeShops: FreeShop[]; tenantChoices: TenantChoice[] }>(
    '/configuration/existing-tenants',
    'manager/ExistingTenants',
    ['entered', 'freeShops', 'tenantChoices'],
);
const { pushToast } = useBoutikFlowStore();
const entered = computed(() => data.value?.entered ?? []);
const owed = computed(() => entered.value.reduce((a, e) => a + Math.max(0, (e.opening?.due ?? 0) - (e.opening?.paid ?? 0)), 0));

// ---- Send sign-in details
const sending = ref(false);
const sendSignIn = (ids: string[]) => {
    if (!ids.length || sending.value) return;
    if (!window.confirm(trans('Text sign-in details to :count tenant(s)? Each SMS costs about 145 FCFA.', { count: String(ids.length) }))) return;
    sending.value = true;
    router.post('/configuration/existing-tenants/sign-in', { tenants: ids }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (p) => {
            const r = (p.flash as { signIn?: { sent: number; failed: string[] } }).signIn;
            if (r?.sent) pushToast(trans('Sign-in details sent'), trans(':count SMS sent', { count: String(r.sent) }), 'emerald');
            if (r?.failed.length) pushToast(trans('Not sent'), r.failed.join(', '), 'amber');
            void reload();
        },
        onFinish: () => (sending.value = false),
    });
};
const unsent = computed(() => [...new Set(entered.value.filter((e) => !e.signInSentAt).map((e) => e.tenantId))]);

// ---- Save (form or file)
const saving = ref(false);
const save = (rows: ExistingRow[], onDone: () => void, onErrors: (e: Record<number, Record<string, string>>, all: Record<string, string>) => void) => {
    saving.value = true;
    router.post('/configuration/existing-tenants', { rows } as never, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            pushToast(trans('Existing tenants saved'), trans(':count subscription(s) entered', { count: String(rows.length) }), 'emerald');
            onDone();
            void reload();
        },
        onError: (e) => {
            onErrors(errorsByRow(e as Record<string, string>), e as Record<string, string>);
            pushToast(trans('Nothing was saved'), trans('Correct the highlighted fields and try again.'), 'amber');
        },
        onFinish: () => (saving.value = false),
    });
};

const adding = ref(false);
const tenantMode = ref<'new' | 'existing'>('new');
const form = reactive<ExistingRow>(emptyRow());
const formErrors = ref<Record<string, string>>({});
const startAdding = () => {
    const shop = data.value?.freeShops[0];
    // The tenant is put in a shop that is already in the app and has nobody in it.
    if (!shop) {
        pushToast(trans('No free shop'), trans('Every shop has a tenant, or no shop exists yet. Add the shop on the Shops page first.'), 'amber');
        return;
    }
    Object.assign(form, emptyRow(), { debtDueDate: TODAY, shopCode: shop?.code ?? '', monthlyRent: String(shop?.monthlyRent ?? '') });
    tenantMode.value = 'new';
    formErrors.value = {};
    adding.value = true;
};
const pickShop = () => {
    const shop = data.value?.freeShops.find((s) => s.code === form.shopCode);
    if (shop) form.monthlyRent = String(shop.monthlyRent);
};
const submitForm = () => {
    const row: ExistingRow = { ...form };
    if (tenantMode.value === 'existing') row.businessName = row.contactName = row.phone = row.email = '';
    else delete row.tenantId;
    save([row], () => (adding.value = false), (byRow, all) => (formErrors.value = byRow[0] ?? { shopCode: Object.values(all)[0] ?? '' }));
};

// ---- Edit or delete one tenant
const { canDelete, deleting, remove } = useRecordDelete();
const editing = ref<Entered | null>(null);
const editForm = reactive({ contactName: '', businessName: '', phone: '', email: '', language: 'fr' as 'fr' | 'en' });
const editErrors = ref<Record<string, string>>({});
const editSaving = ref(false);
const openEdit = (e: Entered) => {
    Object.assign(editForm, { contactName: e.contactName, businessName: e.businessName, phone: e.phone, email: e.email, language: e.language });
    editErrors.value = {};
    adding.value = false;
    editing.value = e;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};
const saveEdit = () => {
    const e = editing.value;
    if (!e || editSaving.value) return;
    editSaving.value = true;
    router.patch(`/tenants/${e.tenantId}`, { ...editForm, businessName: editForm.businessName.trim(), email: editForm.email.trim() || null, category: e.category || 'Retail' } as never, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            pushToast(trans(':a updated', { a: editForm.contactName }), trans('Tenant details saved'), 'emerald');
            editing.value = null;
            void reload();
        },
        onError: (err) => {
            editErrors.value = err;
            pushToast(trans('Could not save'), Object.values(err)[0] ?? trans('Check the highlighted fields'), 'amber');
        },
        onFinish: () => (editSaving.value = false),
    });
};
const deleteTenant = (e: Entered) => remove('tenant', [e.tenantId], e.contactName, () => void reload());

// ---- Spreadsheet (CSV)
const fileInput = ref<HTMLInputElement | null>(null);
const imported = ref<ExistingRow[]>([]);
const importErrors = ref<Record<number, Record<string, string>>>({});
const readFile = async (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    (event.target as HTMLInputElement).value = '';
    if (!file) return;
    let rows: ExistingRow[];
    try {
        rows = await readSpreadsheet(file);
    } catch (e) {
        pushToast(trans('This file could not be read'), (e as Error).message === 'unsupported' ? trans('Use the Excel template (.xlsx) or a CSV file.') : trans('Save it in Excel as .xlsx and try again.'), 'amber');
        return;
    }
    if (!rows.length) {
        pushToast(trans('No rows found'), trans('Use the template: one row per shop under the column titles.'), 'amber');
        return;
    }
    imported.value = rows;
    importErrors.value = {};
};
const submitImport = () => save(imported.value, () => (imported.value = []), (byRow) => (importErrors.value = byRow));

const card = 'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const field = 'h-12 w-full rounded-xl bg-[#f0f0f2] px-3.5 text-[16px] outline-none focus:ring-2 focus:ring-[#0071e3]/30';
const label = 'mb-1 block text-[12.5px] font-medium text-[#737373]';
</script>

<template>
    <MPage :title="$t('Existing tenants')">
        <template #trailing>
            <a class="grid size-10 place-items-center rounded-full active:bg-black/10" :href="TEMPLATE_URL" :aria-label="$t('Template')">
                <Download :size="22" :stroke-width="2.1" />
            </a>
            <button class="grid size-10 place-items-center rounded-full active:bg-black/10" :aria-label="$t('Import spreadsheet')" @click="fileInput?.click()">
                <Upload :size="22" :stroke-width="2.1" />
            </button>
        </template>
        <input ref="fileInput" type="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="hidden" @change="readFile" />

        <div class="space-y-4 px-4 pb-6">
            <div :class="card" class="p-4">
                <p class="text-[12.5px] text-[#737373]">{{ $t('Opening balances still owed') }}</p>
                <p class="text-[24px] font-bold tabular-nums" :class="owed ? 'text-[#ef4444]' : 'text-[#16a34a]'">{{ formatFCFA(owed) }}</p>
                <p class="mt-1 text-[12.5px] text-[#737373]">{{ $t('Tenants from before Iponi Immo, and what they still owe.') }}</p>
                <div class="mt-3 flex gap-2">
                    <button class="m-ripple flex h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white disabled:opacity-40" @click="startAdding">
                        <Plus :size="17" />{{ $t('Add') }}
                    </button>
                    <button v-if="unsent.length" class="m-ripple flex h-11 flex-1 items-center justify-center gap-1.5 rounded-xl border border-black/10 text-[14px] font-medium" :disabled="sending" @click="sendSignIn(unsent)">
                        <MessageSquareText :size="16" />{{ $t('Send sign-in (:n)', { n: String(unsent.length) }) }}
                    </button>
                </div>
            </div>

            <!-- Spreadsheet preview -->
            <div v-if="imported.length" :class="card" class="space-y-3 p-4">
                <div class="flex items-center justify-between">
                    <p class="text-[15px] font-semibold">{{ $t(':count row(s) read', { count: String(imported.length) }) }}</p>
                    <button class="grid size-8 place-items-center rounded-full active:bg-black/10" :aria-label="$t('Cancel')" @click="imported = []"><X :size="18" /></button>
                </div>
                <p class="text-[12.5px] text-[#737373]">{{ $t('Nothing is saved until you confirm; if one row is wrong, nothing is saved.') }}</p>
                <div v-for="(r, i) in imported" :key="i" class="rounded-xl p-3" :class="importErrors[i] ? 'bg-[#fef2f2]' : 'bg-[#f5f5f7]'">
                    <p class="text-[14px] font-medium">{{ r.shopCode || '?' }} · {{ r.contactName || r.phone || '?' }}</p>
                    <p class="text-[12.5px] text-[#737373]">{{ $t('Paid up to') }} {{ r.paidUpTo || '?' }} · {{ $t('Old debt') }} {{ r.oldDebt || 0 }}</p>
                    <p v-for="(m, k) in importErrors[i]" :key="k" class="text-[12.5px] text-[#ef4444]">{{ $tr(m) }}</p>
                </div>
                <button class="m-ripple h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white disabled:opacity-40" :disabled="saving" @click="submitImport">
                    {{ $t('Save all :count', { count: String(imported.length) }) }}
                </button>
            </div>

            <!-- One tenant -->
            <form v-if="adding" :class="card" class="space-y-3 p-4" @submit.prevent="submitForm">
                <div class="flex items-center justify-between">
                    <p class="text-[15px] font-semibold">{{ $t('Add existing tenant') }}</p>
                    <button type="button" class="grid size-8 place-items-center rounded-full active:bg-black/10" :aria-label="$t('Cancel')" @click="adding = false"><X :size="18" /></button>
                </div>
                <div>
                    <label :class="label">{{ $t('Shop') }}</label>
                    <select v-model="form.shopCode" :class="field" required @change="pickShop">
                        <option v-for="s in data?.freeShops" :key="s.code" :value="s.code">{{ s.code }}{{ s.zone ? ` · ${s.zone}` : '' }}</option>
                    </select>
                    <p v-if="formErrors.shopCode" class="mt-1 text-[12.5px] text-[#ef4444]">{{ formErrors.shopCode }}</p>
                </div>
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-[#f0f0f2] p-1 text-[13px] font-medium">
                    <button type="button" class="h-9 rounded-lg" :class="tenantMode === 'new' ? 'bg-white shadow-sm' : 'text-[#737373]'" @click="tenantMode = 'new'">{{ $t('Not in the app yet') }}</button>
                    <button type="button" class="h-9 rounded-lg" :class="tenantMode === 'existing' ? 'bg-white shadow-sm' : 'text-[#737373]'" @click="tenantMode = 'existing'">{{ $t('Already in the app') }}</button>
                </div>
                <div v-if="tenantMode === 'existing'">
                    <label :class="label">{{ $t('Tenant') }}</label>
                    <select v-model="form.tenantId" :class="field" required>
                        <option value="" disabled>{{ $t('Choose a tenant') }}</option>
                        <option v-for="t in data?.tenantChoices" :key="t.id" :value="t.id">{{ t.contactName }} · {{ t.phone }}</option>
                    </select>
                </div>
                <template v-else>
                    <div>
                        <label :class="label">{{ $t('Tenant name') }}</label>
                        <input v-model="form.contactName" :class="field" required />
                        <p v-if="formErrors.contactName" class="mt-1 text-[12.5px] text-[#ef4444]">{{ formErrors.contactName }}</p>
                    </div>
                    <div>
                        <label :class="label">{{ $t('Company (optional)') }}</label>
                        <input v-model="form.businessName" :class="field" />
                    </div>
                    <div>
                        <label :class="label">{{ $t('Phone') }}</label>
                        <input v-model="form.phone" :class="field" inputmode="tel" placeholder="6XX XX XX XX" required />
                        <p v-if="formErrors.phone" class="mt-1 text-[12.5px] text-[#ef4444]">{{ formErrors.phone }}</p>
                    </div>
                </template>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label :class="label">{{ $t('Monthly rent') }}</label>
                        <input v-model="form.monthlyRent" type="number" inputmode="numeric" min="1" :class="field" required />
                    </div>
                    <div>
                        <label :class="label">{{ $t('Billing cycle') }}</label>
                        <select v-model="form.billingCycle" :class="field">
                            <option value="Monthly">{{ $t('Monthly') }}</option>
                            <option value="Quarterly">{{ $t('Quarterly') }}</option>
                            <option value="Yearly">{{ $t('Yearly') }}</option>
                        </select>
                    </div>
                    <div>
                        <label :class="label">{{ $t('Real start date') }}</label>
                        <input v-model="form.startDate" type="date" :max="TODAY" :class="field" required />
                        <p v-if="formErrors.startDate" class="mt-1 text-[12.5px] text-[#ef4444]">{{ formErrors.startDate }}</p>
                    </div>
                    <div>
                        <label :class="label">{{ $t('Paid up to') }}</label>
                        <input v-model="form.paidUpTo" type="month" :class="field" required />
                        <p v-if="formErrors.paidUpTo" class="mt-1 text-[12.5px] text-[#ef4444]">{{ formErrors.paidUpTo }}</p>
                    </div>
                    <div>
                        <label :class="label">{{ $t('Old debt') }}</label>
                        <input v-model="form.oldDebt" type="number" inputmode="numeric" min="0" :class="field" />
                    </div>
                    <div>
                        <label :class="label">{{ $t('Debt due date') }}</label>
                        <input v-model="form.debtDueDate" type="date" :class="field" />
                    </div>
                    <div class="col-span-2">
                        <label :class="label">{{ $t('Caution already held') }}</label>
                        <input v-model="form.caution" type="number" inputmode="numeric" min="0" :class="field" />
                    </div>
                </div>
                <p class="text-[12.5px] text-[#737373]">{{ $t('The app bills from the month after "paid up to". Months before it are never billed.') }} {{ $t('Paid in advance? Choose the last month already paid, even a future one: the app bills nothing until then.') }}</p>
                <button type="submit" class="m-ripple h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white disabled:opacity-40" :disabled="saving">
                    {{ $t('Save existing tenant') }}
                </button>
            </form>

            <form v-if="editing" :class="card" class="space-y-3 p-4" @submit.prevent="saveEdit">
                <div class="flex items-center justify-between">
                    <p class="text-[16px] font-semibold">{{ $t('Edit tenant') }} · {{ editing.shopCode }}</p>
                    <button type="button" class="grid size-8 place-items-center rounded-full active:bg-black/10" :aria-label="$t('Cancel')" @click="editing = null"><X :size="18" /></button>
                </div>
                <div>
                    <label :class="label">{{ $t('Tenant name') }}</label>
                    <input v-model="editForm.contactName" :class="field" required />
                    <p v-if="editErrors.contactName" class="mt-1 text-[12.5px] text-[#ef4444]">{{ editErrors.contactName }}</p>
                </div>
                <div>
                    <label :class="label">{{ $t('Company (optional)') }}</label>
                    <input v-model="editForm.businessName" :class="field" />
                </div>
                <div>
                    <label :class="label">{{ $t('Phone') }}</label>
                    <input v-model="editForm.phone" :class="field" inputmode="tel" required />
                    <p v-if="editErrors.phone" class="mt-1 text-[12.5px] text-[#ef4444]">{{ editErrors.phone }}</p>
                </div>
                <div>
                    <label :class="label">{{ $t('Email (optional)') }}</label>
                    <input v-model="editForm.email" type="email" :class="field" />
                    <p v-if="editErrors.email" class="mt-1 text-[12.5px] text-[#ef4444]">{{ editErrors.email }}</p>
                </div>
                <div>
                    <label :class="label">{{ $t('Language') }}</label>
                    <select v-model="editForm.language" :class="field">
                        <option value="fr">Français</option>
                        <option value="en">English</option>
                    </select>
                </div>
                <button type="submit" class="flex h-12 w-full items-center justify-center rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white disabled:opacity-60" :disabled="editSaving">
                    {{ $t('Save changes') }}
                </button>
            </form>

            <p v-if="loading && !data" class="py-10 text-center text-[#737373]">{{ $t('Loading…') }}</p>
            <p v-else-if="error" class="py-10 text-center text-[#ef4444]">{{ error }}</p>
            <div v-else :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="e in entered" :key="e.id" class="px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-[15px] font-medium">{{ e.shopCode }} · {{ e.contactName }}</p>
                            <p class="text-[12.5px] text-[#737373]">{{ formatFCFA(e.monthlyRent) }} · {{ $t('Paid up to') }} {{ formatDate(e.paidUpTo) }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-[15px] font-bold tabular-nums" :class="e.opening && e.opening.due > e.opening.paid ? 'text-[#ef4444]' : 'text-[#16a34a]'">
                                {{ e.opening ? formatFCFA(Math.max(0, e.opening.due - e.opening.paid)) : $t('No debt') }}
                            </p>
                            <p v-if="e.signInSentAt" class="text-[12px] text-[#16a34a]">{{ $t('Sign-in sent') }}</p>
                            <button v-else class="text-[12.5px] font-medium text-[#0071e3]" :disabled="sending" @click="sendSignIn([e.tenantId])">{{ $t('Send sign-in') }}</button>
                        </div>
                    </div>
                    <div class="mt-2 flex gap-4 text-[13px] font-medium">
                        <button type="button" class="text-[#0071e3]" @click="openEdit(e)">{{ $t('Edit') }}</button>
                        <button v-if="canDelete" type="button" class="text-[#ef4444] disabled:opacity-50" :disabled="deleting" @click="deleteTenant(e)">{{ $t('Delete') }}</button>
                    </div>
                </div>
                <p v-if="!entered.length" class="px-4 py-10 text-center text-[#737373]">{{ $t('No existing tenant entered yet.') }}</p>
            </div>
        </div>
    </MPage>
</template>
