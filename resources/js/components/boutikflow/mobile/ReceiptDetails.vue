<script setup lang="ts">
import { CreditCard } from '@lucide/vue';
import MAvatar from './MAvatar.vue';
import { formatDate } from '../shared';
import { formatFCFA } from '../useBoutikFlowStore';
import { users } from '../usersData';
import type { Receipt } from '../types';

// Receipt details shared by the expanded row and the long-press sheet: payer, transaction, settlement, invoice.
defineProps<{ r: Receipt }>();
const titleOf = (name: string) =>
    users.find((u) => u.name === name)?.title ?? '';
const sec =
    'text-[10px] font-semibold tracking-[0.14em] text-[#737373] uppercase';
</script>

<template>
    <div class="space-y-3.5">
        <section>
            <p :class="sec" class="mb-1.5">{{ $t('Payer') }}</p>
            <p class="text-[14px] leading-5 font-semibold">
                {{ r.tenantContactName }}
            </p>
            <p class="text-[12.5px] text-[#737373]">
                {{ r.tenantContactName }}
            </p>
            <dl class="mt-1.5 space-y-1 text-[13px]">
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Shop') }}</dt>
                    <dd class="font-medium tabular-nums">{{ r.shopCode }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Complex') }}</dt>
                    <dd class="font-medium">{{ r.complexName }}</dd>
                </div>
            </dl>
        </section>
        <section>
            <p :class="sec" class="mb-1.5">{{ $t('Transaction') }}</p>
            <dl class="space-y-1 text-[13px]">
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Method') }}</dt>
                    <dd class="flex items-center gap-1.5 font-medium">
                        <CreditCard :size="14" class="text-[#a3a3a3]" />{{
                            $t(r.paymentMethod)
                        }}
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-[#737373]">{{ $t('Reference') }}</dt>
                    <dd class="truncate font-medium tabular-nums">
                        {{ r.referenceId }}
                    </dd>
                </div>
                <div v-if="r.payerPhone" class="flex justify-between gap-3">
                    <dt class="text-[#737373]">{{ $t('Paid from') }}</dt>
                    <dd class="font-medium tabular-nums">{{ r.payerPhone }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Paid on') }}</dt>
                    <dd class="font-medium tabular-nums">
                        {{ formatDate(r.paidAt) }}
                    </dd>
                </div>
            </dl>
            <div
                class="mt-2 flex items-center gap-2.5 border-t border-[#ececef] pt-2"
            >
                <MAvatar
                    :initials="
                        r.issuedBy
                            .split(' ')
                            .map((w) => w[0])
                            .slice(0, 2)
                            .join('')
                    "
                    :size="28"
                />
                <div class="min-w-0">
                    <p
                        class="text-[10px] font-semibold tracking-[0.12em] text-[#737373] uppercase"
                    >
                        {{ $t('Received by') }}
                    </p>
                    <p class="truncate text-[13px] leading-4 font-medium">
                        {{ $tr(r.issuedBy)
                        }}<span
                            v-if="titleOf(r.issuedBy)"
                            class="font-normal text-[#a3a3a3]"
                        >
                            · {{ $tr(titleOf(r.issuedBy)) }}</span
                        >
                    </p>
                </div>
            </div>
        </section>
        <section
            class="rounded-xl bg-white p-3 ring-1 ring-[#0071e3]/25 ring-inset"
        >
            <p
                class="mb-1.5 text-[10px] font-semibold tracking-[0.14em] text-[#0071e3] uppercase"
            >
                {{ $t('Settlement') }}
            </p>
            <dl class="space-y-1 text-[13px]">
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Before') }}</dt>
                    <dd class="font-medium tabular-nums">
                        {{ formatFCFA(r.previousBalance) }}
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Paid') }}</dt>
                    <dd class="font-medium text-[#65a30d] tabular-nums">
                        − {{ formatFCFA(r.amountPaid) }}
                    </dd>
                </div>
                <div
                    class="flex justify-between border-t border-[#0071e3]/15 pt-1.5"
                >
                    <dt class="font-medium">{{ $t('Remaining') }}</dt>
                    <dd
                        class="text-[14px] font-bold tabular-nums"
                        :class="
                            r.remainingBalance > 0
                                ? 'text-[#ef4444]'
                                : 'text-[#65a30d]'
                        "
                    >
                        {{ formatFCFA(r.remainingBalance) }}
                    </dd>
                </div>
            </dl>
        </section>
        <section>
            <p :class="sec" class="mb-1.5">{{ $t('Invoice') }}</p>
            <dl class="space-y-1 text-[13px]">
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Number') }}</dt>
                    <dd class="font-medium tabular-nums">
                        {{ r.invoiceNumber }}
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Period') }}</dt>
                    <dd class="font-medium">{{ $tr(r.periodLabel) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('State') }}</dt>
                    <dd
                        class="font-medium"
                        :class="
                            r.remainingBalance > 0
                                ? 'text-[#c2410c]'
                                : 'text-[#65a30d]'
                        "
                    >
                        {{
                            r.remainingBalance > 0
                                ? $t('Part-paid')
                                : $t('Settled')
                        }}
                    </dd>
                </div>
            </dl>
        </section>
    </div>
</template>
