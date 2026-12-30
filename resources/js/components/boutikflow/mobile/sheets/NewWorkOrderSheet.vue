<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed, reactive } from 'vue';
import { closeSheet, vibrate } from '../nav';
import { OP_TYPES, PRIORITIES, createWorkOrder } from '../../operations';
import type { OpType, Priority } from '../../operations';
import { TODAY } from '../../shared';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

// New work order: same fields as the desktop modal.
const { state, pushToast } = useBoutikFlowStore();
const f = reactive({
    shopId: state.shops[0]?.id ?? '',
    type: 'Repair' as OpType,
    title: '',
    notes: '',
    priority: 'Medium' as Priority,
    vendor: '',
    scheduledFor: '',
    cost: '' as number | '',
});
const canSubmit = computed(() => !!f.shopId && f.title.trim().length > 0);

function submit() {
    if (!canSubmit.value) return pushToast('Enter a title', undefined, 'amber');
    const code = state.shops.find((s) => s.id === f.shopId)?.code;
    createWorkOrder({ ...f, title: f.title.trim(), cost: Number(f.cost) || 0 }, (m) => pushToast('Could not save', m, 'amber'));
    pushToast('Work order created', `${code} · ${f.title.trim()}`, 'emerald');
    vibrate(30);
    closeSheet();
}

const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header
            class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pr-1 pl-1"
        >
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-12 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2" />
            </button>
            <h2
                class="min-w-0 flex-1 truncate pl-1 text-[17px] leading-6 font-semibold text-[#171717]"
            >
                {{ $t('New work order') }}
            </h2>
        </header>

        <div class="flex-1 space-y-5 px-4 pt-1 pb-4">
            <p class="text-[13px] text-[#737373]">
                {{
                    $t('Log a repair, inspection or move-in / move-out check.')
                }}
            </p>

            <section>
                <label :class="label" for="wo-shop">{{ $t('Shop') }}</label>
                <select id="wo-shop" v-model="f.shopId" :class="field">
                    <option v-for="s in state.shops" :key="s.id" :value="s.id">
                        {{ s.code }} · {{ s.complexName }}
                    </option>
                </select>
            </section>

            <section>
                <p :class="label">{{ $t('Type') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="t in OP_TYPES"
                        :key="t"
                        type="button"
                        class="min-h-10 rounded-xl px-3.5 text-[13.5px] font-semibold transition"
                        :class="
                            f.type === t
                                ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                        "
                        @click="f.type = t"
                    >
                        {{ $t(t) }}
                    </button>
                </div>
            </section>

            <section>
                <label :class="label" for="wo-title">{{ $t('Title') }}</label>
                <input
                    id="wo-title"
                    v-model="f.title"
                    :class="field"
                    :placeholder="$t('Replace the shutter lock')"
                />
            </section>

            <section>
                <p :class="label">{{ $t('Priority') }}</p>
                <div class="grid grid-cols-4 gap-2">
                    <button
                        v-for="p in PRIORITIES"
                        :key="p"
                        type="button"
                        class="min-h-11 rounded-xl px-1 text-[13px] font-semibold transition"
                        :class="
                            f.priority === p
                                ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                        "
                        @click="f.priority = p"
                    >
                        {{ $t(p) }}
                    </button>
                </div>
            </section>

            <section>
                <label :class="label" for="wo-date">{{
                    $t('Scheduled for')
                }}</label>
                <input
                    id="wo-date"
                    v-model="f.scheduledFor"
                    type="date"
                    :min="TODAY"
                    :class="field"
                />
            </section>

            <section>
                <label :class="label" for="wo-vendor">{{
                    $t('Vendor / technician')
                }}</label>
                <input id="wo-vendor" v-model="f.vendor" :class="field" />
            </section>

            <section>
                <label :class="label" for="wo-cost">{{
                    $t('Estimated cost (FCFA)')
                }}</label>
                <input
                    id="wo-cost"
                    v-model.number="f.cost"
                    type="number"
                    inputmode="numeric"
                    min="0"
                    :class="field"
                    class="tabular-nums"
                />
            </section>

            <section>
                <label :class="label" for="wo-notes">{{ $t('Notes') }}</label>
                <textarea
                    id="wo-notes"
                    v-model="f.notes"
                    rows="3"
                    :class="field"
                    class="h-auto resize-none py-3"
                />
            </section>
        </div>

        <div
            class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
        >
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSubmit"
                @click="submit"
            >
                {{ $t('Create') }}
            </button>
        </div>
    </div>
</template>
