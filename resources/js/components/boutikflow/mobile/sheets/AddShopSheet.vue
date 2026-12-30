<script setup lang="ts">
import { Banknote, Layers, Ruler, Store } from '@lucide/vue';
import { reactive } from 'vue';
import MSegmented from '../MSegmented.vue';
import { closeSheet } from '../nav';
import { COMPLEXES, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { addShop } = useBoutikFlowStore();
const f = reactive({
    code: '',
    area: '30',
    rent: '250000',
    complex: COMPLEXES[0].id as string,
    floor: 'Ground floor',
});
const valid = () =>
    f.code.trim().length > 0 && Number(f.area) > 0 && Number(f.rent) > 0;

function submit() {
    if (!valid()) return;
    const c = COMPLEXES.find((x) => x.id === f.complex)!;
    addShop({
        code: f.code,
        complexId: c.id,
        block: c.blocks[0] as 'Block A' | 'Block B',
        floor: f.floor,
        areaSqm: Number(f.area),
        monthlyRent: Number(f.rent),
    });
    closeSheet();
}
</script>

<template>
    <div class="pb-5">
        <h2 class="px-6 pb-3 text-[24px] font-bold tracking-tight">
            {{ $t('New shop') }}
        </h2>
        <MSegmented
            v-model="f.complex"
            :options="
                COMPLEXES.map((c) => ({
                    k: c.id,
                    l: c.name.split(' ')[0] + ' ' + c.name.split(' ')[1],
                }))
            "
        />
        <div class="mx-4 mt-4 overflow-hidden rounded-[14px] bg-white">
            <label class="m-f"
                ><i class="m-ico bg-[#0071e3]"><Store :size="16" /></i
                ><span>{{ $t('Code') }}</span
                ><input
                    v-model="f.code"
                    :placeholder="$t('A-21')"
                    autocapitalize="characters"
            /></label>
            <label class="m-f"
                ><i class="m-ico bg-[#34c759]"><Ruler :size="16" /></i
                ><span>{{ $t('Area (m²)') }}</span
                ><input v-model="f.area" inputmode="numeric"
            /></label>
            <label class="m-f"
                ><i class="m-ico bg-[#ff9500]"><Banknote :size="16" /></i
                ><span>{{ $t('Rent / month') }}</span
                ><input v-model="f.rent" inputmode="numeric"
            /></label>
            <label class="m-f"
                ><i class="m-ico bg-[#af52de]"><Layers :size="16" /></i
                ><span>{{ $t('Floor') }}</span>
                <select v-model="f.floor">
                    <option value="Ground floor">
                        {{ $t('Ground floor') }}
                    </option>
                    <option value="1st floor">{{ $t('1st floor') }}</option>
                    <option value="2nd floor">{{ $t('2nd floor') }}</option>
                </select>
            </label>
        </div>
        <div class="px-4 pt-5">
            <button
                class="h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white disabled:opacity-40"
                :disabled="!valid()"
                @click="submit"
            >
                {{ $t('Add shop') }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.m-f {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    font-size: 17px;
    border-bottom: 0.5px solid rgba(60, 60, 67, 0.2);
}
.m-f:last-child {
    border: 0;
}
.m-ico {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 7px;
    color: #fff;
}
.m-f > span {
    width: 104px;
    flex-shrink: 0;
}
.m-f > input,
.m-f > select {
    flex: 1;
    min-width: 0;
    text-align: right;
    outline: none;
    background: transparent;
    color: #0071e3;
}
</style>
