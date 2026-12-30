<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    ChevronDown,
    ExternalLink,
    MapPin,
    Plus,
    Search,
    X,
} from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import { openSheet, push } from '../nav';
import { shopColor } from '../ui';
import { isAdmin, visibleZones } from '../../access';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { mapEmbedUrl, mapLink, zones as allZones } from '../../zonesData';
import type { Zone } from '../../zonesData';

// Zones = the desktop "Zones" page: where the shops are and who collects the rent there.
const { state, pushToast } = useBoutikFlowStore();
const zones = visibleZones; // zone managers only see their own zones; admins see all

const q = ref('');
const open = ref<string | null>(null);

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
    };
};

const removeZone = (z: Zone) => {
    if (shopsOf(z).length)
        return pushToast('Cannot delete zone', 'Move or delete its shops first.', 'amber');
    if (!window.confirm(trans('Delete zone ":a"?', { a: String(z.name) }))) return;
    const i = allZones.findIndex((x) => x.id === z.id);
    if (i >= 0) allZones.splice(i, 1);
    router.delete(`/zones/${z.id}`, {
        preserveScroll: true,
        onError: (e) => {
            pushToast('Could not delete', Object.values(e)[0] ?? 'Something went wrong', 'amber');
            router.reload();
        },
    });
    pushToast('Zone deleted', z.name, 'emerald');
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

const totals = computed(() => {
    const all = zones.value.map(figures);
    return {
        shops: all.reduce((a, f) => a + f.shops, 0),
        arrears: all.reduce((a, f) => a + f.arrears, 0),
        towns: new Set(zones.value.map((z) => z.town)).size,
    };
});

const toggle = (id: string) => (open.value = open.value === id ? null : id);
const dot = (status: string) =>
    status === 'available'
        ? '#a3a3a3'
        : shopColor[status as keyof typeof shopColor];
</script>

<template>
    <MPage :title="$t('Zones')">
        <!-- Search -->
        <div class="px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Zone, town, manager…')"
                    class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                />
                <button
                    v-if="q"
                    type="button"
                    class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                    :aria-label="$t('Clear')"
                    @click="q = ''"
                >
                    <X :size="12" :stroke-width="2.8" />
                </button>
            </div>
        </div>

        <section class="px-4 pt-3">
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 pb-2.5 text-[12.5px] leading-5 text-[#737373]"
            >
                <span
                    >{{ $t(':a zones', { a: String(zones.length) }) }} ·
                    {{ $t(':a towns', { a: String(totals.towns) }) }} ·
                    {{ $t(':a shops', { a: String(totals.shops) }) }}</span
                >
                <span class="whitespace-nowrap"
                    >{{ $t('Arrears') }}
                    <b
                        class="font-semibold tabular-nums"
                        :class="
                            totals.arrears > 0
                                ? 'text-[#ef4444]'
                                : 'text-[#16a34a]'
                        "
                        >{{ formatFCFA(totals.arrears) }}</b
                    ></span
                >
            </div>

            <div v-if="filtered.length" class="flex flex-col gap-2.5">
                <article
                    v-for="z in filtered"
                    :key="z.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="open === z.id"
                        @click="toggle(z.id)"
                    >
                        <span class="flex items-center gap-3">
                            <span
                                class="grid size-10 shrink-0 place-items-center rounded-full bg-[#0071e3]/10 text-[#0071e3]"
                                ><MapPin :size="19"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="line-clamp-2 text-[15px] leading-5 font-bold break-words"
                                    >{{ z.name }}</span
                                >
                                <span
                                    class="mt-0.5 block text-[12.5px] leading-4 break-words text-[#737373]"
                                    >{{ z.town }} ·
                                    {{
                                        managerOf(z)?.name ?? $t('Unassigned')
                                    }}</span
                                >
                            </span>
                            <ChevronDown
                                :size="18"
                                class="shrink-0 text-[#a3a3a3] transition-transform duration-200"
                                :class="open === z.id ? 'rotate-180' : ''"
                            />
                        </span>
                        <span
                            class="mt-3 flex flex-wrap items-center gap-x-2.5 gap-y-1.5"
                        >
                            <span
                                class="h-1.5 min-w-24 flex-1 basis-24 overflow-hidden rounded-full bg-[#f0f0f2]"
                                ><i
                                    class="block h-full rounded-full bg-[#0071e3]"
                                    :style="{ width: figures(z).occ + '%' }"
                            /></span>
                            <span
                                class="text-[12px] whitespace-nowrap text-[#737373]"
                                ><b
                                    class="font-semibold text-[#171717] tabular-nums"
                                    >{{ figures(z).occ }}%</b
                                >
                                ·
                                {{
                                    $t(':a shops', {
                                        a: String(figures(z).shops),
                                    })
                                }}</span
                            >
                        </span>
                    </button>

                    <!-- Zone detail (location · map · manager · shops) -->
                    <div
                        v-if="open === z.id"
                        class="space-y-4 border-t border-[#f0f0f2] bg-[#fafafb] px-4 py-4"
                    >
                        <div>
                            <p class="text-[14px] font-semibold">
                                {{ z.name }}
                            </p>
                            <p class="text-[12.5px] text-[#737373]">
                                {{ z.location }}
                            </p>
                        </div>

                        <div
                            v-if="z.lat !== null && z.lng !== null"
                            class="h-44 overflow-hidden rounded-xl border border-black/10 bg-[#eef0f3]"
                        >
                            <iframe
                                :src="mapEmbedUrl(z.lat, z.lng)"
                                :title="z.name"
                                loading="lazy"
                                class="size-full border-0"
                            />
                        </div>

                        <dl
                            class="grid grid-cols-1 gap-x-4 gap-y-3 text-[13px] min-[380px]:grid-cols-2"
                        >
                            <div class="min-[380px]:col-span-2">
                                <dt class="text-[11.5px] text-[#737373]">
                                    {{ $t('Address') }}
                                </dt>
                                <dd class="font-medium">{{ z.address }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11.5px] text-[#737373]">
                                    {{ $t('Town') }}
                                </dt>
                                <dd class="font-medium">{{ z.town }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11.5px] text-[#737373]">
                                    {{ $t('Coordinates') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ z.lat !== null && z.lng !== null ? `${z.lat.toFixed(4)}, ${z.lng.toFixed(4)}` : $t('Not set') }}
                                </dd>
                            </div>
                            <div class="min-[380px]:col-span-2">
                                <dt class="text-[11.5px] text-[#737373]">
                                    {{ $t('Rent collection manager') }}
                                </dt>
                                <dd
                                    class="mt-1 flex items-center gap-2 font-medium"
                                >
                                    <template v-if="managerOf(z)"
                                        ><AvatarInitialsComponent
                                            :name="managerOf(z)!.name"
                                            size="sm"
                                        />{{ managerOf(z)!.name }}</template
                                    >
                                    <span v-else class="text-[#a3a3a3]">{{
                                        $t('Unassigned')
                                    }}</span>
                                </dd>
                            </div>
                        </dl>

                        <div
                            class="grid grid-cols-1 gap-px overflow-hidden rounded-xl bg-[#e5e5e5] ring-1 ring-black/5 min-[380px]:grid-cols-2"
                        >
                            <div class="bg-white p-2.5">
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Shops') }}
                                </p>
                                <p class="text-[14px] font-bold tabular-nums">
                                    {{ figures(z).shops }}
                                    <span
                                        class="text-[11.5px] font-normal whitespace-nowrap text-[#737373]"
                                        >· {{ figures(z).occupied }}
                                        {{ $t('occupied') }}</span
                                    >
                                </p>
                            </div>
                            <div class="bg-white p-2.5">
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Occupancy') }}
                                </p>
                                <p class="text-[14px] font-bold tabular-nums">
                                    {{ figures(z).occ }}%
                                </p>
                            </div>
                            <div class="bg-white p-2.5">
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Rent roll / mo') }}
                                </p>
                                <p class="text-[14px] font-bold tabular-nums">
                                    {{ formatFCFA(figures(z).rentRoll) }}
                                </p>
                            </div>
                            <div class="bg-white p-2.5">
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Arrears') }}
                                </p>
                                <p
                                    class="text-[14px] font-bold tabular-nums"
                                    :class="
                                        figures(z).arrears > 0
                                            ? 'text-[#ef4444]'
                                            : 'text-[#16a34a]'
                                    "
                                >
                                    {{ formatFCFA(figures(z).arrears) }}
                                </p>
                            </div>
                        </div>

                        <div>
                            <p
                                class="mb-2 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Shops in this zone') }}
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="s in shopsOf(z)"
                                    :key="s.id"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-black/10 bg-white px-2 py-1 text-[12px] font-semibold tabular-nums active:bg-black/5"
                                    @click="push('MShopDetail', { id: s.id })"
                                >
                                    <i
                                        class="size-1.5 rounded-full"
                                        :style="{ background: dot(s.status) }"
                                    />{{ s.code }}
                                </button>
                                <p
                                    v-if="!shopsOf(z).length"
                                    class="text-[12.5px] text-[#a3a3a3]"
                                >
                                    {{ $t('No shops in this zone yet.') }}
                                </p>
                            </div>
                        </div>

                        <a
                            v-if="z.lat !== null && z.lng !== null"
                            :href="mapLink(z.lat, z.lng)"
                            target="_blank"
                            rel="noopener"
                            class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white"
                            ><ExternalLink :size="17" />{{ $t('Open map') }}</a
                        >
                        <div v-if="isAdmin" class="grid grid-cols-2 gap-2">
                            <button
                                class="m-ripple h-11 rounded-xl border border-black/10 text-[14px] font-semibold"
                                @click="openSheet('AddZoneSheet', { zoneId: z.id })"
                            >
                                {{ $t('Edit') }}
                            </button>
                            <button
                                class="m-ripple h-11 rounded-xl border border-[#ef4444]/30 text-[14px] font-semibold text-[#ef4444]"
                                @click="removeZone(z)"
                            >
                                {{ $t('Delete') }}
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div
                v-else
                class="grid place-items-center gap-1 px-8 py-14 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No zone matches your search.') }}
                </p>
            </div>
        </section>

        <!-- FAB: Add zone (administrators only, like desktop) -->
        <template v-if="isAdmin" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Add zone')"
                    @click="openSheet('AddZoneSheet')"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
