<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    Banknote,
    Building2,
    CircleCheck,
    ShieldCheck,
    CalendarClock,
    Layers,
    LayoutGrid,
    MapPin,
    Ruler,
    Store,
} from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { btnPrimary, inputCls, labelCls } from './shared';
import SlideOver from './SlideOver.vue';
import type { ComplexId } from './types';
import { visibleComplexes, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    isAddShopModalOpen: open,
    editingShopId,
    updateShop,
    addShop,
    state,
} = useBoutikFlowStore();

const form = reactive({
    code: '',
    complexId: (visibleComplexes.value[0]?.id ?? 'central-plaza') as Exclude<
        ComplexId,
        'all'
    >,
    block: 'Block A',
    floor: 'Ground Floor',
    areaSqm: 30,
    monthlyRent: 135000,
    minMonths: 3,
    cautionMonths: 2,
    category: 'shop' as 'room' | 'shop' | 'apartment' | 'building',
});
const formatCaution = computed(() =>
    (Number(form.monthlyRent || 0) * Number(form.cautionMonths || 0)).toLocaleString('fr-FR'),
);
const error = ref('');
const block = computed(() => form.block.trim() || 'Block A');

const editing = computed(
    () => state.shops.find((s) => s.id === editingShopId.value) ?? null,
);
// Shops added since the panel was opened: the panel stays open for the next one.
const added = ref<string[]>([]);
const codeInput = ref<HTMLInputElement | null>(null);
watch(open, (o) => {
    error.value = '';
    added.value = [];
    if (!o) {
        editingShopId.value = null;
        return;
    }
    if (editing.value) {
        const s = editing.value;
        Object.assign(form, {
            code: s.code,
            complexId: s.complexId,
            block: s.block,
            floor: s.floor,
            areaSqm: s.areaSqm,
            monthlyRent: s.monthlyRent,
            minMonths: s.minMonths ?? 3,
            cautionMonths: s.cautionMonths ?? 2,
            category: s.category ?? 'shop',
        });
    } else {
        Object.assign(form, {
            code: '',
            complexId: visibleComplexes.value[0]?.id ?? '',
            block: 'Block A',
            floor: 'Ground Floor',
            areaSqm: 30,
            monthlyRent: 135000,
            minMonths: 3,
            cautionMonths: 2,
            category: 'shop',
        });
    }
});

const submit = () => {
    const code = form.code.trim().toUpperCase();
    if (
        state.shops.some((s) => s.code === code && s.id !== editingShopId.value)
    ) {
        error.value = trans('Space code :a already exists.', { a: String(code) });
        return;
    }
    error.value = '';
    if (editing.value) {
        updateShop(editing.value.id, { ...form, block: block.value });
        return;
    }
    addShop({ ...form, block: block.value });
    added.value.push(code);
    form.code = '';
    void nextTick(() => codeInput.value?.focus());
};
</script>

