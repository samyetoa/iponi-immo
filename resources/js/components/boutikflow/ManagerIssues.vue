<script setup lang="ts">
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import {
    AlignLeft,
    ArrowRight,
    Camera,
    CircleDot,
    ChevronDown,
    Download,
    ImagePlus,
    Pencil,
    Plus,
    Search,
    Store,
    Tag,
    TriangleAlert,
    UserRound,
    X,
    Flag,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import IssueDetail from './IssueDetail.vue';
import SlideOver from './SlideOver.vue';
import PhotoLightbox from './PhotoLightbox.vue';
import { actingUser } from './access';
import PaginationComponent from './PaginationComponent.vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    formatDate,
    inputCls,
    labelCls,
} from './shared';
import {
    CATEGORIES,
    addReport,
    reports,
    saveIssue,
    type Category,
    type ReportStatus,
    type Severity,
} from './shopLogs';
import StatStrip from './StatStrip.vue';
import { useBoutikFlowStore } from './useBoutikFlowStore';
import { users } from './usersData';
import { zones } from './zonesData';

const { state, getTenantById, pushToast } = useBoutikFlowStore();
const detailId = ref<string | null>(null);
const openDetail = (id: string) => {
    selected.value = new Set();
    detailId.value = id;
};

// Issues of the shops the acting user can see (sample issues are created once per shop).
const shopOf = (id: string) => state.shops.find((s) => s.id === id);
const userName = (id: string) => users.find((u) => u.id === id)?.name ?? '—';
/** The zone manager responsible for a shop's zone. */
const managerOf = (shopId: string) => {
    const z = zones.find((x) => x.id === shopOf(shopId)?.complexId);
    return users.find((u) => u.id === z?.managerId) ?? null;
};
const all = computed(() =>
    reports
        .filter((r) => shopOf(r.shopId))
        .sort((a, b) => b.at.localeCompare(a.at)),
);
type Issue = (typeof reports)[number];

const STATUSES: ReportStatus[] = ['Open', 'In progress', 'Resolved'];
const SEVERITIES: Severity[] = ['Low', 'Medium', 'High'];
const SEV: Record<Severity, string> = {
    Low: 'bg-slate-100 text-slate-600',
    Medium: 'bg-amber-50 text-amber-800',
    High: 'bg-rose-50 text-rose-700',
};
const DOT: Record<ReportStatus, string> = {
    Open: 'bg-rose-500',
    'In progress': 'bg-[#FF9500]',
    Resolved: 'bg-emerald-500',
};

const TABS = ['All', ...STATUSES] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const shopF = ref('');
const catF = ref('');
const sevF = ref('');
const activeFilterCount = computed(
    () => [shopF.value, catF.value, sevF.value].filter(Boolean).length,
);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return all.value.filter((r) => {
        const shop = shopOf(r.shopId)!;
        return (
            (tab.value === 'All' || r.status === tab.value) &&
            (!shopF.value || r.shopId === shopF.value) &&
            (!catF.value || r.category === catF.value) &&
            (!sevF.value || r.severity === sevF.value) &&
            (!s ||
                `${r.title} ${r.detail} ${shop.code} ${shop.complexName} ${userName(r.reportedBy)}`
                    .toLowerCase()
                    .includes(s))
        );
    });
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q, shopF, catF, sevF], () => {
    page.value = 1;
    expanded.value = new Set();
});
const tabCount = (t: Tab) =>
    t === 'All'
        ? all.value.length
        : all.value.filter((r) => r.status === t).length;

const highOpen = computed(
    () =>
        all.value.filter(
            (r) => r.severity === 'High' && r.status !== 'Resolved',
        ).length,
);
const shopsAffected = computed(
    () =>
        new Set(
            all.value
                .filter((r) => r.status !== 'Resolved')
                .map((r) => r.shopId),
        ).size,
);

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((r) => r.id));
const isAll = computed(
    () =>
        allIds.value.length > 0 &&
        allIds.value.every((i) => selected.value.has(i)),
);
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allIds.value);
};
const selectedIssues = computed(() =>
    all.value.filter((r) => selected.value.has(r.id)),
);

