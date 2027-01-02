<script setup lang="ts">
import { computed } from 'vue';
import {
    btnPrimary,
    formatDate, formatStart,
    invoiceBadge,
    shopStatusStyle,
} from './shared';
import SlideOver from './SlideOver.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    activeShopForDrawer: shop,
    closeShopDrawer,
    getTenantById,
    getLeaseByShopId,
    state,
    openPaymentDrawer,
    openRentShopModal,
} = useBoutikFlowStore();

const tenant = computed(() => getTenantById(shop.value?.tenantId ?? null));
const lease = computed(() =>
    shop.value ? getLeaseByShopId(shop.value.id) : null,
);
const unpaid = computed(
    () =>
        // Lists come newest first: pay the oldest unpaid invoice first.
        state.invoices
            .filter(
                (i) => i.shopId === shop.value?.id && i.amountDue > i.amountPaid,
            )
            .at(-1) ?? null,
);
</script>

<template>
    <SlideOver
        :open="!!shop"
        :title="shop ? $t('Shop :a', { a: String(shop.code) }) : ''"
        :subtitle="shop ? `${shop.complexName} · ${shop.floor}` : ''"
        @close="closeShopDrawer"
    >
        <template v-if="shop">
            <span
                class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                :class="shopStatusStyle[shop.status].badge"
                >{{ $t(shopStatusStyle[shop.status].label) }}</span
            >
            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-[11px] text-slate-500 uppercase">
                        {{ $t('Surface') }}
                    </p>
                    <p class="font-semibold tabular-nums">
                        {{ shop.areaSqm }} m²
                    </p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-[11px] text-slate-500 uppercase">
                        {{ $t('Block') }}
                    </p>
                    <p class="font-semibold">{{ $tr(shop.block) }}</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-[11px] text-slate-500 uppercase">
                        {{ $t('Rent / mo') }}
                    </p>
                    <p class="text-sm font-semibold tabular-nums">
                        {{ formatFCFA(shop.monthlyRent) }}
                    </p>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-1.5">
                <span
                    v-for="a in shop.amenities"
                    :key="a"
                    class="rounded-md bg-blue-50 px-2 py-1 text-[11px] font-medium text-bf-accent"
                    >{{ $tr(a) }}</span
                >
            </div>

            <template v-if="tenant && lease">
                <h3
                    class="mt-6 mb-2 text-xs font-semibold tracking-wider text-slate-500 uppercase"
                >
                    {{ $t('Current tenant') }}
                </h3>
                <div class="rounded-xl border border-slate-200 p-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-full text-sm font-bold text-white"
                            :style="{ background: tenant.accentColor }"
                        >
                            {{ tenant.avatarInitials }}
                        </div>
                        <div>
                            <p class="font-semibold">
                                {{ tenant.contactName }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ tenant.phone }}
                            </p>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500 tabular-nums">
                        {{ $t(lease.billingCycle) }} ·
                        {{ formatStart(lease.startDate, lease.startUnknown) }} →
                        {{ formatDate(lease.endDate) }} · {{ $t('Deposit') }}
                        {{ formatFCFA(lease.securityDeposit) }}
                    </p>
                </div>
                <h3
                    class="mt-6 mb-2 text-xs font-semibold tracking-wider text-slate-500 uppercase"
                >
                    {{ $t('Payment status') }}
                </h3>
                <div
                    v-if="unpaid"
                    class="rounded-xl border border-slate-200 p-4"
                >
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-medium">
                            {{ $tr(unpaid.periodLabel) }}
                        </p>
                        <span
                            class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                            :class="invoiceBadge[unpaid.status]"
                            >{{ $tr(unpaid.status) }}</span
                        >
                    </div>
                    <p
                        class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums"
                    >
                        {{ formatFCFA(unpaid.amountDue - unpaid.amountPaid) }}
                    </p>
                    <p class="text-xs text-slate-500 tabular-nums">
                        {{ $t('due') }} {{ formatDate(unpaid.dueDate) }}
                        <span
                            v-if="unpaid.daysLate"
                            class="font-semibold text-rose-600"
                            >{{
                                $t('· :a days late', {
                                    a: String(unpaid.daysLate),
                                })
                            }}</span
                        >
                    </p>
                </div>
                <p
                    v-else
                    class="rounded-xl bg-emerald-50 p-4 text-sm font-medium text-emerald-700"
                >
                    {{ $t('All invoices settled.') }} ✓
                </p>
            </template>
            <p
                v-else
                class="mt-6 rounded-xl border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500"
            >
                {{ $t('This unit is vacant and ready to be leased.') }}
            </p>
        </template>
        <template #footer>
            <button
                v-if="shop && shop.status === 'available'"
                :class="btnPrimary"
                class="w-full"
                @click="openRentShopModal(shop.id)"
            >
                {{ $t('Rent This Shop') }}
            </button>
            <button
                v-else-if="unpaid"
                :class="btnPrimary"
                class="w-full"
                @click="openPaymentDrawer(unpaid.id)"
            >
                {{ $t('Record Payment') }}
            </button>
        </template>
    </SlideOver>
</template>
