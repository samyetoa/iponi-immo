<script setup lang="ts">
import { CalendarDays, Mail, Phone, Store } from '@lucide/vue';
import { computed, ref } from 'vue';
import MAvatar from '../MAvatar.vue';
import MPage from '../MPage.vue';
import { kindOf, useAgendaEvents } from '../agenda';
import type { AgendaEv } from '../agenda';
import { openSheet, push } from '../nav';
import { TODAY, daysBetween, formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ id: string }>();
const { state, getTenantById, pushToast } = useBoutikFlowStore();
const all = useAgendaEvents();
const ev = computed(() => all.value.find((e) => e.id === props.id));
const kind = computed(() => kindOf(ev.value!.kind));
const tenant = computed(() =>
    ev.value?.tenantId ? getTenantById(ev.value.tenantId) : null,
);
const shop = computed(
    () => state.shops.find((s) => s.code === ev.value?.shopCode) ?? null,
);
const delta = computed(() =>
    ev.value ? daysBetween(TODAY, ev.value.date) : 0,
);
const timing = computed(() =>
    delta.value === 0
        ? 'Today'
        : delta.value > 0
          ? `In ${delta.value} day${delta.value === 1 ? '' : 's'}`
          : `${-delta.value} day${delta.value === -1 ? '' : 's'} ago`,
);
const sameDay = computed(() =>
    all.value.filter((e) => e.date === ev.value?.date && e.id !== ev.value?.id),
);
const timeline = computed(() =>
    all.value
        .filter(
            (e) =>
                e.tenantId &&
                e.tenantId === ev.value?.tenantId &&
                e.id !== ev.value?.id,
        )
        .sort((a, b) => (a.date < b.date ? -1 : 1)),
);
const canRemind = computed(
    () => ev.value?.kind === 'overdue' || ev.value?.kind === 'due',
);
type Tab = 'overview' | 'day' | 'tenant';
const tab = ref<Tab>('overview');
const TABS = computed<{ k: Tab; l: string; n?: number }[]>(() => [
    { k: 'overview', l: 'Overview' },
    { k: 'day', l: 'Same day', n: sameDay.value.length },
    { k: 'tenant', l: 'Tenant timeline', n: timeline.value.length },
]);

const run = () => {
    const g = ev.value!.go;
    if (g.type === 'invoice') openSheet('PaySheet', { invoiceId: g.id });
    else if (g.type === 'receipt') push('MReceiptDetail', { id: g.id });
    else push('MShopDetail', { id: g.id });
};
const open = (e: AgendaEv) => push('MAgendaDetail', { id: e.id });
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const eyebrow =
    'text-[11px] font-semibold tracking-wide text-[#a3a3a3] uppercase';
</script>