const setStatus = (id: string, st: ReportStatus) => {
    const x = reports.find((r) => r.id === id);
    if (x) {
        x.status = st;
        x.resolvedAt = st === 'Resolved' ? TODAY : undefined;
        saveIssue(id, { status: st }, (m) => pushToast(m, undefined, 'amber'));
    }
};
const bulkStatus = (st: ReportStatus) => {
    const ids = [...selected.value];
    ids.forEach((id) => setStatus(id, st));
    pushToast(
        `${ids.length} issue${ids.length > 1 ? 's' : ''} marked ${st.toLowerCase()}`,
        undefined,
        'emerald',
    );
    selected.value = new Set();
};

const exportCsv = (only = false) => {
    const src = only === true ? selectedIssues.value : filtered.value;
    const csv = [
        [
            'Reported',
            'Shop',
            'Zone',
            'Issue',
            'Category',
            'Severity',
            'Status',
            'Reported by',
            'Resolved',
        ],
        ...src.map((r) => [
            r.at,
            shopOf(r.shopId)?.code,
            shopOf(r.shopId)?.complexName,
            r.title,
            r.category,
            r.severity,
            r.status,
            userName(r.reportedBy),
            r.resolvedAt ?? '',
        ]),
    ]
        .map((r) => r.map((c) => `"${c ?? ''}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-issues.csv';
    a.click();
    pushToast('Issues exported', 'boutikflow-issues.csv', 'indigo');
};

// ── Record / edit ──
const modal = ref(false);
const editingId = ref<string | null>(null);
const blank = () => ({
    shopId: state.shops[0]?.id ?? '',
    title: '',
    detail: '',
    category: 'Plumbing' as Category,
    severity: 'Medium' as Severity,
    status: 'Open' as ReportStatus,
    photos: [] as string[],
});
const form = reactive(blank());
const openNew = () => {
    if (!state.shops.length) {
        pushToast(
            'No shops yet',
            'Add a shop before recording an issue',
            'amber',
        );
        return;
    }
    editingId.value = null;
    Object.assign(form, blank());
    modal.value = true;
};
const openEdit = (r: Issue) => {
    editingId.value = r.id;
    Object.assign(form, {
        shopId: r.shopId,
        title: r.title,
        detail: r.detail,
        category: r.category,
        severity: r.severity,
        status: r.status,
        photos: [...(r.photos ?? [])],
    });
    modal.value = true;
};
const submit = () => {
    if (!form.shopId || !form.title.trim()) return;
    if (editingId.value) {
        const x = reports.find((r) => r.id === editingId.value);
        if (x) {
            Object.assign(x, {
                shopId: form.shopId,
                title: form.title.trim(),
                detail: form.detail.trim(),
                category: form.category,
                severity: form.severity,
                photos: [...form.photos],
            });
            saveIssue(
                x.id,
                {
                    title: x.title,
                    detail: x.detail,
                    category: x.category,
                    severity: x.severity,
                    photos: x.photos,
                },
                (m) => pushToast(m, undefined, 'amber'),
            );
            if (form.status !== x.status) setStatus(x.id, form.status);
        }
        pushToast(
            'Issue updated',
            `${shopOf(form.shopId)?.code} · ${form.title.trim()}`,
            'emerald',
        );
    } else {
        addReport(
            {
                shopId: form.shopId,
                title: form.title.trim(),
                detail: form.detail.trim(),
                category: form.category,
                severity: form.severity,
                photos: [...form.photos],
                reportedBy: actingUser.value.id,
            },
            (m) => pushToast(m, undefined, 'amber'),
        );
        pushToast(
            'Issue recorded',
            `${shopOf(form.shopId)?.code} · ${form.title.trim()}`,
            'emerald',
        );
        tab.value = 'All';
    }
    modal.value = false;
};
// ── Photo evidence ──
const MAX_PHOTOS = 6;
/** Shrink a photo to at most 1280px (JPEG) so several fit in memory. */
const compress = (file: File) =>
    new Promise<string>((resolve, reject) => {
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
            const k = Math.min(1, 1280 / Math.max(img.width, img.height));
            const c = document.createElement('canvas');
            c.width = Math.round(img.width * k);
            c.height = Math.round(img.height * k);
            c.getContext('2d')!.drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            resolve(c.toDataURL('image/jpeg', 0.8));
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('not an image'));
        };
        img.src = url;
    });
const addPhotos = async (e: Event) => {
    const input = e.target as HTMLInputElement;
    const files = [...(input.files ?? [])]
        .filter((f) => f.type.startsWith('image/'))
        .slice(0, MAX_PHOTOS - form.photos.length);
    for (const f of files) {
        try {
            form.photos.push(await compress(f));
        } catch {
            pushToast('Could not read a photo', f.name, 'amber');
        }
    }
    input.value = '';
};
const lightbox = ref<{ list: string[]; i: number } | null>(null);
const openPhoto = (list: string[], i: number) => {
    lightbox.value = { list, i };
};

const daysOpen = (r: Issue) =>
    Math.max(
        0,
        Math.round(
            (Date.parse(r.resolvedAt ?? TODAY) - Date.parse(r.at)) / 86400000,
        ),
    );
</script>

<template>
    <IssueDetail
        v-if="detailId"
        :key="detailId"
        :issue-id="detailId"
        @back="detailId = null"
        @edit="
            (id) => {
                const r = reports.find((x) => x.id === id);
                if (r) openEdit(r);
            }
        "
    />
    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Configuration') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Shop issues') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(
                            'Record problems found in shops. Each shop keeps its own issue log.',
                        )
                    }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="exportCsv()"
                >
                    <Download class="h-4 w-4" />{{ $t('Export') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openNew"
                >
                    <Plus class="h-4 w-4" />{{ $t('Record an issue') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Open issues',
                value: tabCount('Open') + tabCount('In progress'),
                note: `${shopsAffected} shops affected`,
            }"
            :items="[
                {
                    label: 'High severity open',
                    value: highOpen,
                    tone: highOpen ? 'text-rose-600' : undefined,
                },
                {
                    label: 'In progress',
                    value: tabCount('In progress'),
                    tone: 'text-amber-600',
                    onClick: () => (tab = 'In progress'),
                },
                {
                    label: 'Resolved',
                    value: tabCount('Resolved'),
                    tone: 'text-emerald-600',
                    onClick: () => (tab = 'Resolved'),
                },
                { label: 'Logged in total', value: all.length },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Issue log') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Click a row to expand it and update its status.') }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('Issue, shop, reporter…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="
                        tab === t
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="tab = t"
                >
                    {{ $t(t)
                    }}<span
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{ tabCount(t) }}</span
                    >
                    <span
                        v-if="tab === t"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
                <button
                    type="button"
                    class="ml-auto flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
                    :class="
                        showFilters
                            ? 'text-bf-accent'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="showFilters = !showFilters"
                >
                    Sort &amp; filter
                    <span
                        v-if="activeFilterCount"
                        class="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bf-accent px-1 text-[10.5px] font-semibold text-white"
                        >{{ activeFilterCount }}</span
                    >
                    <ChevronDown
                        class="h-4 w-4 transition-transform duration-300"
                        :class="showFilters ? 'rotate-180' : ''"
                    />
                </button>
            </div>
            <Transition name="bf-fade">
                <div
                    v-if="showFilters"
                    class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                >
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-4">
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Shop') }}</label><select
                                v-model="shopF"
                                :class="inputCls"
                            >
                                <option value="">{{ $t('All shops') }}</option>
                                <option
                                    v-for="s in state.shops"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.code }}
                                </option>
                            </select>
                        </div>
                        <div class="w-48">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Category') }}</label><select
                                v-model="catF"
                                :class="inputCls"
                            >
                                <option value="">
                                    {{ $t('All categories') }}
                                </option>
                                <option
                                    v-for="c in CATEGORIES"
                                    :key="c"
                                    :value="c"
                                >
                                    {{ c }}
                                </option>
                            </select>
                        </div>
                        <div class="w-40">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Severity') }}</label><select
                                v-model="sevF"
                                :class="inputCls"
                            >
                                <option value="">{{ $t('Any') }}</option>
                                <option
                                    v-for="s in SEVERITIES"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ s }}
                                </option>
                            </select>
                        </div>
                        <button
                            v-if="activeFilterCount || q || tab !== 'All'"
                            type="button"
                            class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                            @click="
                                shopF = catF = sevF = '';
                                q = '';
                                tab = 'All';
                            "
                        >
                            {{ $t('Reset filters') }}
                        </button>
                    </div>
                </div>
            </Transition>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="w-12 p-3.5 pl-6">
                                <input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="isAll"
                                    :indeterminate="selected.size > 0 && !isAll"
                                    :disabled="!filtered.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Issue') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">
                                {{ $t('Zone manager') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Severity') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Reported by') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-24 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="r in rows" :key="r.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(r.id)
                                        ? 'bg-slate-50'
                                        : selected.has(r.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(r.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(r.id)"
                                        :aria-label="`Select ${r.title}`"
                                        @change="toggleSel(r.id)"
                                    />
                                </td>
                                <td class="max-w-sm p-3.5">
                                    <p class="font-medium text-slate-900">
                                        {{ r.title }}
                                    </p>
                                    <p
                                        class="mt-0.5 flex items-center gap-2 text-xs text-slate-400"
                                    >
                                        {{ r.category
                                        }}<span
                                            v-if="r.photos?.length"
                                            class="inline-flex items-center gap-1 text-slate-500"
                                            ><Camera class="h-3.5 w-3.5" />{{
                                                r.photos.length
                                            }}</span
                                        >
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded bg-slate-100 px-1.5 text-xs font-semibold text-slate-600 tabular-nums"
                                        >{{ shopOf(r.shopId)?.code }}</span
                                    >
                                    <p class="mt-0.5 text-xs text-slate-400">
                                        {{ shopOf(r.shopId)?.complexName }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <div
                                        v-if="managerOf(r.shopId)"
                                        class="flex items-center gap-2.5"
                                    >
                                        <AvatarInitialsComponent
                                            :name="managerOf(r.shopId)!.name"
                                            size="sm"
                                            variant="solid"
                                        /><span class="text-slate-700">{{
                                            managerOf(r.shopId)!.name
                                        }}</span>
                                    </div>
                                    <span v-else class="text-slate-300">—</span>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="SEV[r.severity]"
                                        >{{ $t(r.severity) }}</span
                                    >
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="userName(r.reportedBy)"
                                            size="sm"
                                            variant="soft"
                                        />
                                        <div>
                                            <p class="text-slate-700">
                                                {{ userName(r.reportedBy) }}
                                            </p>
                                            <p
                                                class="text-xs text-slate-400 tabular-nums"
                                            >
                                                {{ formatDate(r.at) }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                                        ><i
                                            class="h-2 w-2 rounded-full"
                                            :class="DOT[r.status]"
                                        />{{ $t(r.status) }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6" @click.stop>
                                    <div
                                        class="flex items-center justify-end gap-1"
                                    >
                                        <button
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                            :title="$t('Edit issue')"
                                            :aria-label="`Edit ${r.title}`"
                                            @click="openEdit(r)"
                                        >
                                            <Pencil class="h-4 w-4" /></button
                                        ><button
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                            :title="$t('Open details')"
                                            :aria-label="`Open ${r.title}`"
                                            @click="openDetail(r.id)"
                                        >
                                            <ArrowRight class="h-4 w-4" />
                                        </button>
                                        <RowDeleteButton type="issue" :id="r.id" :name="r.title" />
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(r.id)">
                                    <td
                                        colspan="8"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <div class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    r.title
                                                                }}</span
                                                            >
                                                            ·
                                                            {{
                                                                $t('Shop :a', {
                                                                    a: String(
                                                                        shopOf(
                                                                            r.shopId,
                                                                        )?.code,
                                                                    ),
                                                                })
                                                            }}
                                                        </p>
                                                        <div
                                                            class="flex rounded-xl bg-white p-0.5 ring-1 ring-slate-200"
                                                        >
                                                            <button
                                                                v-for="s in STATUSES"
                                                                :key="s"
                                                                class="h-7 rounded-[10px] px-3 text-[12px] font-medium transition"
                                                                :class="
                                                                    r.status ===
                                                                    s
                                                                        ? 'bg-bf-accent text-white'
                                                                        : 'text-slate-600 hover:bg-slate-100'
                                                                "
                                                                @click.stop="
                                                                    setStatus(
                                                                        r.id,
                                                                        s,
                                                                    )
                                                                "
                                                            >
                                                                {{ $t(s) }}
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div
                                                        class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4"
                                                    >
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t('Issue')
                                                                }}
                                                            </p>
                                                            <p
                                                                class="text-[12.5px] leading-relaxed text-slate-600"
                                                            >
                                                                {{
                                                                    r.detail ||
                                                                    $t(
                                                                        'No details were added.',
                                                                    )
                                                                }}
                                                            </p>
                                                            <p
                                                                class="mt-3 flex flex-wrap gap-1.5"
                                                            >
                                                                <span
                                                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600"
                                                                    >{{
                                                                        r.category
                                                                    }}</span><span
                                                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                                                    :class="
                                                                        SEV[
                                                                            r
                                                                                .severity
                                                                        ]
                                                                    "
                                                                    >{{
                                                                        $t(
                                                                            r.severity,
                                                                        )
                                                                    }}</span
                                                                >
                                                            </p>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{ $t('Shop') }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Shop',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            shopOf(
                                                                                r.shopId,
                                                                            )
                                                                                ?.code
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Zone',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            shopOf(
                                                                                r.shopId,
                                                                            )
                                                                                ?.complexName
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Zone manager',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="truncate font-medium"
                                                                    >
                                                                        {{
                                                                            managerOf(
                                                                                r.shopId,
                                                                            )
                                                                                ?.name ??
                                                                            '—'
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Floor',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            shopOf(
                                                                                r.shopId,
                                                                            )
                                                                                ?.floor
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Occupant',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="truncate font-medium"
                                                                    >
                                                                        {{
                                                                            getTenantById(
                                                                                shopOf(
                                                                                    r.shopId,
                                                                                )
                                                                                    ?.tenantId ??
                                                                                    null,
                                                                            )
                                                                                ?.businessName ??
                                                                            $t(
                                                                                'Vacant',
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <div
                                                                class="mb-3 flex items-center justify-between"
                                                            >
                                                                <p
                                                                    class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'Photo evidence',
                                                                        )
                                                                    }}
                                                                </p>
                                                                <span
                                                                    class="text-[11px] text-slate-400 tabular-nums"
                                                                    >{{
                                                                        r.photos
                                                                            ?.length ??
                                                                        0
                                                                    }}</span
                                                                >
                                                            </div>
                                                            <div
                                                                v-if="
                                                                    r.photos
                                                                        ?.length
                                                                "
                                                                class="grid grid-cols-3 gap-1.5"
                                                            >
                                                                <button
                                                                    v-for="(
                                                                        ph, n
                                                                    ) in r.photos"
                                                                    :key="n"
                                                                    type="button"
                                                                    class="aspect-square overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200 transition hover:ring-bf-accent"
                                                                    :aria-label="
                                                                        $t(
                                                                            'Open photo :a',
                                                                            {
                                                                                a: String(
                                                                                    n +
                                                                                        1,
                                                                                ),
                                                                            },
                                                                        )
                                                                    "
                                                                    @click.stop="
                                                                        openPhoto(
                                                                            r.photos!,
                                                                            n,
                                                                        )
                                                                    "
                                                                >
                                                                    <img
                                                                        :src="
                                                                            ph
                                                                        "
                                                                        alt=""
                                                                        class="h-full w-full object-cover"
                                                                    />
                                                                </button>
                                                            </div>
                                                            <p
                                                                v-else
                                                                class="text-[12.5px] text-slate-400"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'No photos attached. Edit the issue to add some.',
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                        <div
                                                            class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Timeline',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Reported',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-right font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatDate(
                                                                                r.at,
                                                                            )
                                                                        }}<span
                                                                            class="block text-[11px] font-normal text-slate-400"
                                                                            >{{
                                                                                userName(
                                                                                    r.reportedBy,
                                                                                )
                                                                            }}</span
                                                                        >
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            r.resolvedAt
                                                                                ? $t(
                                                                                      'Resolved',
                                                                                  )
                                                                                : $t(
                                                                                      'Open for',
                                                                                  )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r.resolvedAt
                                                                                ? formatDate(
                                                                                      r.resolvedAt,
                                                                                  )
                                                                                : $t(
                                                                                      ':a days',
                                                                                      {
                                                                                          a: String(
                                                                                              daysOpen(
                                                                                                  r,
                                                                                              ),
                                                                                          ),
                                                                                      },
                                                                                  )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    v-if="
                                                                        r.resolvedAt
                                                                    "
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Took',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                ':a days',
                                                                                {
                                                                                    a: String(
                                                                                        daysOpen(
                                                                                            r,
                                                                                        ),
                                                                                    ),
                                                                                },
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </Transition>
                        </template>
                        <tr v-if="!rows.length">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No issues match your filters.') }}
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
                @change-page="
                    page = $event;
                    expanded = new Set();
                "
            />
        </section>
    </div>

    <Teleport to="body">
        <Transition name="bf-fade">
            <div
                v-if="selected.size"
                class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
            >
                <div
                    class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                >
                    <p class="text-[13px] tabular-nums">
                        <b>{{ selected.size }}</b> {{ $t('selected') }}
                    </p>
                    <div class="h-5 w-px bg-white/15" />
                    <button
                        class="h-8 rounded-xl px-3 text-[12.5px] font-medium text-white/85 transition hover:bg-white/10"
                        @click="bulkStatus('In progress')"
                    >
                        {{ $t('Mark in progress') }}
                    </button>
                    <button
                        class="h-8 rounded-xl px-3 text-[12.5px] font-medium text-white/85 transition hover:bg-white/10"
                        @click="exportCsv(true)"
                    >
                        {{ $t('Export selected') }}
                    </button>
                    <button
                        class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                        @click="bulkStatus('Resolved')"
                    >
                        {{ $t('Mark resolved') }}
                    </button>
                    <BulkDeleteButton type="issue" :ids="selected" @done="selected = new Set()" />
                    <button
                        class="grid h-8 w-8 place-items-center rounded-xl text-white/60 transition hover:bg-white/10 hover:text-white"
                        :aria-label="$t('Clear selection')"
                        @click="selected = new Set()"
                    >
                        ✕
                    </button>
                </div>
            </div>
        </Transition>

        <PhotoLightbox
            v-if="lightbox"
            :list="lightbox.list"
            :start="lightbox.i"
            @close="lightbox = null"
        />

        <SlideOver
            :open="modal"
            :title="editingId ? $t('Edit issue') : $t('Record an issue')"
            @close="modal = false"
        >
            <form id="issue-form" class="space-y-5" @submit.prevent="submit">
                <section class="space-y-4">
                    <p
                        class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                    >
                        {{ $t('Issue') }}
                    </p>
                    <div>
                        <label :class="labelCls">{{ $t('Shop') }}</label>
                        <div class="relative">
                            <Store
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            /><select
                                v-model="form.shopId"
                                required
                                :class="inputCls"
                                class="!pl-9"
                            >
                                <option
                                    v-for="s in state.shops"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.code }} · {{ s.complexName }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label :class="labelCls">{{
                            $t('What is wrong?')
                        }}</label>
                        <div class="relative">
                            <TriangleAlert
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            /><input
                                v-model="form.title"
                                required
                                :placeholder="$t('Water leak under the sink')"
                                :class="inputCls"
                                class="!pl-9"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label :class="labelCls">{{
                                $t('Category')
                            }}</label>
                            <div class="relative">
                                <Tag
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="form.category"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option
                                        v-for="c in CATEGORIES"
                                        :key="c"
                                        :value="c"
                                    >
                                        {{ c }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Severity')
                            }}</label>
                            <div class="relative">
                                <Flag
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="form.severity"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option
                                        v-for="s in SEVERITIES"
                                        :key="s"
                                        :value="s"
                                    >
                                        {{ s }}
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div v-if="editingId">
                        <label :class="labelCls">{{ $t('Status') }}</label>
                        <div class="relative">
                            <CircleDot
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            /><select
                                v-model="form.status"
                                :class="inputCls"
                                class="!pl-9"
                            >
                                <option
                                    v-for="s in STATUSES"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ $t(s) }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Details') }}</label>
                        <div class="relative">
                            <AlignLeft
                                class="pointer-events-none absolute top-3 left-3 h-4 w-4 text-slate-400"
                            /><textarea
                                v-model="form.detail"
                                rows="3"
                                :class="inputCls"
                                class="!pl-9 resize-none"
                            />
                        </div>
                    </div>
                </section>
                <section class="space-y-3 border-t border-slate-200/70 pt-5">
                    <p
                        class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                    >
                        {{ $t('Photo evidence') }}
                        <span class="font-normal tracking-normal normal-case"
                            >· {{ form.photos.length }}/{{ MAX_PHOTOS }}</span
                        >
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <div
                            v-for="(ph, n) in form.photos"
                            :key="n"
                            class="group relative h-20 w-20 overflow-hidden rounded-xl ring-1 ring-slate-200"
                        >
                            <img
                                :src="ph"
                                alt=""
                                class="h-full w-full object-cover"
                            /><button
                                type="button"
                                class="absolute top-0.5 right-0.5 grid h-5 w-5 place-items-center rounded-xl bg-black/60 text-white opacity-0 transition group-hover:opacity-100"
                                :aria-label="$t('Remove photo')"
                                @click="form.photos.splice(n, 1)"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </div>
                        <label
                            v-if="form.photos.length < MAX_PHOTOS"
                            class="grid h-20 w-20 cursor-pointer place-items-center rounded-xl border border-dashed border-slate-300 text-slate-400 transition hover:border-bf-accent hover:text-bf-accent"
                            ><ImagePlus class="h-5 w-5" /><input
                                type="file"
                                accept="image/*"
                                multiple
                                class="sr-only"
                                @change="addPhotos"
                        /></label>
                    </div>
                </section>
                <div
                    class="space-y-1 rounded-xl bg-slate-50 p-3 text-[12px] text-slate-500"
                >
                    <p class="flex items-center gap-2">
                        <UserRound class="h-3.5 w-3.5 text-slate-400" />{{
                            $t('Zone manager in charge')
                        }}:
                        <span class="font-medium text-slate-700">{{
                            managerOf(form.shopId)?.name ?? '—'
                        }}</span>
                    </p>
                    <p v-if="!editingId" class="flex items-center gap-2">
                        <Pencil class="h-3.5 w-3.5 text-slate-400" />{{
                            $t('Reported by :a', { a: String(actingUser.name) })
                        }}
                    </p>
                </div>
            </form>
            <template #footer>
                <button
                    type="submit"
                    form="issue-form"
                    :class="btnPrimary"
                    class="w-full !rounded-xl"
                >
                    {{ editingId ? $t('Save changes') : $t('Record issue') }}
                </button>
            </template>
        </SlideOver>
    </Teleport>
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