<template>
    <SlideOver
        :open="open"
        :title="editing ? $t('Edit Shop :a', { a: String(editing.code) }) : $t('Add New Shop')"
        @close="open = false"
    >
        <form id="shop-form" class="space-y-5" @submit.prevent="submit">
            <div
                v-if="added.length && !editing"
                class="flex gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-900"
                role="status"
            >
                <CircleCheck class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                <div class="space-y-1">
                    <p class="font-semibold">
                        {{
                            added.length === 1
                                ? $t('Shop :code has been added.', { code: added[0]! })
                                : $t(':count shops added: :codes', { count: String(added.length), codes: added.join(', ') })
                        }}
                    </p>
                    <p class="text-emerald-800">
                        {{ $t('You can add the next shop now: the zone, size and rent are kept, just type the new space code and change what is different. Close this panel when you have finished.') }}
                    </p>
                </div>
            </div>
            <section class="space-y-4">
                <p
                    class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                >
                    {{ $t('Location') }}
                </p>
                <div>
                    <label :class="labelCls">{{ $t('Space category') }}</label>
                    <div class="relative">
                        <LayoutGrid
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                    <select v-model="form.category" :class="inputCls" class="!pl-9">
                        <option value="room">{{ $t('Room') }}</option>
                        <option value="shop">{{ $t('Shop') }}</option>
                        <option value="apartment">{{ $t('Apartment') }}</option>
                        <option value="building">{{ $t('Building') }}</option>
                    </select>
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Space code') }}</label>
                    <div class="relative">
                        <Store
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            ref="codeInput"
                            v-model="form.code"
                            required
                            :placeholder="$t('A-13')"
                            :class="inputCls"
                            class="!pl-9 uppercase"
                        />
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Zone') }}</label>
                    <div class="relative">
                        <MapPin
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><select
                            v-model="form.complexId"
                            :class="inputCls"
                            class="!pl-9"
                        >
                            <option
                                v-for="c in visibleComplexes"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label :class="labelCls">{{ $t('Block') }}</label>
                        <div class="relative">
                            <Building2
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            /><input
                                v-model="form.block"
                                :placeholder="$t('Block A')"
                                :class="inputCls"
                                class="!pl-9"
                            />
                        </div>
                    </div>
                    <div>
                        <label :class="labelCls">{{ $t('Floor') }}</label>
                        <div class="relative">
                            <Layers
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            /><select
                                v-model="form.floor"
                                :class="inputCls"
                                class="!pl-9"
                            >
                                <option value="">
                                    {{ $t('No floor (directly on the ground)') }}
                                </option>
                                <option value="Ground Floor">
                                    {{ $t('Ground Floor') }}
                                </option>
                                <option value="1st Floor">
                                    {{ $t('1st Floor') }}
                                </option>
                                <option value="2nd Floor">
                                    {{ $t('2nd Floor') }}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>
            <section class="space-y-4 border-t border-slate-200/70 pt-5">
                <p
                    class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                >
                    {{ $t('Size & pricing') }}
                </p>
                <div>
                    <label :class="labelCls">{{ $t('Surface (m²)') }}</label>
                    <div class="relative">
                        <Ruler
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model.number="form.areaSqm"
                            type="number"
                            min="1"
                            required
                            :class="inputCls"
                            class="!pl-9 tabular-nums"
                        /><span
                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400"
                            >m²</span
                        >
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{
                        $t('Base monthly rent (FCFA)')
                    }}</label>
                    <div class="relative">
                        <Banknote
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model.number="form.monthlyRent"
                            type="number"
                            min="1"
                            required
                            :class="inputCls"
                            class="!pl-9 tabular-nums"
                        /><span
                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400"
                            >FCFA</span
                        >
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{
                        $t('Minimum months to pay')
                    }}</label>
                    <div class="relative">
                        <CalendarClock
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model.number="form.minMonths"
                            type="number"
                            min="1"
                            required
                            :class="inputCls"
                            class="!pl-9 tabular-nums"
                        /><span
                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400"
                            >{{ $t('months') }}</span
                        >
                    </div>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Caution (extra months of rent)') }}</label>
                    <div class="relative">
                        <ShieldCheck
                            class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        /><input
                            v-model.number="form.cautionMonths"
                            type="number"
                            min="0"
                            max="12"
                            :class="inputCls"
                            class="!pl-9 tabular-nums"
                        /><span
                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400"
                            >{{ $t('months') }}</span
                        >
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">
                        = {{ formatCaution }} FCFA. {{ $t('Paid once by the tenant on top of the rent. Returned when the shop is left in good condition.') }}
                    </p>
                </div>
            </section>
            <p
                v-if="error"
                class="rounded-xl bg-rose-50 p-3 text-sm font-medium text-rose-700"
            >
                {{ error }}
            </p>
        </form>
        <template #footer>
            <button
                type="submit"
                form="shop-form"
                :class="btnPrimary"
                class="w-full !rounded-xl"
            >
                {{ editing ? $t('Save changes') : added.length ? $t('Add this shop too') : $t('Add Shop') }}
            </button>
            <button
                v-if="added.length && !editing"
                type="button"
                class="mt-2 w-full rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100"
                @click="open = false"
            >
                {{ $t('Done, close') }}
            </button>
        </template>
    </SlideOver>
</template>
