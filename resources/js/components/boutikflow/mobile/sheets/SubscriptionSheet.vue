<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import MAvatar from '../MAvatar.vue';
import { closeSheet, push } from '../nav';
import { daysBetween, formatDate, formatStart, leaseProgress, TODAY } from '../../shared';
import { COLORS } from '../ui';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ tenantId: string }>();
const { filteredLeases, getTenantById } = useBoutikFlowStore();

const tenant = computed(() => getTenantById(props.tenantId));
const leases = computed(() =>
    filteredLeases.value
        .filter((l) => l.tenantId === props.tenantId)
        .sort((a, b) => a.endDate.localeCompare(b.endDate)),
);
const total = computed(() =>
    leases.value.reduce((a, l) => a + l.monthlyRent, 0),
);
const expiring = computed(() =>
    leases.value.some((l) => l.status !== 'Active'),
);
const daysLeft = (end: string) => daysBetween(TODAY, end);
const term = (end: string) => {
    const n = daysLeft(end);
    return n < 0
        ? trans('ended :ad ago', { a: String(-n) })
        : n === 0
          ? 'ends today'
          : trans(':a days left', { a: String(n) });
};
// Same destination as the desktop arrow button: the subscription page (starts from the soonest-ending lease)
const openSubscription = () => {
    const first = leases.value[0];
    if (!first) return;
    closeSheet();
    push('MSubscriptionDetail', { leaseId: first.id });
};
const openShop = (id: string) => {
    closeSheet();
    push('MShopDetail', { id });
};
</script>

<template>
    <div class="pb-3">
        <div class="flex items-center gap-2 pr-4 pb-3 pl-1.5">
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-10 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2.2" />
            </button>
            <MAvatar
                :initials="tenant?.avatarInitials ?? '?'"
                :color="tenant?.accentColor"
                :size="40"
            />
            <div class="min-w-0 flex-1">
                <h2 class="truncate text-[17px] leading-6 font-bold">
                    {{ tenant?.contactName }}
                </h2>
                <p class="text-[13px] text-[#737373]">
                    {{
                        $t(leases.length === 1 ? ':a shop' : ':a shops', {
                            a: String(leases.length),
                        })
                    }}
                    · {{ formatFCFA(total) }}
                </p>
            </div>
            <span
                class="shrink-0 rounded-full px-2.5 py-1 text-[12px] font-bold"
                :class="!expiring ? 'm-tag-ok' : 'm-tag-warn'"
                >{{ !expiring ? $t('Active') : $t('Expiring soon') }}</span
            >
        </div>

        <ul
            class="mx-4 divide-y divide-[#e5e5e5] overflow-hidden rounded-2xl bg-white"
        >
            <li v-for="l in leases" :key="l.id">
                <button
                    class="m-ripple block w-full px-3.5 py-3 text-left"
                    @click="openShop(l.shopId)"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="grid h-9 min-w-11 place-items-center rounded-lg bg-[#f0f0f2] px-1.5 text-[13px] font-bold tabular-nums"
                            >{{ l.shopCode }}</span
                        >
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-[14.5px] font-semibold"
                                >{{ formatFCFA(l.monthlyRent) }}
                                <span class="font-normal text-[#737373]"
                                    >· {{ $t(l.billingCycle) }}</span
                                ></span
                            >
                            <span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ l.complexName }}</span
                            >
                        </span>
                        <span
                            class="shrink-0 text-[12px]"
                            :class="
                                daysLeft(l.endDate) <= 60
                                    ? 'font-semibold text-[#c2410c]'
                                    : 'text-[#737373]'
                            "
                            >{{ $tr(term(l.endDate)) }}</span
                        >
                    </div>
                    <div
                        class="mt-2.5 h-1 overflow-hidden rounded-full bg-[#f0f0f2]"
                    >
                        <i
                            class="block h-full rounded-full"
                            :style="{
                                width: leaseProgress(l) + '%',
                                background:
                                    l.status === 'Active'
                                        ? COLORS.indigo
                                        : COLORS.orange,
                            }"
                        />
                    </div>
                    <p class="mt-1 text-[11.5px] text-[#737373] tabular-nums">
                        {{ formatStart(l.startDate, l.startUnknown) }} →
                        {{ formatDate(l.endDate) }} · {{ $t('Deposit') }}
                        {{ formatFCFA(l.securityDeposit) }}
                    </p>
                </button>
            </li>
        </ul>

        <div class="px-4 pt-3">
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white active:opacity-90"
                @click="openSubscription"
            >
                {{ $t('Open subscription') }}
            </button>
        </div>
    </div>
</template>
