<script setup lang="ts">
import { ref } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import { formatDate } from './shared';
import type { Receipt } from './types';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

defineProps<{ receipts: Receipt[] }>();
const { openReceiptModal } = useBoutikFlowStore();

const open = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(open.value);
    n.has(id) ? n.delete(id) : n.add(id);
    open.value = n;
};
const METHOD_DOT: Record<string, string> = {
    Cash: 'bg-emerald-500',
    'Mobile Money': 'bg-[#FF9500]',
    'Bank Transfer': 'bg-bf-accent',
};
</script>

<template>
    <div>
        <div
            v-if="receipts.length"
            class="flex items-center justify-between border-b border-slate-100 px-6 py-3 text-[12.5px] text-slate-500"
        >
            <span>{{
                $t(':a payments received', { a: String(receipts.length) })
            }}</span>
            <span class="font-semibold text-emerald-600 tabular-nums">{{
                formatFCFA(receipts.reduce((a, r) => a + r.amountPaid, 0))
            }}</span>
        </div>
        <div v-if="receipts.length" class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead
                    class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                >
                    <tr>
                        <th class="p-3.5 pl-6 text-left">
                            {{ $t('Payment') }}
                        </th>
                        <th class="p-3.5 text-left">{{ $t('Method') }}</th>
                        <th class="p-3.5 text-left">{{ $t('Received by') }}</th>
                        <th class="p-3.5 pr-6 text-right">
                            {{ $t('Amount') }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template v-for="r in receipts" :key="r.id">
                        <tr
                            class="cursor-pointer transition"
                            :class="
                                open.has(r.id)
                                    ? 'bg-slate-50'
                                    : 'hover:bg-slate-50/70'
                            "
                            @click="toggle(r.id)"
                        >
                            <td class="p-3.5 pl-6">
                                <p
                                    class="font-medium text-slate-900 tabular-nums"
                                >
                                    {{ formatDate(r.paidAt) }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-400">
                                    <span class="font-medium text-bf-accent">{{
                                        r.receiptNumber
                                    }}</span>
                                    · {{ $tr(r.periodLabel) }}
                                </p>
                            </td>
                            <td class="p-3.5">
                                <p
                                    class="inline-flex items-center gap-2 text-slate-700"
                                >
                                    <i
                                        class="h-2 w-2 rounded-full"
                                        :class="METHOD_DOT[r.paymentMethod]"
                                    />{{ $t(r.paymentMethod) }}
                                </p>
                            </td>
                            <td class="p-3.5">
                                <div class="flex items-center gap-2.5">
                                    <AvatarInitialsComponent
                                        :name="r.issuedBy"
                                        size="sm"
                                        variant="soft"
                                    /><span class="text-slate-700">{{
                                        $tr(r.issuedBy)
                                    }}</span>
                                </div>
                            </td>
                            <td class="p-3.5 pr-6 text-right">
                                <p
                                    class="font-semibold text-emerald-600 tabular-nums"
                                >
                                    + {{ formatFCFA(r.amountPaid) }}
                                </p>
                                <p
                                    v-if="r.remainingBalance > 0"
                                    class="mt-0.5 text-xs text-amber-600 tabular-nums"
                                >
                                    {{
                                        $t(':a left', {
                                            a: String(
                                                formatFCFA(r.remainingBalance),
                                            ),
                                        })
                                    }}
                                </p>
                                <p v-else class="mt-0.5 text-xs text-slate-400">
                                    {{ $t('Invoice settled') }}
                                </p>
                            </td>
                        </tr>
                        <Transition
                            name="bf-unfold"
                            :duration="{ enter: 380, leave: 200 }"
                        >
                            <tr v-if="open.has(r.id)">
                                <td
                                    colspan="4"
                                    class="border-t border-slate-100 bg-slate-50 p-0"
                                >
                                    <div class="bf-unfold-grid">
                                        <div class="bf-unfold-inner">
                                            <div class="px-6 pt-4 pb-5">
                                                <div
                                                    class="mb-3 flex flex-wrap items-center justify-between gap-3"
                                                >
                                                    <p
                                                        class="text-[13px] text-slate-500"
                                                    >
                                                        <span
                                                            class="font-medium text-slate-900"
                                                            >{{
                                                                r.receiptNumber
                                                            }}</span
                                                        >
                                                        · {{ r.invoiceNumber }}
                                                    </p>
                                                    <button
                                                        class="h-8 rounded-xl bg-bf-accent px-4 text-[12.5px] font-medium text-white transition hover:bg-bf-accent-hover"
                                                        @click.stop="
                                                            openReceiptModal(
                                                                r.id,
                                                            )
                                                        "
                                                    >
                                                        {{
                                                            $t(
                                                                'View & print receipt',
                                                            )
                                                        }}
                                                    </button>
                                                </div>
                                                <div
                                                    class="grid grid-cols-1 gap-3 md:grid-cols-3"
                                                >
                                                    <div
                                                        class="rounded-xl border border-slate-100 bg-white p-4"
                                                    >
                                                        <p
                                                            class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                        >
                                                            {{
                                                                $t(
                                                                    'Transaction',
                                                                )
                                                            }}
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
                                                                            'Method',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="font-medium"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            r.paymentMethod,
                                                                        )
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
                                                                            'Reference',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="truncate font-medium tabular-nums"
                                                                >
                                                                    {{
                                                                        r.referenceId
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
                                                                            'Paid on',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="font-medium tabular-nums"
                                                                >
                                                                    {{
                                                                        formatDate(
                                                                            r.paidAt,
                                                                        )
                                                                    }}
                                                                </dd>
                                                            </div>
                                                        </dl>
                                                    </div>
                                                    <div
                                                        class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                    >
                                                        <p
                                                            class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                        >
                                                            {{
                                                                $t('Settlement')
                                                            }}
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
                                                                            'Owed before',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="font-medium tabular-nums"
                                                                >
                                                                    {{
                                                                        formatFCFA(
                                                                            r.previousBalance,
                                                                        )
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
                                                                            'This payment',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="font-medium text-emerald-600 tabular-nums"
                                                                >
                                                                    −
                                                                    {{
                                                                        formatFCFA(
                                                                            r.amountPaid,
                                                                        )
                                                                    }}
                                                                </dd>
                                                            </div>
                                                            <div
                                                                class="flex justify-between border-t border-bf-accent/15 pt-2"
                                                            >
                                                                <dt
                                                                    class="text-slate-700"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'Remaining',
                                                                        )
                                                                    }}
                                                                </dt>
                                                                <dd
                                                                    class="text-[14px] font-semibold tabular-nums"
                                                                    :class="
                                                                        r.remainingBalance >
                                                                        0
                                                                            ? 'text-rose-600'
                                                                            : 'text-emerald-600'
                                                                    "
                                                                >
                                                                    {{
                                                                        formatFCFA(
                                                                            r.remainingBalance,
                                                                        )
                                                                    }}
                                                                </dd>
                                                            </div>
                                                        </dl>
                                                    </div>
                                                    <div
                                                        class="rounded-xl border border-slate-100 bg-white p-4"
                                                    >
                                                        <p
                                                            class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                        >
                                                            {{
                                                                $t(
                                                                    'Received by',
                                                                )
                                                            }}
                                                        </p>
                                                        <div
                                                            class="flex items-center gap-2.5"
                                                        >
                                                            <AvatarInitialsComponent
                                                                :name="
                                                                    r.issuedBy
                                                                "
                                                                size="sm"
                                                                variant="solid"
                                                            />
                                                            <div>
                                                                <p
                                                                    class="text-[13px] font-medium text-slate-900"
                                                                >
                                                                    {{
                                                                        $tr(r.issuedBy)
                                                                    }}
                                                                </p>
                                                                <p
                                                                    class="text-[11px] text-slate-400"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'Recorded the payment',
                                                                        )
                                                                    }}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <p
                                                            class="mt-3 text-[11.5px] text-slate-500"
                                                        >
                                                            {{
                                                                $tr(r.periodLabel)
                                                            }}
                                                            · {{ r.shopCode }}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </Transition>
                    </template>
                </tbody>
            </table>
        </div>
        <p v-else class="py-14 text-center text-[13px] text-slate-400">
            {{ $t('No payment received yet.') }}
        </p>
    </div>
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