<template>
    <MPage :title="$t('Agenda')" :bell="false">
        <div v-if="ev" class="space-y-3 px-4 pb-4">
            <div :class="card" class="p-4">
                <div class="flex flex-wrap items-center gap-1.5 text-[12px]">
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full bg-[#f0f0f2] px-2.5 font-medium"
                        ><i
                            class="size-1.5 rounded-full"
                            :style="{ background: kind.color }"
                        />{{ $t(kind.label) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center rounded-full px-2.5 text-[#737373] shadow-[inset_0_0_0_1px_rgba(0,0,0,.12)]"
                        >{{ $t(timing) }}</span
                    >
                </div>
                <h1
                    class="mt-2.5 text-[21px] leading-tight font-bold tracking-tight"
                >
                    {{ ev.title }}
                </h1>
                <p class="mt-1 text-[12.5px] text-[#737373]">{{ ev.sub }}</p>
                <dl
                    class="mt-3 grid grid-cols-2 gap-3 border-t border-[#f0f0f2] pt-3 text-[13px]"
                >
                    <div>
                        <dt :class="eyebrow">{{ $t('Date') }}</dt>
                        <dd class="font-semibold">{{ formatDate(ev.date) }}</dd>
                    </div>
                    <div>
                        <dt :class="eyebrow">{{ $t('Amount') }}</dt>
                        <dd
                            class="font-semibold tabular-nums"
                            :style="{
                                color: ev.amount ? kind.color : undefined,
                            }"
                        >
                            {{ ev.amount ? formatFCFA(ev.amount) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt :class="eyebrow">{{ $t('Tenant') }}</dt>
                        <dd class="truncate font-semibold">
                            {{ tenant?.businessName ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt :class="eyebrow">{{ $t('Shop') }}</dt>
                        <dd class="font-semibold">{{ ev.shopCode ?? '—' }}</dd>
                    </div>
                </dl>
            </div>

            <div
                role="tablist"
                class="no-scrollbar flex overflow-x-auto border-b border-[#e5e5e5]"
            >
                <button
                    v-for="t in TABS"
                    :key="t.k"
                    role="tab"
                    :aria-selected="tab === t.k"
                    class="m-ripple relative h-12 flex-1 px-3 text-[14px] font-medium whitespace-nowrap transition-colors"
                    :class="tab === t.k ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = t.k"
                >
                    {{ $t(t.l)
                    }}<span
                        v-if="t.n !== undefined"
                        class="ml-1.5 text-[12px] tabular-nums"
                        >{{ t.n }}</span
                    >
                    <i
                        v-if="tab === t.k"
                        class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <template v-if="tab === 'overview'">
                <div :class="card" class="flex items-start gap-3 p-3.5">
                    <i
                        class="mt-1.5 size-2.5 shrink-0 rounded-full"
                        :style="{ background: kind.color }"
                    />
                    <div>
                        <p class="text-[14px] font-semibold">
                            {{ $t(kind.label) }} · {{ formatDate(ev.date) }}
                        </p>
                        <p class="text-[12.5px] text-[#737373]">{{ ev.sub }}</p>
                    </div>
                </div>
                <div
                    v-if="ev.amount"
                    :class="card"
                    class="flex items-center justify-between p-3.5"
                >
                    <span class="text-[13px] text-[#737373]">{{
                        $t(
                            ev.kind === 'paid'
                                ? 'Amount received'
                                : 'Balance to collect',
                        )
                    }}</span
                    ><b class="text-[15px] tabular-nums">{{
                        formatFCFA(ev.amount)
                    }}</b>
                </div>
                <div
                    v-if="canRemind"
                    :class="card"
                    class="flex items-center justify-between gap-3 p-3.5"
                >
                    <div>
                        <p class="text-[14px] font-semibold">
                            {{ $t('Remind the tenant') }}
                        </p>
                        <p class="text-[12.5px] text-[#737373]">
                            {{ $t('Sends an SMS and an email.') }}
                        </p>
                    </div>
                    <button
                        class="h-10 shrink-0 rounded-xl px-4 text-[13.5px] font-semibold shadow-[inset_0_0_0_1px_rgba(0,0,0,.12)] active:bg-black/5"
                        @click="
                            pushToast(
                                'Reminder sent',
                                `${ev.title} was notified by SMS & email`,
                                'amber',
                            )
                        "
                    >
                        {{ $t('Send reminder') }}
                    </button>
                </div>

                <section v-if="tenant" :class="card" class="p-3.5">
                    <p :class="eyebrow">{{ $t('Tenant') }}</p>
                    <button
                        class="mt-2 flex w-full items-center gap-3 text-left"
                        @click="push('MTenantDetail', { id: tenant.id })"
                    >
                        <MAvatar
                            :initials="tenant.avatarInitials"
                            :color="tenant.accentColor"
                            :size="40"
                        /><span class="min-w-0"
                            ><span
                                class="block truncate text-[14px] font-semibold"
                                >{{ tenant.businessName }}</span
                            ><span class="block text-[12px] text-[#737373]">{{
                                tenant.contactName
                            }}</span></span
                        >
                    </button>
                    <p class="mt-2.5 flex items-center gap-2 text-[13px]">
                        <Phone :size="14" class="text-[#a3a3a3]" />{{
                            tenant.phone
                        }}
                    </p>
                    <p class="mt-1.5 flex items-center gap-2 text-[13px]">
                        <Mail :size="14" class="text-[#a3a3a3]" /><a
                            :href="`mailto:${tenant.email}`"
                            class="truncate text-[#0071e3]"
                            >{{ tenant.email }}</a
                        >
                    </p>
                </section>
                <section v-if="shop" :class="card" class="p-3.5">
                    <p :class="eyebrow">{{ $t('Shop') }}</p>
                    <button
                        class="mt-2 flex w-full items-center gap-3 text-left"
                        @click="push('MShopDetail', { id: shop.id })"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#0071e3] text-white"
                            ><Store :size="18" /></span
                        ><span class="min-w-0"
                            ><span class="block text-[14px] font-semibold">{{
                                $t('Shop :a', { a: String(shop.code) })
                            }}</span
                            ><span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ shop.complexName }} · {{ shop.floor }} ·
                                {{ shop.areaSqm }} m² ·
                                {{ formatFCFA(shop.monthlyRent) }}</span
                            ></span
                        >
                    </button>
                </section>
                <section :class="card" class="p-3.5 text-[13px]">
                    <p :class="eyebrow" class="mb-2">{{ $t('Timing') }}</p>
                    <div class="flex justify-between py-0.5">
                        <span class="text-[#737373]">{{ $t('Date') }}</span
                        ><b class="tabular-nums">{{ formatDate(ev.date) }}</b>
                    </div>
                    <div class="flex justify-between py-0.5">
                        <span class="text-[#737373]">{{ $t('When') }}</span
                        ><b>{{ $t(timing) }}</b>
                    </div>
                    <div class="flex justify-between py-0.5">
                        <span class="text-[#737373]">{{ $t('Type') }}</span
                        ><b>{{ $t(kind.label) }}</b>
                    </div>
                </section>
            </template>
            <template v-else>
                <p class="px-1 text-[13px] font-semibold text-[#737373]">
                    {{
                        $t(
                            tab === 'day'
                                ? 'Also on this day'
                                : 'Other dates for this tenant',
                        )
                    }}
                </p>
                <div
                    v-if="(tab === 'day' ? sameDay : timeline).length"
                    class="flex flex-col gap-2"
                >
                    <button
                        v-for="e in tab === 'day' ? sameDay : timeline"
                        :key="e.id"
                        :class="card"
                        class="m-ripple flex w-full items-center gap-3 px-3.5 py-3 text-left active:bg-black/[.03]"
                        @click="open(e)"
                    >
                        <span
                            class="h-8 w-1 shrink-0 rounded-full"
                            :style="{ background: kindOf(e.kind).color }"
                        />
                        <span class="min-w-0 flex-1"
                            ><span
                                class="block truncate text-[14px] font-medium"
                                >{{ e.title }}</span
                            ><span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ formatDate(e.date) }} · {{ e.sub }}</span
                            ></span
                        >
                        <b
                            v-if="e.amount"
                            class="shrink-0 text-[13px] tabular-nums"
                            >{{ formatFCFA(e.amount) }}</b
                        >
                    </button>
                </div>
                <p v-else class="py-12 text-center text-[13px] text-[#a3a3a3]">
                    <CalendarDays class="mx-auto mb-2" :size="26" />{{
                        $t('Nothing else here.')
                    }}
                </p>
            </template>
        </div>

        <template v-if="ev" #bottom>
            <div
                class="flex gap-2 border-t border-[#e5e5e5] bg-white px-4 py-3"
            >
                <button
                    v-if="shop"
                    class="m-ripple h-12 flex-1 rounded-xl text-[15px] font-semibold shadow-[inset_0_0_0_1px_rgba(0,0,0,.14)]"
                    @click="push('MShopDetail', { id: shop.id })"
                >
                    {{ $t('Open shop') }}
                </button>
                <button
                    class="m-ripple h-12 flex-[1.4] rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white"
                    @click="run"
                >
                    {{ $t(ev.action) }}
                </button>
            </div>
        </template>
    </MPage>
</template>
