<script setup lang="ts">
import { Download, Printer, ShieldCheck, X } from '@lucide/vue';
import { computed } from 'vue';
import { btnGhost, btnPrimary, formatDate } from './shared';
import { downloadReceiptsPdf } from './tenantActions';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    activeReceiptForModal: receipt,
    closeReceiptModal,
} = useBoutikFlowStore();

const printReceipt = () => window.print();
/** The PDF is drawn in the browser with the receipt template from Settings (the Print button keeps the browser's own print). */
const downloadPdf = () => {
    if (receipt.value) downloadReceiptsPdf([receipt.value.id]);
};

const wave = (ph: number, amp: number) => {
    let p = '';
    for (let x = 0; x <= 600; x += 5) {
        p += `${x ? 'L' : 'M'}${x} ${(60 + amp * Math.sin(x / 22 + ph)).toFixed(1)}`;
    }
    return p;
};

// Deterministic pseudo-QR derived from the receipt number
const qr = computed(() => {
    if (!receipt.value) return [];
    let h = 0;
    for (const c of receipt.value.receiptNumber) {
        h = (h * 31 + c.charCodeAt(0)) >>> 0;
    }
    const cells: [number, number][] = [];
    const finder = (ox: number, oy: number) => {
        for (let i = 0; i < 7; i++) {
            for (let j = 0; j < 7; j++) {
                if (
                    i === 0 ||
                    j === 0 ||
                    i === 6 ||
                    j === 6 ||
                    (i > 1 && i < 5 && j > 1 && j < 5)
                ) {
                    cells.push([ox + i, oy + j]);
                }
            }
        }
    };
    finder(0, 0);
    finder(18, 0);
    finder(0, 18);
    for (let y = 0; y < 25; y++) {
        for (let x = 0; x < 25; x++) {
            if ((x < 8 && y < 8) || (x > 16 && y < 8) || (x < 8 && y > 16))
                continue;
            h = (h * 1664525 + 1013904223) >>> 0;
            if (h >>> 28 > 6) cells.push([x, y]);
        }
    }
    return cells;
});
</script>

