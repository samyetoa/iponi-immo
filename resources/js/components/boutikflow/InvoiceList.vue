<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { CircleCheck, CircleDashed, Clock, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import { formatDate } from './shared';
import type { Invoice } from './types';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{
    invoices: Invoice[];
    showShop?: boolean;
    empty?: string;
}>();
const { state, openReceiptModal } = useBoutikFlowStore();

type St = 'Paid' | 'Partial' | 'Overdue' | 'Due Soon';
const stOf = (i: Invoice): St =>
    i.amountPaid >= i.amountDue
        ? 'Paid'
        : i.amountPaid > 0
          ? 'Partial'
          : i.status === 'Overdue'
            ? 'Overdue'
            : 'Due Soon';
const ICON: Record<St, unknown> = {
    Paid: CircleCheck,
    Partial: CircleDashed,
    Overdue: TriangleAlert,
    'Due Soon': Clock,
};
const label = (i: Invoice) => {
    const s = stOf(i);
    if (s === 'Paid') return 'Fully paid';
    if (s === 'Partial')
        return i.status === 'Overdue'
            ? trans('Partly paid · overdue :ad', { a: String(i.daysLate) })
            : 'Partly paid';
    if (s === 'Overdue') return trans('Overdue :ad', { a: String(i.daysLate) });
    return 'Not yet due';
};
const tone = (i: Invoice) =>
    stOf(i) === 'Paid'
        ? 'text-emerald-600'
        : stOf(i) === 'Overdue' ||
            (stOf(i) === 'Partial' && i.status === 'Overdue')
          ? 'text-rose-600'
          : stOf(i) === 'Partial'
            ? 'text-amber-500'
            : 'text-sky-600';
const bar = (i: Invoice) =>
    i.amountPaid >= i.amountDue
        ? 'bg-emerald-500'
        : i.status === 'Overdue'
          ? 'bg-[#FF3B30]'
          : 'bg-[#FF9500]';
const fill = (i: Invoice) =>
    i.amountPaid > 0
        ? Math.max(
              4,
              Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100)),
          )
        : 0;
const pct = (i: Invoice) =>
    i.amountDue
        ? Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100))
        : 0;
const owed = (i: Invoice) => Math.max(0, i.amountDue - i.amountPaid);
const paymentsOf = (i: Invoice) =>
    state.receipts
        .filter((r) => r.invoiceId === i.id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));
const colspan = computed(() => (props.showShop ? 7 : 6));

const open = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(open.value);
    n.has(id) ? n.delete(id) : n.add(id);
    open.value = n;
};
</script>

