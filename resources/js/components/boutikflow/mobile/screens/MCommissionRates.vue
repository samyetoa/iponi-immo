<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { computed } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { formatDate, TODAY } from '../../shared';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import { openSheet } from '../nav';
import { useServerPage } from '../serverData';
import { COLORS } from '../ui';

// Desktop "Commission rates": who receives the management commission, at what share, over which period.
type Assignment = { id: number; userId: number; name: string; type: string | null; rate: number; startsOn: string; endsOn: string | null };
type Admin = { id: number; name: string; type: string | null };
const { data, loading, error, reload } = useServerPage<{ assignments: Assignment[]; admins: Admin[] }>(
    '/configuration/commission-rates',
    'manager/CommissionBeneficiaries',
    ['assignments', 'admins'],
);
const { pushToast } = useBoutikFlowStore();
const state = (a: Assignment) => (a.startsOn > TODAY ? 'Upcoming' : !a.endsOn || a.endsOn >= TODAY ? 'Active' : 'Ended');
const color = (a: Assignment) => ({ Active: COLORS.green, Upcoming: '#0ea5e9', Ended: COLORS.grey })[state(a)];
const today = computed(() => (data.value?.assignments ?? []).filter((a) => state(a) === 'Active').reduce((t, a) => t + a.rate, 0));
const remove = (a: Assignment) => {
    if (!window.confirm(`${a.name} · ${a.rate}%`)) return;
    router.post('/configuration/commission-rates/bulk', { ids: [a.id], action: 'delete' } as never, {
        preserveScroll: true,
        onSuccess: () => {
            pushToast('Rates deleted', undefined, 'emerald');
            void reload();
        },
    });
};
const endNow = (a: Assignment) =>
    router.post('/configuration/commission-rates/bulk', { ids: [a.id], action: 'end' } as never, {
        preserveScroll: true,
        onSuccess: () => {
            pushToast('Rates ended', undefined, 'emerald');
            void reload();
        },
    });
const card = 'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t('Commission rates')">
        <div class="space-y-4 px-4 pb-6">
            <div :class="card" class="flex items-center justify-between p-4">
                <div>
                    <p class="text-[12.5px] text-[#737373]">{{ $t('Commission rate today') }}</p>
                    <p class="text-[24px] font-bold text-[#0071e3] tabular-nums">{{ today }}%</p>
                </div>
                <button class="m-ripple flex h-11 items-center gap-1.5 rounded-xl bg-[#0071e3] px-4 text-[14px] font-semibold text-white" @click="openSheet('CommissionRateSheet', { admins: data?.admins ?? [], onDone: reload })">
                    <Plus :size="17" />{{ $t('Add a rate') }}
                </button>
            </div>
            <p v-if="loading && !data" class="py-10 text-center text-[#737373]">{{ $t('Loading…') }}</p>
            <p v-else-if="error" class="py-10 text-center text-[#ef4444]">{{ error }}</p>
            <div v-else :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="a in data?.assignments" :key="a.id" class="space-y-2 px-4 py-3">
                    <div class="flex items-center gap-3">
                        <AvatarInitialsComponent :name="a.name" size="sm" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[15px] font-medium">{{ a.name }}</p>
                            <p class="text-[12px] text-[#737373]">{{ formatDate(a.startsOn) }} → {{ a.endsOn ? formatDate(a.endsOn) : $t('open') }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-[16px] font-bold tabular-nums">{{ a.rate }}%</p>
                            <MPill :color="color(a)" dot>{{ $t(state(a)) }}</MPill>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button class="m-ripple flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-black/10 text-[13px] font-medium" @click="openSheet('CommissionRateSheet', { admins: data?.admins ?? [], assignment: a, onDone: reload })"><Pencil :size="14" />{{ $t('Edit') }}</button>
                        <button v-if="state(a) === 'Active'" class="m-ripple h-9 flex-1 rounded-lg border border-black/10 text-[13px] font-medium" @click="endNow(a)">{{ $t('End today') }}</button>
                        <button class="m-ripple h-9 flex-1 rounded-lg border border-[#ef4444]/30 text-[13px] font-medium text-[#ef4444]" @click="remove(a)">{{ $t('Delete') }}</button>
                    </div>
                </div>
                <p v-if="!data?.assignments.length" class="px-4 py-10 text-center text-[#737373]">{{ $t('No commission rate yet.') }}</p>
            </div>
        </div>
    </MPage>
</template>
