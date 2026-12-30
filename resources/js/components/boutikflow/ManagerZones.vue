<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    Building2,
    ChevronRight,
    Compass,
    ExternalLink,
    Home,
    Landmark,
    MapPin,
    LocateFixed,
    LoaderCircle,
    MapPinned,
    Pencil,
    Plus,
    Search,
    Store,
    UserRound,
    X,
} from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import {
    btnGhost,
    btnPrimary,
    card,
    inputCls,
    labelCls,
    shopStatusStyle,
} from './shared';
import SlideOver from './SlideOver.vue';
import StatStrip from './StatStrip.vue';
import ZoneMap from './ZoneMap.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';
import { users } from './usersData';
import { isAdmin, visibleZones } from './access';
import { logCollectorChange } from './shopLogs';
import { mapLink, zones as allZones, type Zone } from './zonesData';

const { state, openShopDrawer, pushToast } = useBoutikFlowStore();

const zones = visibleZones; // zone managers only see their own zones; admins see all
const q = ref('');
const selectedId = ref<string>(zones.value[0]?.id ?? '');

const managerOf = (z: Zone) => users.find((u) => u.id === z.managerId);
const shopsOf = (z: Zone) => state.shops.filter((s) => s.complexId === z.id);

const figures = (z: Zone) => {
    const shops = shopsOf(z);
    const occupied = shops.filter((s) => s.status !== 'available').length;
    const inv = state.invoices.filter((i) => i.complexId === z.id);
    const billed = inv.reduce((a, i) => a + i.amountDue, 0);
    const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
    return {
        shops: shops.length,
        occupied,
        occ: shops.length ? Math.round((occupied / shops.length) * 100) : 0,
        rentRoll: shops
            .filter((s) => s.status !== 'available')
            .reduce((a, s) => a + s.monthlyRent, 0),
        arrears: billed - paid,
        pct: billed ? Math.round((paid / billed) * 100) : 0,
    };
};

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return zones.value.filter(
        (z) =>
            !s ||
            `${z.name} ${z.town} ${z.location} ${z.address} ${managerOf(z)?.name ?? ''}`
                .toLowerCase()
                .includes(s),
    );
});
const selected = computed(
    () => zones.value.find((z) => z.id === selectedId.value) ?? null,
);
const sel = computed(() => (selected.value ? figures(selected.value) : null));

const totals = computed(() => {
    const all = zones.value.map(figures);
    return {
        shops: all.reduce((a, f) => a + f.shops, 0),
        arrears: all.reduce((a, f) => a + f.arrears, 0),
        towns: new Set(zones.value.map((z) => z.town)).size,
    };
});

// ── Add / edit ──
// Zone managers and administrators can run a zone (keep the current one so an edit never blanks the select)
const canManageZone = (u: (typeof users)[number]) =>
    u.active && (u.role === 'Property Manager' || u.role === 'Administrator');
const managers = computed(() =>
    users.filter((u) => canManageZone(u) || u.id === form.managerId),
);
const editingId = ref<string | null>(null);
const open = ref(false);
const blank = () => ({
    name: '',
    location: '',
    address: '',
    town: '',
    lat: '',
    lng: '',
    managerId:
        users.find((u) => u.active && u.role === 'Property Manager')?.id ??
        users.find(canManageZone)?.id ??
        '',
});
const form = reactive(blank());