<template>
    <div v-if="invoices.length" class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead
                class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
            >
                <tr>
                    <th class="p-3.5 pl-6 text-left">{{ $t('Invoice') }}</th>
                    <th class="p-3.5 text-left">{{ $t('Due') }}</th>
                    <th class="p-3.5 text-right">{{ $t('Amount') }}</th>
                    <th class="w-48 p-3.5 px-6 text-left">{{ $t('Paid') }}</th>
                    <th class="p-3.5 text-right">{{ $t('Owed') }}</th>
                    <th class="w-16 p-3.5 pr-6 text-center">
                        {{ $t('Status') }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template v-for="i in invoices" :key="i.id">
                    <tr
                        class="cursor-pointer transition"
                        :class="
                            open.has(i.id)
                                ? 'bg-slate-50'
                                : 'hover:bg-slate-50/70'
                        "
                        @click="toggle(i.id)"
                    >
                        <td class="p-3.5 pl-6">
                            <p class="font-semibold text-bf-accent">
                                {{ i.invoiceNumber }}
                            </p>
                            <p
                                class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400"
                            >
                                <span
                                    v-if="showShop"
                                    class="rounded bg-slate-100 px-1.5 font-semibold text-slate-600 tabular-nums"
                                    >{{ i.shopCode }}</span
                                >{{ $tr(i.periodLabel) }}
                            </p>
                        </td>
                        <td class="p-3.5">
                            <p class="text-slate-600 tabular-nums">
                                {{ formatDate(i.dueDate) }}
                            </p>
                            <p
                                v-if="i.daysLate && owed(i)"
                                class="text-xs font-medium text-rose-600"
                            >
                                {{
                                    $t(':a days late', {
                                        a: String(i.daysLate),
                                    })
                                }}
                            </p>
                        </td>
                        <td class="p-3.5 text-right tabular-nums">
                            {{ formatFCFA(i.amountDue) }}
                        </td>
                        <td class="p-3.5 px-6">
                            <p
                                class="flex justify-between text-[12.5px] tabular-nums"
                            >
                                <span>{{ formatFCFA(i.amountPaid) }}</span
                                ><span class="text-slate-400"
                                    >{{ pct(i) }}%</span
                                >
                            </p>
                            <div
                                class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-200/70"
                            >
                                <div
                                    class="h-full rounded-full transition-all duration-700"
                                    :class="bar(i)"
                                    :style="{ width: fill(i) + '%' }"
                                />
                            </div>
                        </td>
                        <td
                            class="p-3.5 text-right font-semibold tabular-nums"
                            :class="
                                owed(i) ? 'text-rose-600' : 'text-slate-300'
                            "
                        >
                            {{ owed(i) ? formatFCFA(owed(i)) : '—' }}
                        </td>
                        <td class="p-3.5 pr-6">
                            <span
                                class="flex justify-center"
                                :class="tone(i)"
                                :title="$t(label(i))"
                                role="img"
                                :aria-label="$t(label(i))"
                                ><component
                                    :is="ICON[stOf(i)]"
                                    class="h-[19px] w-[19px]"
                                    stroke-width="2"
                            /></span>
                        </td>
                    </tr>
                    <Transition
                        name="bf-unfold"
                        :duration="{ enter: 380, leave: 200 }"
                    >
                        <tr v-if="open.has(i.id)">
                            <td
                                :colspan="colspan"
                                class="border-t border-slate-100 bg-slate-50 p-0"
                            >
                                <div class="bf-unfold-grid">
                                    <div class="bf-unfold-inner">
                                        <div class="px-6 pt-4 pb-5">
                                            <p
                                                class="mb-3 text-[13px] text-slate-500"
                                            >
                                                <span
                                                    class="font-medium text-slate-900"
                                                    >{{ i.invoiceNumber }}</span
                                                >
                                                · {{ i.shopCode }} ·
                                                {{ $t(label(i))
                                                }}<template v-if="i.createdBy">
                                                    ·
                                                    {{
                                                        $t('Created by :a', {
                                                            a: i.createdBy,
                                                        })
                                                    }}</template
                                                >
                                            </p>
                                            <div
                                                class="grid grid-cols-1 gap-3 md:grid-cols-2"
                                            >
                                                <div
                                                    class="rounded-xl border border-slate-100 bg-white p-4"
                                                >
                                                    <p
                                                        class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                    >
                                                        {{ $t('Line items') }}
                                                    </p>
                                                    <dl
                                                        class="space-y-2 text-[12.5px]"
                                                    >
                                                        <div
                                                            v-for="(
                                                                it, n
                                                            ) in i.items"
                                                            :key="n"
                                                            class="flex justify-between gap-3"
                                                        >
                                                            <dt
                                                                class="truncate text-slate-500"
                                                            >
                                                                {{
                                                                    $tr(it.description)
                                                                }}
                                                            </dt>
                                                            <dd
                                                                class="font-medium tabular-nums"
                                                            >
                                                                {{
                                                                    formatFCFA(
                                                                        it.amount,
                                                                    )
                                                                }}
                                                            </dd>
                                                        </div>
                                                        <div
                                                            class="flex justify-between border-t border-slate-100 pt-2"
                                                        >
                                                            <dt
                                                                class="text-slate-700"
                                                            >
                                                                {{
                                                                    $t('Total')
                                                                }}
                                                            </dt>
                                                            <dd
                                                                class="font-semibold tabular-nums"
                                                            >
                                                                {{
                                                                    formatFCFA(
                                                                        i.amountDue,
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
                                                            $t('Payment dates')
                                                        }}
                                                    </p>
                                                    <ul
                                                        v-if="
                                                            paymentsOf(i).length
                                                        "
                                                        class="space-y-2"
                                                    >
                                                        <li
                                                            v-for="r in paymentsOf(
                                                                i,
                                                            )"
                                                            :key="r.id"
                                                        >
                                                            <button
                                                                class="flex w-full items-baseline justify-between gap-3 text-left"
                                                                @click.stop="
                                                                    openReceiptModal(
                                                                        r.id,
                                                                    )
                                                                "
                                                            >
                                                                <span
                                                                    class="text-[12.5px] text-slate-700 tabular-nums"
                                                                    >{{
                                                                        formatDate(
                                                                            r.paidAt,
                                                                        )
                                                                    }}
                                                                    <span
                                                                        class="text-slate-400"
                                                                        >·
                                                                        {{
                                                                            $t(
                                                                                r.paymentMethod,
                                                                            )
                                                                        }}</span
                                                                    ></span
                                                                ><span
                                                                    class="text-[12.5px] font-medium text-emerald-600 tabular-nums"
                                                                    >+
                                                                    {{
                                                                        formatFCFA(
                                                                            r.amountPaid,
                                                                        )
                                                                    }}</span
                                                                >
                                                            </button>
                                                        </li>
                                                    </ul>
                                                    <p
                                                        v-else
                                                        class="text-[12.5px] text-slate-400"
                                                    >
                                                        {{
                                                            $t(
                                                                'No payment yet.',
                                                            )
                                                        }}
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
        {{ empty ?? $t('No invoices.') }}
    </p>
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