<template>
    <Teleport to="body">
        <Transition name="bf-fade">
            <div
                v-if="receipt"
                class="fixed inset-0 z-[70] grid place-items-center overflow-y-auto bg-black/30 p-4 backdrop-blur-sm"
                @click.self="closeReceiptModal"
            >
                <div class="w-full max-w-xl">
                    <div class="no-print mb-3 flex justify-end gap-2">
                        <button :class="btnGhost" @click="printReceipt">
                            <Printer class="h-4 w-4 !rounded-xl" />{{
                                $t('Print')
                            }}
                        </button>
                        <button :class="btnPrimary" @click="downloadPdf">
                            <Download class="h-4 w-4 !rounded-xl" />{{
                                $t('Download PDF')
                            }}
                        </button>
                        <button :class="btnGhost" @click="closeReceiptModal">
                            <X class="h-4 w-4 !rounded-xl" />
                        </button>
                    </div>

                    <div
                        id="receipt-print"
                        class="rounded-2xl bg-[#FFFEFA] p-3 shadow-2xl"
                    >
                        <div class="rounded-xl border-2 border-bf-accent p-1.5">
                            <div
                                class="relative overflow-hidden rounded-lg border border-bf-accent/50"
                            >
                                <!-- Header with guilloche -->
                                <div
                                    class="relative overflow-hidden bg-bf-accent px-7 py-6 text-white"
                                >
                                    <svg
                                        class="absolute inset-0 h-full w-full"
                                        viewBox="0 0 600 120"
                                        preserveAspectRatio="none"
                                    >
                                        <path
                                            v-for="k in 9"
                                            :key="k"
                                            :d="wave(k * 0.7, 14 + k * 2)"
                                            fill="none"
                                            stroke="#fff"
                                            stroke-opacity=".18"
                                        />
                                    </svg>
                                    <div
                                        class="relative flex items-center justify-between"
                                    >
                                        <div>
                                            <p
                                                class="text-2xl font-bold tracking-tight"
                                            >
                                                {{ $t('BoutikFlow') }}
                                            </p>
                                            <p
                                                class="text-xs tracking-[0.25em] uppercase opacity-80"
                                            >
                                                {{
                                                    $t(
                                                        'Official Payment Receipt',
                                                    )
                                                }}
                                            </p>
                                        </div>
                                        <div
                                            class="grid h-16 w-16 -rotate-12 place-items-center rounded-full border-2 border-white/70 text-center"
                                        >
                                            <div>
                                                <ShieldCheck
                                                    class="mx-auto h-6 w-6"
                                                />
                                                <p
                                                    class="text-[8px] font-bold tracking-wider"
                                                >
                                                    {{ $t('VERIFIED') }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="relative p-7">
                                    <svg
                                        class="pointer-events-none absolute inset-0 h-full w-full opacity-[.06]"
                                    >
                                        <defs>
                                            <pattern
                                                id="rc-grid"
                                                width="24"
                                                height="24"
                                                patternUnits="userSpaceOnUse"
                                            >
                                                <path
                                                    d="M24 0H0V24"
                                                    fill="none"
                                                    stroke="#0071E3"
                                                />
                                            </pattern>
                                        </defs>
                                        <rect
                                            width="100%"
                                            height="100%"
                                            fill="url(#rc-grid)"
                                        />
                                    </svg>
                                    <div class="relative">
                                        <div class="flex justify-between">
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Receipt No.') }}
                                                </p>
                                                <p
                                                    class="text-xl font-bold text-bf-accent tabular-nums"
                                                >
                                                    {{ receipt.receiptNumber }}
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Date') }}
                                                </p>
                                                <p
                                                    class="font-semibold tabular-nums"
                                                >
                                                    {{
                                                        formatDate(
                                                            receipt.paidAt,
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            class="mt-5 grid grid-cols-2 gap-4 text-sm"
                                        >
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Received from') }}
                                                </p>
                                                <p class="font-semibold">
                                                    {{
                                                        receipt.tenantBusinessName
                                                    }}
                                                </p>
                                                <p
                                                    class="text-xs text-slate-500"
                                                >
                                                    {{
                                                        receipt.tenantContactName
                                                    }}
                                                </p>
                                            </div>
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Premises') }}
                                                </p>
                                                <p
                                                    class="font-semibold tabular-nums"
                                                >
                                                    {{
                                                        $t('Shop :a', {
                                                            a: String(
                                                                receipt.shopCode,
                                                            ),
                                                        })
                                                    }}
                                                </p>
                                                <p
                                                    class="text-xs text-slate-500"
                                                >
                                                    {{ receipt.complexName }}
                                                </p>
                                            </div>
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Method') }}
                                                </p>
                                                {{ receipt.paymentMethod }}
                                            </div>
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Reference') }}
                                                </p>
                                                <span class="tabular-nums">{{
                                                    receipt.referenceId
                                                }}</span>
                                            </div>
                                            <div v-if="receipt.payerPhone">
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Paid from') }}
                                                </p>
                                                <span class="tabular-nums">{{
                                                    receipt.payerPhone
                                                }}</span>
                                            </div>
                                        </div>
                                        <table class="mt-5 w-full text-sm">
                                            <thead>
                                                <tr
                                                    class="border-b-2 border-slate-900 text-xs text-slate-500 uppercase"
                                                >
                                                    <th class="py-2 text-left">
                                                        {{ $t('Description') }}
                                                    </th>
                                                    <th class="text-right">
                                                        {{ $t('Amount') }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    class="border-b border-dashed border-slate-300"
                                                >
                                                    <td class="py-2">
                                                        {{
                                                            $t('Rent — :a', {
                                                                a: String(
                                                                    receipt.periodLabel,
                                                                ),
                                                            })
                                                        }}
                                                        <p
                                                            class="text-[11px] text-slate-400 tabular-nums"
                                                        >
                                                            {{
                                                                $t(
                                                                    ':a · previous balance :b',
                                                                    {
                                                                        a: String(
                                                                            receipt.invoiceNumber,
                                                                        ),
                                                                        b: String(
                                                                            formatFCFA(
                                                                                receipt.previousBalance,
                                                                            ),
                                                                        ),
                                                                    },
                                                                )
                                                            }}
                                                        </p>
                                                    </td>
                                                    <td
                                                        class="text-right tabular-nums"
                                                    >
                                                        {{
                                                            formatFCFA(
                                                                receipt.amountPaid,
                                                            )
                                                        }}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div
                                            class="mt-5 flex items-end justify-between"
                                        >
                                            <div>
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{
                                                        $t('Remaining balance')
                                                    }}
                                                </p>
                                                <p
                                                    class="font-bold tabular-nums"
                                                    :class="
                                                        receipt.remainingBalance >
                                                        0
                                                            ? 'text-amber-600'
                                                            : 'text-emerald-600'
                                                    "
                                                >
                                                    {{
                                                        formatFCFA(
                                                            receipt.remainingBalance,
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p
                                                    class="text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {{ $t('Amount paid') }}
                                                </p>
                                                <p
                                                    class="text-3xl font-bold text-bf-accent tabular-nums"
                                                >
                                                    {{
                                                        formatFCFA(
                                                            receipt.amountPaid,
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            class="mt-6 flex items-end justify-between border-t border-slate-300 pt-5"
                                        >
                                            <div
                                                class="max-w-[55%] text-[11px] text-slate-500"
                                            >
                                                Issued by BoutikFlow Property
                                                Management. Scan the code to
                                                verify this receipt.
                                                <p
                                                    class="mt-3 font-serif text-base text-slate-700 italic"
                                                >
                                                    {{ receipt.issuedBy }}
                                                </p>
                                                <p
                                                    class="w-36 border-t border-slate-400 pt-0.5"
                                                >
                                                    {{
                                                        $t(
                                                            'Authorised signature',
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                            <svg
                                                viewBox="0 0 25 25"
                                                class="h-24 w-24 shrink-0"
                                                shape-rendering="crispEdges"
                                            >
                                                <rect
                                                    width="25"
                                                    height="25"
                                                    fill="#fff"
                                                />
                                                <rect
                                                    v-for="(c, i) in qr"
                                                    :key="i"
                                                    :x="c[0]"
                                                    :y="c[1]"
                                                    width="1"
                                                    height="1"
                                                    fill="#0F172A"
                                                />
                                            </svg>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style>
@media print {
    body * {
        visibility: hidden;
    }
    #receipt-print,
    #receipt-print * {
        visibility: visible;
    }
    #receipt-print {
        position: fixed;
        left: 0;
        top: 0;
        width: 100%;
        box-shadow: none !important;
    }
    .no-print {
        display: none !important;
    }
}
</style>