const openAdd = () => {
    editingId.value = null;
    Object.assign(form, blank());
    open.value = true;
};
const openEdit = (z: Zone) => {
    editingId.value = z.id;
    Object.assign(form, {
        name: z.name,
        location: z.location,
        address: z.address,
        town: z.town,
        lat: z.lat === null ? '' : String(z.lat),
        lng: z.lng === null ? '' : String(z.lng),
        managerId: z.managerId,
    });
    open.value = true;
};
const latOk = computed(
    () =>
        form.lat === '' ||
        (!isNaN(Number(form.lat)) && Math.abs(Number(form.lat)) <= 90),
);
const lngOk = computed(
    () =>
        form.lng === '' ||
        (!isNaN(Number(form.lng)) && Math.abs(Number(form.lng)) <= 180),
);
const persistZone = (
    method: 'post' | 'patch',
    url: string,
    d: Record<string, unknown>,
) =>
    router[method](url, d as never, {
        preserveScroll: true,
        onError: (e) => {
            pushToast(
                'Could not save',
                Object.values(e)[0] ?? 'Something went wrong',
                'amber',
            );
            router.reload();
        },
    });
const locating = ref(false);
const useMyLocation = () => {
    if (!navigator.geolocation) {
        pushToast(
            'GPS unavailable',
            'This browser does not support geolocation.',
            'amber',
        );
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            form.lat = pos.coords.latitude.toFixed(6);
            form.lng = pos.coords.longitude.toFixed(6);
            locating.value = false;
        },
        (err) => {
            locating.value = false;
            pushToast(
                'Could not get location',
                err.code === 1
                    ? 'Location permission was denied.'
                    : 'Position unavailable, try again.',
                'amber',
            );
        },
        { enableHighAccuracy: true, timeout: 15000 },
    );
};
const removeZone = (z: Zone) => {
    if (shopsOf(z).length) {
        pushToast(
            'Cannot delete zone',
            'Move or delete its shops first.',
            'amber',
        );
        return;
    }
    if (!window.confirm(trans('Delete zone ":a"?', { a: String(z.name) }))) return;
    const i = allZones.findIndex((x) => x.id === z.id);
    if (i >= 0) allZones.splice(i, 1);
    selectedId.value = zones.value[0]?.id ?? '';
    router.delete(`/zones/${z.id}`, {
        preserveScroll: true,
        onError: (e) => {
            pushToast(
                'Could not delete',
                Object.values(e)[0] ?? 'Something went wrong',
                'amber',
            );
            router.reload();
        },
    });
    pushToast('Zone deleted', z.name, 'emerald');
};
const save = () => {
    if (!form.name.trim() || !latOk.value || !lngOk.value) return;
    const data = {
        name: form.name.trim(),
        location: form.location.trim(),
        address: form.address.trim(),
        town: form.town.trim(),
        // Coordinates are optional: left empty, the zone has no location.
        lat: form.lat.trim() === '' ? null : Number(form.lat),
        lng: form.lng.trim() === '' ? null : Number(form.lng),
        managerId: form.managerId,
    };
    if (editingId.value) {
        const prev = allZones.find((z) => z.id === editingId.value)!;
        if (prev.managerId !== data.managerId)
            logCollectorChange(prev.id, data.managerId); // keep the collector history
        Object.assign(prev, data);
        persistZone('patch', `/zones/${prev.id}`, data);
        pushToast('Zone updated', data.name, 'emerald');
    } else {
        const id = `zone-${Date.now()}`;
        allZones.push({ id, ...data });
        persistZone('post', '/zones', data);
        selectedId.value = id;
        pushToast('Zone added', data.name, 'emerald');
    }
    open.value = false;
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Locations') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Zones') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(
                            'Where your shops are, and who collects the rent there.',
                        )
                    }}
                </p>
            </div>
            <button
                v-if="isAdmin"
                :class="btnPrimary"
                class="!rounded-xl"
                @click="openAdd"
            >
                <Plus class="h-4 w-4" />{{ $t('Add zone') }}
            </button>
        </div>

        <StatStrip
            :lead="{ label: 'Zones', value: zones.length }"
            :items="[
                { label: 'Towns', value: totals.towns },
                { label: 'Shops across zones', value: totals.shops },
                {
                    label: 'Arrears across zones',
                    value: formatFCFA(totals.arrears),
                    tone: totals.arrears > 0 ? 'text-red-600' : undefined,
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('All zones') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Select a zone to see its map and shops.') }}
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
                    :placeholder="$t('Zone, town, manager…')"
                />
            </div>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]">
            <!-- Zone list (card-less, on the page canvas) -->
            <section>
                <ul
                    class="divide-y divide-slate-200/70 border-y border-slate-200/70"
                >
                    <li v-for="z in filtered" :key="z.id">
                        <button
                            class="group relative flex w-full items-start gap-3 py-3.5 pr-2 pl-3.5 text-left transition"
                            @click="selectedId = z.id"
                        >
                            <span
                                class="absolute top-3 bottom-3 left-0 w-0.5 rounded-full transition"
                                :class="
                                    selectedId === z.id
                                        ? 'bg-bf-accent'
                                        : 'bg-transparent group-hover:bg-slate-200'
                                "
                            />
                            <span
                                class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full transition"
                                :class="
                                    selectedId === z.id
                                        ? 'bg-bf-accent text-white'
                                        : 'bg-slate-100 text-slate-500'
                                "
                                ><MapPin class="h-4 w-4"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[14px] font-semibold"
                                    :class="
                                        selectedId === z.id
                                            ? 'text-bf-accent'
                                            : 'text-slate-900'
                                    "
                                    >{{ z.name }}</span
                                >
                                <span
                                    class="block truncate text-[12px] text-slate-500"
                                    >{{ z.town }} ·
                                    {{
                                        managerOf(z)?.name ?? $t('Unassigned')
                                    }}</span
                                >
                                <span class="mt-2 flex items-center gap-2.5">
                                    <span
                                        class="h-1.5 w-full max-w-[90px] overflow-hidden rounded-full bg-slate-200"
                                        ><span
                                            class="block h-full rounded-full bg-bf-accent"
                                            :style="{
                                                width: figures(z).occ + '%',
                                            }"
                                    /></span>
                                    <span class="text-[12px] text-slate-500"
                                        ><b
                                            class="font-semibold text-slate-800 tabular-nums"
                                            >{{ figures(z).occ }}%</b
                                        >
                                        {{
                                            $t('· :a shops', {
                                                a: String(figures(z).shops),
                                            })
                                        }}</span
                                    >
                                </span>
                            </span>
                            <ChevronRight
                                class="mt-2 h-4 w-4 shrink-0 text-slate-300 transition group-hover:text-slate-500"
                            />
                        </button>
                    </li>
                    <li
                        v-if="!filtered.length"
                        class="py-12 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('No zone matches your search.') }}
                    </li>
                </ul>
            </section>

            <!-- Selected zone (compact, in a white card) -->
            <section
                v-if="selected && sel"
                :class="card"
                class="min-w-0 space-y-5 p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3
                            class="truncate text-[17px] font-semibold tracking-tight text-slate-900"
                        >
                            {{ selected.name }}
                        </h3>
                        <p class="text-[12px] text-slate-500">
                            {{ selected.location }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <a
                            v-if="selected.lat !== null && selected.lng !== null"
                            :href="mapLink(selected.lat, selected.lng)"
                            target="_blank"
                            rel="noopener"
                            :class="btnGhost"
                            class="!h-8 !rounded-xl !px-3 !text-[12px]"
                            ><ExternalLink class="h-3.5 w-3.5" />{{
                                $t('Open map')
                            }}</a
                        >
                        <button
                            v-if="isAdmin"
                            :class="btnGhost"
                            class="!h-8 !rounded-xl !px-3 !text-[12px]"
                            @click="openEdit(selected)"
                        >
                            <Pencil class="h-3.5 w-3.5" />{{ $t('Edit') }}
                        </button>
                        <button
                            v-if="isAdmin"
                            :class="btnGhost"
                            class="!h-8 !rounded-xl !px-2.5 !text-red-600 hover:!bg-red-50"
                            :aria-label="$t('Delete zone')"
                            :title="$t('Delete zone')"
                            @click="removeZone(selected)"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <div
                    class="grid gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]"
                >
                    <div
                        class="h-72 overflow-hidden rounded-xl border border-slate-200"
                    >
                        <ZoneMap
                            :zones="zones"
                            :selected-id="selectedId"
                            @select="selectedId = $event"
                        />
                    </div>
                    <dl
                        class="grid grid-cols-2 content-start gap-x-5 gap-y-3 text-[12.5px]"
                    >
                        <div class="col-span-2">
                            <dt class="text-[11px] text-slate-500">
                                {{ $t('Address') }}
                            </dt>
                            <dd class="font-medium text-slate-800">
                                {{ selected.address }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-slate-500">
                                {{ $t('Town') }}
                            </dt>
                            <dd class="font-medium text-slate-800">
                                {{ selected.town }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-slate-500">
                                {{ $t('Coordinates') }}
                            </dt>
                            <dd class="font-medium text-slate-800 tabular-nums">
                                {{ selected.lat !== null && selected.lng !== null ? `${selected.lat.toFixed(4)}, ${selected.lng.toFixed(4)}` : $t('Not set') }}
                            </dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-[11px] text-slate-500">
                                {{ $t('Rent collection manager') }}
                            </dt>
                            <dd
                                class="mt-1 flex items-center gap-2 font-medium text-slate-800"
                            >
                                <template v-if="managerOf(selected)"
                                    ><AvatarInitialsComponent
                                        :name="managerOf(selected)!.name"
                                        size="sm"
                                    />{{ managerOf(selected)!.name }}</template
                                >
                                <span v-else class="text-slate-400">{{
                                    $t('Unassigned')
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </div>

                <div
                    class="grid grid-cols-2 gap-y-3 border-y border-slate-200/70 py-3.5 sm:grid-cols-4 sm:divide-x sm:divide-slate-200/70"
                >
                    <div class="sm:pr-4">
                        <p class="text-[11px] text-slate-500">
                            {{ $t('Shops') }}
                        </p>
                        <p class="text-[15px] font-semibold tabular-nums">
                            {{ sel.shops }}
                        </p>
                    </div>
                    <div class="sm:px-4">
                        <p class="text-[11px] text-slate-500">
                            {{ $t('Occupancy') }}
                        </p>
                        <p class="text-[15px] font-semibold tabular-nums">
                            {{ sel.occ }}%
                        </p>
                    </div>
                    <div class="sm:px-4">
                        <p class="text-[11px] text-slate-500">
                            {{ $t('Rent roll / mo') }}
                        </p>
                        <p class="text-[15px] font-semibold tabular-nums">
                            {{ formatFCFA(sel.rentRoll) }}
                        </p>
                    </div>
                    <div class="sm:pl-4">
                        <p class="text-[11px] text-slate-500">
                            {{ $t('Arrears') }}
                        </p>
                        <p
                            class="text-[15px] font-semibold tabular-nums"
                            :class="
                                sel.arrears > 0
                                    ? 'text-red-600'
                                    : 'text-emerald-600'
                            "
                        >
                            {{ formatFCFA(sel.arrears) }}
                        </p>
                    </div>
                </div>

                <div>
                    <p
                        class="mb-2 flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-slate-500 uppercase"
                    >
                        <Store class="h-3.5 w-3.5" />{{
                            $t('Shops in this zone')
                        }}
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="s in shopsOf(selected)"
                            :key="s.id"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2 py-0.5 text-[11.5px] font-semibold text-slate-700 tabular-nums transition hover:border-bf-accent hover:text-bf-accent"
                            @click="openShopDrawer(s.id)"
                        >
                            <i
                                class="h-1.5 w-1.5 rounded-full"
                                :class="shopStatusStyle[s.status].dot"
                            />{{ s.code }}
                        </button>
                        <p
                            v-if="!shopsOf(selected).length"
                            class="text-[12.5px] text-slate-400"
                        >
                            {{ $t('No shops in this zone yet.') }}
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <SlideOver
            :open="open"
            :title="editingId ? $t('Edit zone') : $t('Add zone')"
            :subtitle="
                $t('Where your shops are, and who collects the rent there.')
            "
            @close="open = false"
        >
            <form id="zone-form" class="space-y-4" @submit.prevent="save">
                <div>
                    <label :class="labelCls">{{ $t('Zone name') }}</label>
                    <div class="relative">
                        <Landmark
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model="form.name"
                            :class="inputCls"
                            class="!pl-9"
                            required
                        />
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{
                        $t('Location / district')
                    }}</label>
                    <div class="relative">
                        <MapPinned
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model="form.location"
                            :class="inputCls"
                            class="!pl-9"
                        />
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Address') }}</label>
                    <div class="relative">
                        <Home
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model="form.address"
                            :class="inputCls"
                            class="!pl-9"
                        />
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Town') }}</label>
                    <div class="relative">
                        <Building2
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model="form.town"
                            :class="inputCls"
                            class="!pl-9"
                        />
                    </div>
                </div>
                <div>
                    <div class="mb-1 flex items-center justify-between">
                        <label :class="labelCls" class="!mb-0">{{
                            $t('Coordinates')
                        }} <span class="font-normal text-slate-400">({{ $t('optional') }})</span></label>
                        <button
                            type="button"
                            :disabled="locating"
                            class="inline-flex h-8 items-center gap-1.5 rounded-xl border border-slate-200 px-2.5 text-[12px] font-medium text-slate-700 transition hover:bg-slate-50 hover:text-bf-accent disabled:opacity-60"
                            @click="useMyLocation"
                        >
                            <LoaderCircle
                                v-if="locating"
                                class="h-3.5 w-3.5 animate-spin"
                            /><LocateFixed v-else class="h-3.5 w-3.5" />{{
                                locating
                                    ? $t('Locating…')
                                    : $t('Use my location')
                            }}
                        </button>
                    </div>
                    <div
                        class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3"
                    >
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Latitude') }}</span
                            >
                            <div class="relative">
                                <Compass
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="form.lat"
                                    inputmode="decimal"
                                    placeholder="4.0511"
                                    :class="[
                                        inputCls,
                                        '!pl-9',
                                        !latOk && '!border-red-400',
                                    ]"
                                />
                            </div>
                            <p
                                v-if="!latOk"
                                class="mt-1 text-[11px] text-red-500"
                            >
                                {{ $t('Between -90 and 90') }}
                            </p>
                        </div>
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Longitude') }}</span
                            >
                            <div class="relative">
                                <Compass
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="form.lng"
                                    inputmode="decimal"
                                    placeholder="9.7003"
                                    :class="[
                                        inputCls,
                                        '!pl-9',
                                        !lngOk && '!border-red-400',
                                    ]"
                                />
                            </div>
                            <p
                                v-if="!lngOk"
                                class="mt-1 text-[11px] text-red-500"
                            >
                                {{ $t('Between -180 and 180') }}
                            </p>
                        </div>
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{
                        $t('Rent collection manager')
                    }}</label>
                    <div class="relative">
                        <UserRound
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><select
                            v-model="form.managerId"
                            :class="inputCls"
                            class="!pl-9"
                        >
                            <option
                                v-for="u in managers"
                                :key="u.id"
                                :value="u.id"
                            >
                                {{ u.name
                                }}{{
                                    u.role === 'Administrator'
                                        ? ` · ${$t('Administrator')}`
                                        : ''
                                }}
                            </option>
                        </select>
                    </div>
                </div>
            </form>
            <template #footer>
                <button
                    type="submit"
                    form="zone-form"
                    :class="btnPrimary"
                    class="w-full !rounded-xl"
                >
                    {{ editingId ? $t('Save changes') : $t('Add zone') }}
                </button>
            </template>
        </SlideOver>
    </div>
</template>
